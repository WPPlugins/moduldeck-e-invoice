<?php
/**
 * Plugin Name: ModulDeck E-Invoice for WooCommerce
 * Description: German invoices for WooCommerce: ZUGFeRD 2.0 and XRechnung e-invoices with 3-click setup.
 * Version: 1.0.3
 * Author: ModulDeck
 * Author URI: https://moduldeck.de
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: moduldeck-e-invoice
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * WC requires at least: 8.0
 * WC tested up to: 11.2
 */

defined('ABSPATH') || exit;

define('MDEI_VERSION', '1.0.3');
define('MDEI_PLUGIN_FILE', __FILE__);
define('MDEI_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MDEI_PLUGIN_URL', plugin_dir_url(__FILE__));
define('MDEI_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Prüfe Mindestanforderungen
 */
function mdei_check_requirements(): bool {
    if (version_compare(PHP_VERSION, '8.0', '<')) {
        add_action('admin_notices', function () {
            echo '<div class="notice notice-error"><p>';
            echo esc_html__('ModulDeck E-Invoice benötigt mindestens PHP 8.0. Bitte aktualisiere deine PHP-Version.', 'moduldeck-e-invoice');
            echo '</p></div>';
        });
        return false;
    }
    if (!class_exists('WooCommerce')) {
        add_action('admin_notices', function () {
            echo '<div class="notice notice-error"><p>';
            echo esc_html__('ModulDeck E-Invoice benötigt WooCommerce. Bitte installiere und aktiviere WooCommerce.', 'moduldeck-e-invoice');
            echo '</p></div>';
        });
        return false;
    }
    return true;
}

/**
 * Plugin initialisieren
 */
function mdei_init(): void {
    if (!mdei_check_requirements()) {
        return;
    }

    // Core-Klassen laden
    require_once MDEI_PLUGIN_DIR . 'includes/class-mdei-settings.php';
    require_once MDEI_PLUGIN_DIR . 'includes/class-mdei-invoice.php';
    require_once MDEI_PLUGIN_DIR . 'includes/class-mdei-invoice-number.php';
    require_once MDEI_PLUGIN_DIR . 'includes/class-mdei-pdf-generator.php';
    require_once MDEI_PLUGIN_DIR . 'includes/class-mdei-zugferd-generator.php';
    require_once MDEI_PLUGIN_DIR . 'includes/class-mdei-gobd-hasher.php';
    require_once MDEI_PLUGIN_DIR . 'includes/class-mdei-email-handler.php';
    require_once MDEI_PLUGIN_DIR . 'includes/class-mdei-archive.php';

    // Admin-Klassen laden
    if (is_admin()) {
        require_once MDEI_PLUGIN_DIR . 'admin/class-mdei-admin.php';
        require_once MDEI_PLUGIN_DIR . 'admin/class-mdei-setup-wizard.php';
        new MDEI_Admin();
    }

    // Frontend: Kunden-Download
    require_once MDEI_PLUGIN_DIR . 'public/class-mdei-frontend.php';
    new MDEI_Frontend();

    // WooCommerce Hooks
    MDEI_Email_Handler::init();
    MDEI_Archive::init();
}
add_action('plugins_loaded', 'mdei_init');

/**
 * Aktivierung: Datenbank-Tabelle erstellen
 */
function mdei_activate(): void {
    global $wpdb;
    $table_name = $wpdb->prefix . 'mdei_invoices';
    $charset_collate = $wpdb->get_charset_collate();

    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $sql = "CREATE TABLE $table_name (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        order_id bigint(20) unsigned NOT NULL,
        invoice_number varchar(50) NOT NULL,
        invoice_type varchar(20) NOT NULL DEFAULT 'invoice',
        invoice_date datetime NOT NULL,
        total_net decimal(12,2) NOT NULL DEFAULT 0.00,
        total_tax decimal(12,2) NOT NULL DEFAULT 0.00,
        total_gross decimal(12,2) NOT NULL DEFAULT 0.00,
        tax_rate decimal(5,2) NOT NULL DEFAULT 19.00,
        pdf_path varchar(500) DEFAULT NULL,
        xml_path varchar(500) DEFAULT NULL,
        hash_sha256 varchar(64) DEFAULT NULL,
        is_cancelled tinyint(1) NOT NULL DEFAULT 0,
        cancellation_id bigint(20) unsigned DEFAULT NULL,
        created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY invoice_number (invoice_number),
        KEY order_id (order_id),
        KEY invoice_type (invoice_type),
        KEY invoice_date (invoice_date)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);

    // Standard-Optionen setzen
    $defaults = [
        'mdei_company_name'       => '',
        'mdei_company_address'    => '',
        'mdei_company_zip'        => '',
        'mdei_company_city'       => '',
        'mdei_company_country'    => 'DE',
        'mdei_company_vat_id'     => '',
        'mdei_company_tax_number' => '',
        'mdei_company_email'      => get_option('admin_email', ''),
        'mdei_company_phone'      => '',
        'mdei_company_bank_name'  => '',
        'mdei_company_iban'       => '',
        'mdei_company_bic'        => '',
        'mdei_company_logo'       => '',
        'mdei_invoice_prefix'     => 'RE-',
        'mdei_invoice_suffix'     => '',
        'mdei_invoice_digits'     => 4,
        'mdei_invoice_yearly_reset' => 'yes',
        'mdei_current_number'     => 0,
        'mdei_current_year'       => (int) gmdate('Y'),
        'mdei_kleinunternehmer'   => 'no',
        'mdei_zugferd_enabled'    => 'yes',
        'mdei_zugferd_profile'    => 'en16931',
        'mdei_xrechnung_enabled'  => 'no',
        'mdei_gobd_hash_enabled'  => 'yes',
        'mdei_email_attach_pdf'   => 'yes',
        'mdei_auto_generate'      => 'yes',
        'mdei_generate_on_status' => ['wc-completed', 'wc-processing'],
        'mdei_setup_complete'     => 'no',
        'mdei_primary_color'      => '#2563eb',
    ];

    foreach ($defaults as $key => $value) {
        if (get_option($key) === false) {
            update_option($key, $value);
        }
    }

    // Upload-Verzeichnis erstellen
    $upload_dir = wp_upload_dir();
    $mdei_dir = $upload_dir['basedir'] . '/moduldeck-e-invoice';
    if (!file_exists($mdei_dir)) {
        wp_mkdir_p($mdei_dir);
    }
    // Schutzdateien (.htaccess, index.php) anlegen bzw. ergänzen
    require_once MDEI_PLUGIN_DIR . 'includes/class-mdei-settings.php';
    MDEI_Settings::protect_directory($mdei_dir);

    flush_rewrite_rules();
}
register_activation_hook(__FILE__, 'mdei_activate');

/**
 * HPOS-Kompatibilität deklarieren
 */
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});
