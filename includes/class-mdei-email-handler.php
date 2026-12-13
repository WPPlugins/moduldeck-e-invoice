<?php
defined('ABSPATH') || exit;

/**
 * E-Mail-Handler: Hängt PDF-Rechnungen an WooCommerce-E-Mails an
 */
class MDEI_Email_Handler {

    public static function init(): void {
        // Rechnung automatisch bei Statuswechsel generieren
        if (MDEI_Settings::is_auto_generate()) {
            add_action('woocommerce_order_status_changed', [self::class, 'on_status_change'], 10, 3);
        }

        // PDF an E-Mail anhängen
        if (MDEI_Settings::is_email_attach_enabled()) {
            add_filter('woocommerce_email_attachments', [self::class, 'attach_pdf'], 10, 3);
        }
    }

    /**
     * Bei Statuswechsel automatisch Rechnung generieren
     */
    public static function on_status_change(int $order_id, string $old_status, string $new_status): void {
        $trigger_statuses = MDEI_Settings::get_generate_statuses();
        $new_with_prefix = 'wc-' . $new_status;

        // Ein Fehler bei der Rechnungserstellung darf den Statuswechsel der Bestellung nie abbrechen
        try {
            if (in_array($new_with_prefix, $trigger_statuses, true)) {
                MDEI_Invoice::create_from_order($order_id);
            }

            // Storno bei Rückerstattung
            if ($new_status === 'refunded') {
                MDEI_Invoice::create_cancellation($order_id);
            }
        } catch (\Throwable $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('ModulDeck E-Invoice: Rechnung zu Bestellung ' . $order_id . ' nicht erstellt: ' . $e->getMessage());
            }
        }
    }

    /**
     * PDF-Rechnung an WooCommerce-E-Mails anhängen
     */
    public static function attach_pdf(array $attachments, string $email_id, $order): array {
        if (!$order instanceof WC_Order) {
            return $attachments;
        }

        // Nur bei relevanten E-Mails anhängen
        $allowed_emails = [
            'customer_completed_order',
            'customer_processing_order',
            'customer_invoice',
            'customer_on_hold_order',
        ];

        if (!in_array($email_id, $allowed_emails, true)) {
            return $attachments;
        }

        $invoice = MDEI_Invoice::get_by_order_id($order->get_id());
        if (!$invoice) {
            // Noch keine Rechnung vorhanden - jetzt erstellen
            $invoice = MDEI_Invoice::create_from_order($order->get_id());
        }

        if ($invoice && $invoice->get_pdf_path() && file_exists($invoice->get_pdf_path())) {
            $attachments[] = $invoice->get_pdf_path();
        }

        return $attachments;
    }
}
