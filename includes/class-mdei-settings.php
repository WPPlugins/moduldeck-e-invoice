<?php
defined('ABSPATH') || exit;

/**
 * Zentrale Settings-Klasse - Zugriff auf alle Plugin-Einstellungen
 */
class MDEI_Settings {

    /**
     * Firmendaten abrufen
     */
    public static function get_company_data(): array {
        return [
            'name'       => get_option('mdei_company_name', ''),
            'address'    => get_option('mdei_company_address', ''),
            'zip'        => get_option('mdei_company_zip', ''),
            'city'       => get_option('mdei_company_city', ''),
            'country'    => get_option('mdei_company_country', 'DE'),
            'vat_id'     => get_option('mdei_company_vat_id', ''),
            'tax_number' => get_option('mdei_company_tax_number', ''),
            'email'      => get_option('mdei_company_email', ''),
            'phone'      => get_option('mdei_company_phone', ''),
            'bank_name'  => get_option('mdei_company_bank_name', ''),
            'iban'       => get_option('mdei_company_iban', ''),
            'bic'        => get_option('mdei_company_bic', ''),
            'logo'       => get_option('mdei_company_logo', ''),
        ];
    }

    /**
     * Ist ein Firmenname eingetragen? Ohne ihn ist keine gültige Rechnung möglich.
     *
     * @return bool True, wenn die Einstellung mdei_company_name nicht leer ist.
     */
    public static function has_company_name(): bool {
        return trim((string) get_option('mdei_company_name', '')) !== '';
    }

    /**
     * Rechnungsnummern-Format abrufen
     */
    public static function get_number_format(): array {
        return [
            'prefix'       => get_option('mdei_invoice_prefix', 'RE-'),
            'suffix'       => get_option('mdei_invoice_suffix', ''),
            'digits'       => (int) get_option('mdei_invoice_digits', 4),
            'yearly_reset' => get_option('mdei_invoice_yearly_reset', 'yes') === 'yes',
        ];
    }

    public static function is_kleinunternehmer(): bool {
        return get_option('mdei_kleinunternehmer', 'no') === 'yes';
    }

    public static function is_zugferd_enabled(): bool {
        return get_option('mdei_zugferd_enabled', 'yes') === 'yes';
    }

    public static function get_zugferd_profile(): string {
        return get_option('mdei_zugferd_profile', 'en16931');
    }

    public static function is_xrechnung_enabled(): bool {
        return get_option('mdei_xrechnung_enabled', 'no') === 'yes';
    }

    public static function is_gobd_hash_enabled(): bool {
        return get_option('mdei_gobd_hash_enabled', 'yes') === 'yes';
    }

    public static function is_email_attach_enabled(): bool {
        return get_option('mdei_email_attach_pdf', 'yes') === 'yes';
    }

    public static function is_auto_generate(): bool {
        return get_option('mdei_auto_generate', 'yes') === 'yes';
    }

    public static function get_generate_statuses(): array {
        $statuses = get_option('mdei_generate_on_status', ['wc-completed', 'wc-processing']);
        return is_array($statuses) ? $statuses : ['wc-completed', 'wc-processing'];
    }

    public static function is_setup_complete(): bool {
        return get_option('mdei_setup_complete', 'no') === 'yes';
    }

    public static function get_primary_color(): string {
        return get_option('mdei_primary_color', '#2563eb');
    }

    /**
     * Upload-Verzeichnis für Rechnungen
     */
    public static function get_invoice_dir(): string {
        $upload_dir = wp_upload_dir();
        return $upload_dir['basedir'] . '/moduldeck-e-invoice';
    }

    /**
     * Schutzdateien in ein Verzeichnis schreiben, falls sie fehlen
     *
     * Legt eine .htaccess (Apache) und eine index.php (kein Verzeichnis-Listing)
     * an. Auf nginx wirkt die .htaccess nicht, dort muss das Verzeichnis per
     * Server-Regel gesperrt werden (siehe readme.txt). Zusätzlich liegen alle
     * Rechnungsdateien in einem nicht erratbaren Unterverzeichnis.
     *
     * @param string $dir Absoluter Pfad des Verzeichnisses.
     * @return void
     */
    public static function protect_directory(string $dir): void {
        if (!is_dir($dir)) {
            return;
        }

        $htaccess = $dir . '/.htaccess';
        if (!file_exists($htaccess)) {
            $rules  = "# ModulDeck E-Invoice: Direktzugriff auf Rechnungsdateien verbieten
";
            $rules .= "<IfModule mod_authz_core.c>
	Require all denied
</IfModule>
";
            $rules .= "<IfModule !mod_authz_core.c>
	Order deny,allow
	Deny from all
</IfModule>
";
            file_put_contents($htaccess, $rules);
        }

        $index = $dir . '/index.php';
        if (!file_exists($index)) {
            file_put_contents($index, "<?php
// Silence is golden.
");
        }
    }

    /**
     * Eigener Zufallsschlüssel des Plugins für die Namen der Rechnungsordner.
     *
     * Wird beim ersten Gebrauch erzeugt und in der Datenbank gespeichert. Die
     * Anmelde-Schlüssel und Salts von WordPress werden bewusst nicht verwendet.
     *
     * @return string Schlüssel mit 64 Hex-Zeichen.
     * @throws \RuntimeException Wenn der Schlüssel nicht gespeichert werden kann.
     * @throws \Exception        Wenn das System keine sicheren Zufallswerte liefert.
     */
    private static function get_storage_secret(): string {
        $secret = (string) get_option('mdei_storage_secret', '');

        if ($secret === '') {
            // add_option überschreibt nicht: bei gleichzeitigen Anfragen gilt der zuerst gespeicherte Wert.
            add_option('mdei_storage_secret', bin2hex(random_bytes(32)), '', false);
            $secret = (string) get_option('mdei_storage_secret', '');
        }

        if ($secret === '') {
            throw new \RuntimeException('Der Speicherschlüssel konnte nicht angelegt werden.');
        }

        return $secret;
    }

    /**
     * Speicherverzeichnis für die Dateien einer Rechnung (anlegen und schützen)
     *
     * Der Verzeichnisname ist ein HMAC aus Rechnungsnummer und einem eigenen,
     * zufälligen Plugin-Schlüssel und damit ohne Kenntnis des Schlüssels nicht erratbar. Alle Dateien einer
     * Rechnung (PDF, XML, XRechnung) liegen im selben Verzeichnis.
     *
     * @param string $invoice_number Rechnungsnummer, z. B. RE-2026-0001.
     * @param string $year           Vierstelliges Rechnungsjahr.
     * @return string Absoluter Pfad des Verzeichnisses (ohne Schrägstrich am Ende).
     * @throws \RuntimeException Wenn das Verzeichnis nicht angelegt werden kann.
     */
    public static function get_invoice_storage_dir(string $invoice_number, string $year): string {
        $base  = self::get_invoice_dir();
        $year  = preg_replace('/\D/', '', $year);
        $year  = strlen($year) === 4 ? $year : gmdate('Y');
        $token = substr(hash_hmac('sha256', $invoice_number, self::get_storage_secret()), 0, 24);
        $dir   = $base . '/' . $year . '/' . $token;

        if (!wp_mkdir_p($dir)) {
            throw new \RuntimeException('Das Rechnungsverzeichnis konnte nicht angelegt werden.');
        }

        foreach ([$base, $base . '/' . $year, $dir] as $level) {
            self::protect_directory($level);
        }

        return $dir;
    }

    /**
     * Steuersatz anhand der WooCommerce-Einstellungen ermitteln
     */
    public static function get_tax_rates(): array {
        if (self::is_kleinunternehmer()) {
            return [['rate' => 0, 'label' => 'Kein Steuerausweis (§19 UStG)']];
        }
        return [
            ['rate' => 19, 'label' => '19% MwSt'],
            ['rate' => 7,  'label' => '7% MwSt (ermäßigt)'],
            ['rate' => 0,  'label' => '0% MwSt (steuerfrei)'],
        ];
    }
}
