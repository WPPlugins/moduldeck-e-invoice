<?php
defined('ABSPATH') || exit;

/**
 * Rechnungsobjekt - Erstellt und verwaltet einzelne Rechnungen
 */
class MDEI_Invoice {

    private int $id = 0;
    private int $order_id;
    private string $invoice_number;
    private string $invoice_type;
    private string $invoice_date;
    private float $total_net = 0.00;
    private float $total_tax = 0.00;
    private float $total_gross = 0.00;
    private string $pdf_path = '';
    private string $xml_path = '';
    private string $hash_sha256 = '';
    private bool $is_cancelled = false;
    private ?int $cancellation_id = null;

    /**
     * Rechnung aus WooCommerce-Bestellung erstellen
     */
    public static function create_from_order(int $order_id, string $type = 'invoice'): ?self {
        $order = wc_get_order($order_id);
        if (!$order) {
            return null;
        }

        // Prüfe ob für diese Bestellung bereits eine Rechnung existiert
        if ($type === 'invoice' && self::get_by_order_id($order_id)) {
            return self::get_by_order_id($order_id);
        }

        // Ohne Firmenname (Absender) ist keine gültige Rechnung möglich. Die Prüfung
        // steht vor der Nummernvergabe, damit keine Rechnungsnummer verbraucht wird.
        if (!MDEI_Settings::has_company_name()) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('ModulDeck E-Invoice: Keine Rechnung erstellt, weil in den Einstellungen kein Firmenname eingetragen ist.');
            }
            return null;
        }

        $invoice = new self();
        $invoice->order_id = $order_id;
        $invoice->invoice_type = $type;
        $invoice->invoice_date = current_time('mysql');
        $invoice->invoice_number = MDEI_Invoice_Number::generate($type);

        // Beträge aus Bestellung
        $invoice->total_gross = (float) $order->get_total();
        $invoice->total_tax = (float) $order->get_total_tax();
        $invoice->total_net = $invoice->total_gross - $invoice->total_tax;

        // Kleinunternehmer: Keine Steuer
        if (MDEI_Settings::is_kleinunternehmer()) {
            $invoice->total_net = $invoice->total_gross;
            $invoice->total_tax = 0.00;
        }

        // PDF generieren
        try {
            $pdf_generator = new MDEI_PDF_Generator();
            $invoice->pdf_path = $pdf_generator->generate($invoice, $order);
        } catch (\Throwable $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('ModulDeck E-Invoice PDF-Fehler: ' . $e->getMessage());
            }
            return null;
        }

        // ZUGFeRD XML generieren und in PDF einbetten
        $zugferd = null;
        if (MDEI_Settings::is_zugferd_enabled()) {
            try {
                $zugferd = new MDEI_ZUGFeRD_Generator();
                $xml_content = $zugferd->generate($invoice, $order);
                $invoice->xml_path = $zugferd->save_xml($invoice, $xml_content);

                // XML in PDF/A-3 einbetten
                if ($invoice->pdf_path && $invoice->xml_path) {
                    $zugferd->embed_in_pdf($invoice->pdf_path, $invoice->xml_path);
                }
            } catch (\Throwable $e) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('ModulDeck E-Invoice ZUGFeRD-Fehler: ' . $e->getMessage());
                }
            }
        }

        // XRechnung separat generieren
        if (MDEI_Settings::is_xrechnung_enabled()) {
            try {
                $zugferd = $zugferd ?? new MDEI_ZUGFeRD_Generator();
                $xrechnung_xml = $zugferd->generate_xrechnung($invoice, $order);

                // Pfad ableiten – auch wenn ZUGFeRD deaktiviert ist (kein xml_path vorhanden)
                if ($invoice->xml_path) {
                    $xrechnung_path = substr($invoice->xml_path, 0, -strlen('.xml')) . '-xrechnung.xml';
                } else {
                    $year = gmdate('Y', strtotime($invoice->get_invoice_date()));
                    $subdir = MDEI_Settings::get_invoice_storage_dir($invoice->get_invoice_number(), $year);
                    $xrechnung_path = $subdir . '/' . sanitize_file_name($invoice->get_invoice_number() . '-xrechnung.xml');
                }
                file_put_contents($xrechnung_path, $xrechnung_xml);
            } catch (\Throwable $e) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('ModulDeck E-Invoice XRechnung-Fehler: ' . $e->getMessage());
                }
            }
        }

        // GoBD Hash generieren
        if (MDEI_Settings::is_gobd_hash_enabled() && $invoice->pdf_path) {
            $invoice->hash_sha256 = MDEI_GoBD_Hasher::hash_file($invoice->pdf_path);
        }

        // In Datenbank speichern
        $invoice->save();

        // Hook für Erweiterungen
        do_action('mdei_invoice_created', $invoice, $order);

        return $invoice;
    }

    /**
     * Storno-Rechnung erstellen
     */
    public static function create_cancellation(int $order_id): ?self {
        $original = self::get_by_order_id($order_id);
        if (!$original || $original->is_cancelled) {
            return null;
        }

        // Prüfen ob bereits eine Storno-Rechnung existiert
        if (self::get_by_order_id($order_id, 'cancellation')) {
            return null;
        }

        $order = wc_get_order($order_id);
        if (!$order) {
            return null;
        }

        // Storno-Rechnung manuell aufbauen (nicht via create_from_order,
        // da Beträge vor PDF-Erzeugung negiert sein müssen)
        $cancellation = new self();
        $cancellation->order_id = $order_id;
        $cancellation->invoice_type = 'cancellation';
        $cancellation->invoice_date = current_time('mysql');
        $cancellation->invoice_number = MDEI_Invoice_Number::generate('cancellation');

        // Beträge negiert übernehmen
        $cancellation->total_gross = -abs($original->total_gross);
        $cancellation->total_tax = -abs($original->total_tax);
        $cancellation->total_net = -abs($original->total_net);

        // PDF mit negativen Beträgen generieren
        try {
            $pdf_generator = new MDEI_PDF_Generator();
            $cancellation->pdf_path = $pdf_generator->generate($cancellation, $order);
        } catch (\Throwable $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('ModulDeck E-Invoice Storno-PDF-Fehler: ' . $e->getMessage());
            }
            return null;
        }

        // ZUGFeRD XML
        if (MDEI_Settings::is_zugferd_enabled()) {
            try {
                $zugferd = new MDEI_ZUGFeRD_Generator();
                $xml_content = $zugferd->generate($cancellation, $order);
                $cancellation->xml_path = $zugferd->save_xml($cancellation, $xml_content);

                if ($cancellation->pdf_path && $cancellation->xml_path) {
                    $zugferd->embed_in_pdf($cancellation->pdf_path, $cancellation->xml_path);
                }
            } catch (\Throwable $e) {
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    error_log('ModulDeck E-Invoice Storno-ZUGFeRD-Fehler: ' . $e->getMessage());
                }
            }
        }

        // GoBD Hash
        if (MDEI_Settings::is_gobd_hash_enabled() && $cancellation->pdf_path) {
            $cancellation->hash_sha256 = MDEI_GoBD_Hasher::hash_file($cancellation->pdf_path);
        }

        $cancellation->save();

        // Original als storniert markieren
        $original->is_cancelled = true;
        $original->cancellation_id = $cancellation->id;
        $original->save();

        do_action('mdei_invoice_cancelled', $cancellation, $original, $order);

        return $cancellation;
    }

    /**
     * In Datenbank speichern
     */
    public function save(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'mdei_invoices';

        $data = [
            'order_id'        => $this->order_id,
            'invoice_number'  => $this->invoice_number,
            'invoice_type'    => $this->invoice_type,
            'invoice_date'    => $this->invoice_date,
            'total_net'       => $this->total_net,
            'total_tax'       => $this->total_tax,
            'total_gross'     => $this->total_gross,
            'pdf_path'        => self::to_relative_path($this->pdf_path),
            'xml_path'        => self::to_relative_path($this->xml_path),
            'hash_sha256'     => $this->hash_sha256,
            'is_cancelled'    => $this->is_cancelled ? 1 : 0,
            'cancellation_id' => $this->cancellation_id,
        ];

        $format = ['%d', '%s', '%s', '%s', '%f', '%f', '%f', '%s', '%s', '%s', '%d', '%d'];

        if ($this->id > 0) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->update($table, $data, ['id' => $this->id], $format, ['%d']);
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->insert($table, $data, $format);
            $this->id = (int) $wpdb->insert_id;
        }
    }

    /**
     * Rechnung anhand der Bestell-ID abrufen
     */
    public static function get_by_order_id(int $order_id, string $type = 'invoice'): ?self {
        global $wpdb;
        $table = $wpdb->prefix . 'mdei_invoices';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM $table WHERE order_id = %d AND invoice_type = %s ORDER BY id DESC LIMIT 1",
                $order_id,
                $type
            ),
            ARRAY_A
        );

        if (!$row) {
            return null;
        }

        return self::from_row($row);
    }

    /**
     * Rechnung anhand der ID abrufen
     */
    public static function get_by_id(int $id): ?self {
        global $wpdb;
        $table = $wpdb->prefix . 'mdei_invoices';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->prepare("SELECT * FROM $table WHERE id = %d", $id),
            ARRAY_A
        );

        return $row ? self::from_row($row) : null;
    }

    /**
     * Alle Rechnungen abrufen (paginiert)
     */
    public static function get_all(int $page = 1, int $per_page = 20, string $type = ''): array {
        global $wpdb;
        $table = $wpdb->prefix . 'mdei_invoices';
        $offset = ($page - 1) * $per_page;

        $where = '';
        $params = [];
        if ($type) {
            $where = 'WHERE invoice_type = %s';
            $params[] = $type;
        }

        $params[] = $per_page;
        $params[] = $offset;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM $table $where ORDER BY id DESC LIMIT %d OFFSET %d",
                ...$params
            ),
            ARRAY_A
        );

        return array_map([self::class, 'from_row'], $rows ?: []);
    }

    /**
     * Gesamtanzahl Rechnungen
     */
    public static function count(string $type = ''): int {
        global $wpdb;
        $table = $wpdb->prefix . 'mdei_invoices';

        if ($type) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            return (int) $wpdb->get_var(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $wpdb->prepare("SELECT COUNT(*) FROM $table WHERE invoice_type = %s", $type)
            );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM $table");
    }

    /**
     * Rechnungen im Zeitraum abrufen (für Bulk-Export)
     */
    public static function get_by_date_range(string $from, string $to): array {
        global $wpdb;
        $table = $wpdb->prefix . 'mdei_invoices';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT * FROM $table WHERE invoice_date BETWEEN %s AND %s ORDER BY invoice_number ASC",
                $from . ' 00:00:00',
                $to . ' 23:59:59'
            ),
            ARRAY_A
        );
        return array_map([self::class, 'from_row'], $rows ?: []);
    }

    private static function from_row(array $row): self {
        $invoice = new self();
        $invoice->id = (int) $row['id'];
        $invoice->order_id = (int) $row['order_id'];
        $invoice->invoice_number = $row['invoice_number'];
        $invoice->invoice_type = $row['invoice_type'];
        $invoice->invoice_date = $row['invoice_date'];
        $invoice->total_net = (float) $row['total_net'];
        $invoice->total_tax = (float) $row['total_tax'];
        $invoice->total_gross = (float) $row['total_gross'];
        $invoice->pdf_path = $row['pdf_path'] ?? '';
        $invoice->xml_path = $row['xml_path'] ?? '';
        $invoice->hash_sha256 = $row['hash_sha256'] ?? '';
        $invoice->is_cancelled = (bool) ($row['is_cancelled'] ?? false);
        $invoice->cancellation_id = $row['cancellation_id'] ? (int) $row['cancellation_id'] : null;
        return $invoice;
    }

    /**
     * Absoluten Pfad → relativen Pfad (für DB-Speicherung, verhindert Information Disclosure)
     */
    private static function to_relative_path(string $absolute): string {
        if (!$absolute) return '';
        $base = MDEI_Settings::get_invoice_dir();
        if (strpos($absolute, $base) === 0) {
            return ltrim(substr($absolute, strlen($base)), '/\\');
        }
        return $absolute; // Bereits relativ oder externer Pfad
    }

    /**
     * Relativen Pfad → absoluten Pfad (für Dateizugriff)
     */
    private static function to_absolute_path(string $relative): string {
        if (!$relative) return '';
        // Bereits absolut?
        if (strpos($relative, DIRECTORY_SEPARATOR) === 0 || preg_match('/^[A-Z]:/i', $relative)) {
            return $relative;
        }
        return MDEI_Settings::get_invoice_dir() . '/' . $relative;
    }

    // Getter
    public function get_id(): int { return $this->id; }
    public function get_order_id(): int { return $this->order_id; }
    public function get_invoice_number(): string { return $this->invoice_number; }
    public function get_invoice_type(): string { return $this->invoice_type; }
    public function get_invoice_date(): string { return $this->invoice_date; }
    public function get_total_net(): float { return $this->total_net; }
    public function get_total_tax(): float { return $this->total_tax; }
    public function get_total_gross(): float { return $this->total_gross; }
    public function get_pdf_path(): string { return self::to_absolute_path($this->pdf_path); }
    public function get_xml_path(): string { return self::to_absolute_path($this->xml_path); }
    public function get_hash(): string { return $this->hash_sha256; }
    public function is_cancelled(): bool { return $this->is_cancelled; }

    public function get_formatted_date(): string {
        return date_i18n('d.m.Y', strtotime($this->invoice_date));
    }

    public function get_formatted_total(): string {
        return number_format($this->total_gross, 2, ',', '.') . ' €';
    }

    public function get_pdf_url(): string {
        $abs = $this->get_pdf_path();
        if (!$abs || !file_exists($abs)) {
            return '';
        }
        $upload_dir = wp_upload_dir();
        return str_replace($upload_dir['basedir'], $upload_dir['baseurl'], $abs);
    }
}
