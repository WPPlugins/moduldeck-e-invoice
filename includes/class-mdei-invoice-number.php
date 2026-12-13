<?php
defined('ABSPATH') || exit;

/**
 * GoBD-konforme fortlaufende Rechnungsnummern-Generierung
 * - Lückenlos fortlaufend
 * - Optionaler Jahreskreis-Reset
 * - Race-Condition-sicher durch Datenbank-Transaktion mit Row-Lock
 */
class MDEI_Invoice_Number {

    /**
     * Nächste Rechnungsnummer generieren (thread-safe via DB-Transaktion)
     */
    public static function generate(string $type = 'invoice'): string {
        global $wpdb;

        $format = MDEI_Settings::get_number_format();
        $current_year = (int) gmdate('Y');

        // Transaktion mit Row-Lock für atomaren Jahresreset + Inkrement
        $wpdb->query('START TRANSACTION');

        // Row-Lock auf den Zähler – blockiert parallele Requests
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s FOR UPDATE",
            'mdei_current_number'
        ));

        $stored_year = (int) get_option('mdei_current_year', $current_year);

        // Jahreskreis-Reset (innerhalb der Transaktion – sicher vor Race Conditions)
        if ($format['yearly_reset'] && $current_year !== $stored_year) {
            update_option('mdei_current_number', 0);
            update_option('mdei_current_year', $current_year);
        }

        // Atomares Inkrement
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "UPDATE {$wpdb->options} SET option_value = option_value + 1 WHERE option_name = 'mdei_current_number'"
        );

        // Wert nach Inkrement lesen (innerhalb der Transaktion)
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $next_number = (int) $wpdb->get_var($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            'mdei_current_number'
        ));

        $wpdb->query('COMMIT');

        // Prefix basierend auf Typ
        $prefix = $format['prefix'];
        if ($type === 'cancellation') {
            $prefix = 'ST-';
        }

        // Nummer formatieren
        $padded = str_pad((string) $next_number, $format['digits'], '0', STR_PAD_LEFT);

        $invoice_number = $prefix;
        if ($format['yearly_reset']) {
            $invoice_number .= $current_year . '-';
        }
        $invoice_number .= $padded . $format['suffix'];

        return $invoice_number;
    }

    /**
     * Prüfe ob eine Rechnungsnummer bereits existiert
     */
    public static function exists(string $invoice_number): bool {
        global $wpdb;
        $table = $wpdb->prefix . 'mdei_invoices';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $count = $wpdb->get_var(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->prepare("SELECT COUNT(*) FROM $table WHERE invoice_number = %s", $invoice_number)
        );
        return (int) $count > 0;
    }

    /**
     * Letzte vergebene Rechnungsnummer abrufen
     */
    public static function get_last(): ?string {
        global $wpdb;
        $table = $wpdb->prefix . 'mdei_invoices';
        // $table ist sicher (aus $wpdb->prefix konstruiert, keine Benutzereingabe)
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->get_var(
            "SELECT invoice_number FROM `{$table}` ORDER BY id DESC LIMIT 1"
        );
    }
}
