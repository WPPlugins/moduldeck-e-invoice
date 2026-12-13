<?php
defined('ABSPATH') || exit;

/**
 * Frontend: Kunden-Download auf der Bestelldetail-Seite (Mein Konto)
 */
class MDEI_Frontend {

    public function __construct() {
        // Rechnungs-Download-Link auf der Bestelldetail-Seite
        add_action('woocommerce_order_details_after_order_table', [$this, 'render_download_link']);

        // Download-Endpoint registrieren
        add_action('init', [$this, 'register_endpoint']);
        add_action('template_redirect', [$this, 'handle_download']);
    }

    /**
     * Custom Rewrite-Endpoint für Rechnungs-Download
     */
    public function register_endpoint(): void {
        add_rewrite_endpoint('rechnung-download', EP_ROOT);
    }

    /**
     * Download-Link auf der Bestelldetailseite im Kundenkonto anzeigen
     */
    public function render_download_link($order): void {
        if (!$order instanceof WC_Order) {
            return;
        }

        $invoice = MDEI_Invoice::get_by_order_id($order->get_id());
        if (!$invoice || !$invoice->get_pdf_path() || !file_exists($invoice->get_pdf_path())) {
            return;
        }

        $download_url = $this->get_download_url($order->get_id());
        ?>
        <div class="mdei-customer-invoice" style="margin:20px 0;padding:16px 20px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px;">
            <h3 style="margin:0 0 8px;font-size:16px;">Rechnung</h3>
            <p style="margin:0 0 12px;color:#64748b;font-size:14px;">
                <?php echo esc_html($invoice->get_invoice_number()); ?> vom <?php echo esc_html($invoice->get_formatted_date()); ?>
            </p>
            <a href="<?php echo esc_url($download_url); ?>" class="button" target="_blank" style="display:inline-flex;align-items:center;gap:4px;">
                <span class="dashicons dashicons-pdf" style="font-size:16px;width:16px;height:16px;"></span>
                Rechnung herunterladen (PDF)
            </a>
        </div>
        <?php
    }

    /**
     * Sichere Download-URL generieren
     */
    private function get_download_url(int $order_id): string {
        return wp_nonce_url(
            add_query_arg([
                'mdei_download' => '1',
                'order_id'    => $order_id,
            ], home_url('/')),
            'mdei_customer_download_' . $order_id,
            'mdei_nonce'
        );
    }

    /**
     * Download-Request verarbeiten
     */
    public function handle_download(): void {
        $mdei_download = isset($_GET['mdei_download']) ? sanitize_text_field( wp_unslash( $_GET['mdei_download'] ) ) : '';
        if ($mdei_download !== '1') {
            return;
        }

        $order_id = absint( wp_unslash( $_GET['order_id'] ?? 0 ) );
        if (!$order_id) {
            wp_die('Ungültige Anfrage.');
        }

        // Nonce prüfen
        $mdei_nonce = isset($_GET['mdei_nonce']) ? sanitize_text_field( wp_unslash( $_GET['mdei_nonce'] ) ) : '';
        if (!wp_verify_nonce($mdei_nonce, 'mdei_customer_download_' . $order_id)) {
            wp_die('Sicherheitsüberprüfung fehlgeschlagen.');
        }

        // Benutzer muss eingeloggt sein
        if (!is_user_logged_in()) {
            wp_safe_redirect(wc_get_page_permalink('myaccount'));
            exit;
        }

        // Bestellzugehörigkeit prüfen
        $order = wc_get_order($order_id);
        if (!$order) {
            wp_die('Bestellung nicht gefunden.');
        }

        $current_user_id = get_current_user_id();
        if ((int) $order->get_customer_id() !== $current_user_id && !current_user_can('manage_woocommerce')) {
            wp_die('Keine Berechtigung für diese Bestellung.');
        }

        // Rechnung finden und ausliefern
        $invoice = MDEI_Invoice::get_by_order_id($order_id);
        if (!$invoice || !$invoice->get_pdf_path() || !file_exists($invoice->get_pdf_path())) {
            wp_die('Rechnung nicht gefunden.');
        }

        $filename = preg_replace('/[^a-zA-Z0-9_\-.]/', '_', $invoice->get_invoice_number() . '.pdf');
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($invoice->get_pdf_path()));
        header('Cache-Control: private, max-age=0, must-revalidate');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
        readfile( $invoice->get_pdf_path() ); // Direkter Output für PDF-Download – WP_Filesystem unterstützt kein Streaming
        exit;
    }
}
