<?php
defined('ABSPATH') || exit;

/**
 * Admin-Bereich: Menü, Einstellungen, Rechnungsübersicht, WooCommerce-Integration
 */
class MDEI_Admin {

    public function __construct() {
        add_action('admin_menu', [$this, 'add_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_init', [$this, 'redirect_to_setup']);

        // WooCommerce Bestellübersicht: Rechnungs-Button
        add_action('woocommerce_admin_order_actions_end', [$this, 'add_order_action_button']);

        // WooCommerce Metabox in Bestelldetails
        add_action('add_meta_boxes', [$this, 'add_invoice_metabox']);

        // AJAX: Manuelle Rechnungserstellung
        add_action('wp_ajax_mdei_generate_invoice', [$this, 'ajax_generate_invoice']);

        // Einstellungen speichern
        add_action('admin_init', [$this, 'save_settings']);
    }

    public function add_menu(): void {
        add_menu_page(
            'ModulDeck E-Invoice',
            'ModulDeck E-Invoice',
            'manage_woocommerce',
            'mdei',
            [$this, 'render_dashboard'],
            'dashicons-media-spreadsheet',
            56
        );

        add_submenu_page(
            'mdei',
            'Rechnungen',
            'Rechnungen',
            'manage_woocommerce',
            'mdei',
            [$this, 'render_dashboard']
        );

        add_submenu_page(
            'mdei',
            'Einstellungen',
            'Einstellungen',
            'manage_woocommerce',
            'mdei-settings',
            [$this, 'render_settings']
        );

        add_submenu_page(
            'mdei',
            'Export',
            'Export',
            'manage_woocommerce',
            'mdei-export',
            [$this, 'render_export']
        );
    }

    public function enqueue_assets(string $hook): void {
        if (strpos($hook, 'mdei') === false && $hook !== 'post.php' && $hook !== 'woocommerce_page_wc-orders') {
            return;
        }
        wp_enqueue_style('mdei-admin', MDEI_PLUGIN_URL . 'admin/css/admin.css', [], MDEI_VERSION);
        wp_enqueue_script('mdei-admin', MDEI_PLUGIN_URL . 'admin/js/admin.js', ['jquery'], MDEI_VERSION, true);
        wp_localize_script('mdei-admin', 'mdeiAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('mdei_admin_nonce'),
        ]);
    }

    /**
     * Weiterleitung zum Setup-Wizard beim ersten Aufruf
     */
    public function redirect_to_setup(): void {
        $current_page = isset($_GET['page']) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
        if (!MDEI_Settings::is_setup_complete()
            && current_user_can('manage_woocommerce')
            && $current_page === 'mdei'
            && !isset($_GET['step'])
        ) {
            wp_safe_redirect(admin_url('admin.php?page=mdei-setup'));
            exit;
        }
    }

    /**
     * Dashboard: Rechnungsübersicht
     */
    public function render_dashboard(): void {
        $page = max(1, absint( wp_unslash( $_GET['paged'] ?? 1 ) ));
        $invoices = MDEI_Invoice::get_all($page, 20);
        $total = MDEI_Invoice::count();
        $total_pages = (int) ceil($total / 20);
        $nonce = wp_create_nonce('mdei_admin_nonce');

        include MDEI_PLUGIN_DIR . 'admin/views/dashboard.php';
    }

    /**
     * Einstellungsseite
     */
    public function render_settings(): void {
        $company = MDEI_Settings::get_company_data();
        $number_format = MDEI_Settings::get_number_format();
        include MDEI_PLUGIN_DIR . 'admin/views/settings.php';
    }

    /**
     * Export-Seite
     */
    public function render_export(): void {
        $nonce = wp_create_nonce('mdei_admin_nonce');
        include MDEI_PLUGIN_DIR . 'admin/views/export.php';
    }

    /**
     * Einstellungen speichern
     */
    public function save_settings(): void {
        $nonce_value = isset($_POST['_wpnonce']) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
        if (!isset($_POST['mdei_save_settings']) || !wp_verify_nonce($nonce_value, 'mdei_settings_nonce')) {
            return;
        }

        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        $text_fields = [
            'mdei_company_name', 'mdei_company_address', 'mdei_company_zip', 'mdei_company_city',
            'mdei_company_country', 'mdei_company_vat_id', 'mdei_company_tax_number',
            'mdei_company_email', 'mdei_company_phone', 'mdei_company_bank_name',
            'mdei_company_iban', 'mdei_company_bic', 'mdei_company_logo',
            'mdei_invoice_prefix', 'mdei_invoice_suffix', 'mdei_zugferd_profile',
        ];

        foreach ($text_fields as $field) {
            if (isset($_POST[$field])) {
                update_option($field, sanitize_text_field($_POST[$field]));
            }
        }

        // Farbe separat mit Hex-Validierung (CSS-Injection verhindern)
        if (isset($_POST['mdei_primary_color'])) {
            $color = sanitize_hex_color($_POST['mdei_primary_color']) ?: '#2563eb';
            update_option('mdei_primary_color', $color);
        }

        $int_fields = ['mdei_invoice_digits'];
        foreach ($int_fields as $field) {
            if (isset($_POST[$field])) {
                update_option($field, (int) $_POST[$field]);
            }
        }

        $checkbox_fields = [
            'mdei_invoice_yearly_reset', 'mdei_kleinunternehmer', 'mdei_zugferd_enabled',
            'mdei_xrechnung_enabled', 'mdei_gobd_hash_enabled', 'mdei_email_attach_pdf',
            'mdei_auto_generate',
        ];

        foreach ($checkbox_fields as $field) {
            update_option($field, isset($_POST[$field]) ? 'yes' : 'no');
        }

        if (isset($_POST['mdei_generate_on_status'])) {
            $statuses = array_map('sanitize_text_field', (array) $_POST['mdei_generate_on_status']);
            update_option('mdei_generate_on_status', $statuses);
        }

        add_action('admin_notices', function () {
            echo '<div class="notice notice-success is-dismissible"><p>Einstellungen gespeichert.</p></div>';
        });
    }

    /**
     * Rechnungs-Button in WooCommerce-Bestellübersicht
     */
    public function add_order_action_button($order): void {
        $invoice = MDEI_Invoice::get_by_order_id($order->get_id());
        if ($invoice && $invoice->get_pdf_path()) {
            $url = wp_nonce_url(
                admin_url('admin-ajax.php?action=mdei_download_invoice&invoice_id=' . $invoice->get_id()),
                'mdei_admin_nonce',
                'nonce'
            );
            printf(
                '<a class="button tips" href="%s" data-tip="%s" target="_blank"><span class="dashicons dashicons-pdf" style="margin-top:3px"></span></a>',
                esc_url($url),
                esc_attr('Rechnung ' . $invoice->get_invoice_number() . ' herunterladen')
            );
        }
    }

    /**
     * Metabox in WooCommerce-Bestelldetails
     */
    public function add_invoice_metabox(): void {
        $screen = function_exists('wc_get_page_screen_id') ? wc_get_page_screen_id('shop-order') : 'shop_order';
        add_meta_box(
            'mdei_invoice',
            'ModulDeck E-Invoice',
            [$this, 'render_invoice_metabox'],
            $screen,
            'side',
            'high'
        );
        // Legacy screen
        add_meta_box(
            'mdei_invoice',
            'ModulDeck E-Invoice',
            [$this, 'render_invoice_metabox'],
            'shop_order',
            'side',
            'high'
        );
    }

    public function render_invoice_metabox($post_or_order): void {
        $order_id = $post_or_order instanceof WP_Post ? $post_or_order->ID : $post_or_order->get_id();
        $invoice = MDEI_Invoice::get_by_order_id($order_id);

        if ($invoice) {
            $download_url = wp_nonce_url(
                admin_url('admin-ajax.php?action=mdei_download_invoice&invoice_id=' . $invoice->get_id()),
                'mdei_admin_nonce',
                'nonce'
            );
            echo '<div style="padding:8px 0">';
            echo '<p><strong>' . esc_html($invoice->get_invoice_number()) . '</strong></p>';
            echo '<p>Datum: ' . esc_html($invoice->get_formatted_date()) . '</p>';
            echo '<p>Betrag: ' . esc_html($invoice->get_formatted_total()) . '</p>';
            if ($invoice->get_hash()) {
                echo '<p style="font-size:11px;color:#666">GoBD-Hash: <code style="font-size:10px">' . esc_html(substr($invoice->get_hash(), 0, 20)) . '...</code></p>';
            }
            echo '<a href="' . esc_url($download_url) . '" class="button" target="_blank">PDF herunterladen</a>';
            if ($invoice->get_xml_path()) {
                echo ' <a href="' . esc_url($download_url . '&type=xml') . '" class="button">XML herunterladen</a>';
            }
            echo '</div>';
        } else {
            echo '<div style="padding:8px 0">';
            echo '<p>Noch keine Rechnung erstellt.</p>';
            echo '<button type="button" class="button button-primary mdei-generate-invoice" data-order-id="' . esc_attr($order_id) . '">Rechnung jetzt erstellen</button>';
            echo '</div>';
        }
    }

    /**
     * AJAX: Manuelle Rechnungserstellung
     */
    public function ajax_generate_invoice(): void {
        check_ajax_referer('mdei_admin_nonce', 'nonce');

        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error('Keine Berechtigung.');
        }

        $order_id = absint( wp_unslash( $_POST['order_id'] ?? 0 ) );
        if (!$order_id) {
            wp_send_json_error('Keine Bestell-ID.');
        }

        if (!MDEI_Settings::has_company_name()) {
            wp_send_json_error('Bitte zuerst in den Einstellungen die Firmendaten (mindestens den Firmennamen) eintragen.');
        }

        $invoice = MDEI_Invoice::create_from_order($order_id);
        if ($invoice) {
            wp_send_json_success([
                'invoice_number' => $invoice->get_invoice_number(),
                'message'        => 'Rechnung ' . esc_html($invoice->get_invoice_number()) . ' erfolgreich erstellt.',
            ]);
        }

        wp_send_json_error('Rechnung konnte nicht erstellt werden.');
    }
}
