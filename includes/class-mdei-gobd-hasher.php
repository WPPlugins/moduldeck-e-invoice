<?php
defined('ABSPATH') || exit;

/**
 * GoBD-konforme Dokumenten-Integritätsprüfung
 * - SHA-256 Hash pro Rechnung
 * - Unveränderlichkeitsnachweis
 * - Export-Log für Steuerberater/Betriebsprüfer
 */
class MDEI_GoBD_Hasher {

    /**
     * SHA-256 Hash einer Datei berechnen
     */
    public static function hash_file(string $filepath): string {
        if (!file_exists($filepath)) {
            return '';
        }
        return hash_file('sha256', $filepath);
    }

    /**
     * Hash verifizieren (Integrität prüfen)
     */
    public static function verify(string $filepath, string $expected_hash): bool {
        $current_hash = self::hash_file($filepath);
        return hash_equals($expected_hash, $current_hash);
    }

    /**
     * Prüfprotokoll für alle Rechnungen eines Zeitraums generieren
     */
    public static function generate_audit_log(string $from, string $to): string {
        $invoices = MDEI_Invoice::get_by_date_range($from, $to);
        $company = MDEI_Settings::get_company_data();

        $log = "==========================================================\n";
        $log .= "MODULDECK E-INVOICE - GoBD PRÜFPROTOKOLL\n";
        $log .= "==========================================================\n";
        $log .= "Firma: " . $company['name'] . "\n";
        $log .= "Zeitraum: " . $from . " bis " . $to . "\n";
        $log .= "Erstellt am: " . gmdate('d.m.Y H:i:s') . "\n";
        $log .= "Anzahl Dokumente: " . count($invoices) . "\n";
        $log .= "==========================================================\n\n";

        $all_valid = true;
        foreach ($invoices as $invoice) {
            $pdf_path = $invoice->get_pdf_path();
            $stored_hash = $invoice->get_hash();
            $is_valid = $stored_hash && $pdf_path && self::verify($pdf_path, $stored_hash);

            if (!$is_valid) {
                $all_valid = false;
            }

            $status = $is_valid ? 'OK' : 'WARNUNG';
            $log .= sprintf(
                "[%s] %s | %s | Netto: %s € | Brutto: %s € | Hash: %s | Status: %s\n",
                $invoice->get_formatted_date(),
                $invoice->get_invoice_number(),
                $invoice->get_invoice_type() === 'cancellation' ? 'STORNO' : 'RECHNUNG',
                number_format($invoice->get_total_net(), 2, ',', '.'),
                number_format($invoice->get_total_gross(), 2, ',', '.'),
                $stored_hash ? substr($stored_hash, 0, 16) . '...' : 'KEIN HASH',
                $status
            );
        }

        $log .= "\n==========================================================\n";
        $log .= "ERGEBNIS: " . ($all_valid ? 'Alle Dokumente integer.' : 'WARNUNG: Integritätsprobleme festgestellt!') . "\n";
        $log .= "==========================================================\n";

        return $log;
    }
}
