<?php
defined('ABSPATH') || exit;

/**
 * Rechnungs-Archiv: Bulk-Export, ZIP-Download, Steuerberater-Export
 */
class MDEI_Archive {

    public static function init(): void {
        add_action('wp_ajax_mdei_download_invoice', [self::class, 'ajax_download_invoice']);
        add_action('wp_ajax_mdei_export_zip', [self::class, 'ajax_export_zip']);
        add_action('wp_ajax_mdei_export_audit_log', [self::class, 'ajax_export_audit_log']);
    }

    /**
     * Datum im Format YYYY-MM-DD validieren
     */
    private static function validate_date(string $date): string {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date) !== false) {
            return $date;
        }
        return '';
    }

    /**
     * Dateinamen für HTTP-Header sanitisieren (Header Injection verhindern)
     */
    private static function safe_filename(string $name): string {
        return preg_replace('/[^a-zA-Z0-9_\-.]/', '_', $name);
    }

    /**
     * Prüft ob ein Dateipfad innerhalb des erlaubten Rechnungsverzeichnisses liegt
     */
    private static function validate_file_path(string $filepath): bool {
        $allowed_dir = realpath(MDEI_Settings::get_invoice_dir());
        $real_path = realpath($filepath);
        return $real_path && $allowed_dir && strpos($real_path, $allowed_dir) === 0;
    }

    /**
     * Einzelne Rechnung herunterladen (Admin) – PDF oder XML
     */
    public static function ajax_download_invoice(): void {
        check_ajax_referer('mdei_admin_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die('Keine Berechtigung.');
        }

        $invoice_id = absint( wp_unslash( $_GET['invoice_id'] ?? 0 ) );
        $invoice = MDEI_Invoice::get_by_id($invoice_id);

        if (!$invoice) {
            wp_die('Rechnung nicht gefunden.');
        }

        // PDF oder XML?
        $type = sanitize_key( wp_unslash( $_GET['type'] ?? 'pdf' ) );

        if ($type === 'xml') {
            $filepath = $invoice->get_xml_path();
            $content_type = 'application/xml';
            $ext = '.xml';
        } else {
            $filepath = $invoice->get_pdf_path();
            $content_type = 'application/pdf';
            $ext = '.pdf';
        }

        if (!$filepath || !file_exists($filepath) || !self::validate_file_path($filepath)) {
            wp_die('Datei nicht gefunden oder ungültiger Pfad.');
        }

        $filename = self::safe_filename($invoice->get_invoice_number() . $ext);
        header('Content-Type: ' . $content_type);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($filepath));
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
        readfile( $filepath ); // Direkter Output für PDF/XML-Download – WP_Filesystem unterstützt kein Streaming
        exit;
    }

    /**
     * Bulk-Export als ZIP (PDF + XML + Hash-Log)
     */
    public static function ajax_export_zip(): void {
        check_ajax_referer('mdei_admin_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die('Keine Berechtigung.');
        }

        $from = self::validate_date(sanitize_text_field( wp_unslash( $_GET['from'] ?? '' ) ));
        $to = self::validate_date(sanitize_text_field( wp_unslash( $_GET['to'] ?? '' ) ));

        if (!$from || !$to) {
            wp_die('Ungültiges Datumsformat. Erwartet: JJJJ-MM-TT');
        }

        $invoices = MDEI_Invoice::get_by_date_range($from, $to);
        if (empty($invoices)) {
            wp_die('Keine Rechnungen im gewählten Zeitraum.');
        }

        $zip_path = tempnam(sys_get_temp_dir(), 'mdei_export_') . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($zip_path, ZipArchive::CREATE) !== true) {
            wp_die('ZIP-Datei konnte nicht erstellt werden.');
        }

        foreach ($invoices as $invoice) {
            if ($invoice->get_pdf_path() && file_exists($invoice->get_pdf_path())) {
                $zip->addFile($invoice->get_pdf_path(), 'PDF/' . self::safe_filename(basename($invoice->get_pdf_path())));
            }
            if ($invoice->get_xml_path() && file_exists($invoice->get_xml_path())) {
                $zip->addFile($invoice->get_xml_path(), 'XML/' . self::safe_filename(basename($invoice->get_xml_path())));
            }
        }

        $audit_log = MDEI_GoBD_Hasher::generate_audit_log($from, $to);
        $zip->addFromString('Pruefprotokoll_' . $from . '_bis_' . $to . '.txt', $audit_log);

        $zip->close();

        $filename = self::safe_filename('ModuldeckEInvoice_Export_' . $from . '_bis_' . $to . '.zip');
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($zip_path));
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
        readfile( $zip_path ); // Direkter Output für ZIP-Download – WP_Filesystem unterstützt kein Streaming
        wp_delete_file( $zip_path );
        exit;
    }

    /**
     * GoBD-Prüfprotokoll als TXT exportieren
     */
    public static function ajax_export_audit_log(): void {
        check_ajax_referer('mdei_admin_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_die('Keine Berechtigung.');
        }

        $from = self::validate_date(sanitize_text_field( wp_unslash( $_GET['from'] ?? '' ) ));
        $to = self::validate_date(sanitize_text_field( wp_unslash( $_GET['to'] ?? '' ) ));

        if (!$from || !$to) {
            wp_die('Ungültiges Datumsformat. Erwartet: JJJJ-MM-TT');
        }

        $log = MDEI_GoBD_Hasher::generate_audit_log($from, $to);

        $filename = self::safe_filename('GoBD_Pruefprotokoll_' . $from . '_bis_' . $to . '.txt');
        header('Content-Type: text/plain; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo esc_html( $log );
        exit;
    }
}
