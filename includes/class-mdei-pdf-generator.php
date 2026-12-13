<?php
defined('ABSPATH') || exit;

/**
 * PDF-Rechnungs-Generator mit deutschem Rechnungslayout
 * Nutzt dompdf als leichtgewichtige PDF-Engine
 */
class MDEI_PDF_Generator {

    /**
     * PDF-Rechnung generieren
     */
    public function generate(MDEI_Invoice $invoice, WC_Order $order): string {
        $html = $this->build_html($invoice, $order);
        $pdf_content = $this->render_pdf($html);

        // Dateiname und Pfad
        $year = gmdate('Y', strtotime($invoice->get_invoice_date()));
        $subdir = MDEI_Settings::get_invoice_storage_dir($invoice->get_invoice_number(), $year);

        $filename = sanitize_file_name($invoice->get_invoice_number() . '.pdf');
        $filepath = $subdir . '/' . $filename;
        file_put_contents($filepath, $pdf_content);

        return $filepath;
    }

    /**
     * Logo-URL in lokalen Dateipfad umwandeln (für dompdf ohne Remote-Zugriff)
     */
    private function resolve_logo_path(string $url): string {
        if (!$url) {
            return '';
        }
        // WordPress-Attachment: URL → lokaler Pfad
        $upload_dir = wp_upload_dir();
        if (strpos($url, $upload_dir['baseurl']) === 0) {
            $local = str_replace($upload_dir['baseurl'], $upload_dir['basedir'], $url);
            if (file_exists($local)) {
                return $local;
            }
        }
        return '';
    }

    private function build_html(MDEI_Invoice $invoice, WC_Order $order): string {
        $company = MDEI_Settings::get_company_data();
        $color = sanitize_hex_color(MDEI_Settings::get_primary_color()) ?: '#2563eb';
        // Logo als lokalen Pfad auflösen (SSRF-Schutz: kein Remote-Zugriff)
        $logo_path = $this->resolve_logo_path($company['logo']);
        $is_cancellation = $invoice->get_invoice_type() === 'cancellation';
        $doc_title = $is_cancellation ? 'Stornorechnung' : 'Rechnung';

        // Kundenadresse
        $billing_name = trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name());
        $billing_company = $order->get_billing_company();

        ob_start();
        ?>
        <!DOCTYPE html>
        <html lang="de">
        <head>
            <meta charset="UTF-8">
            <style>
                * { margin: 0; padding: 0; box-sizing: border-box; }
                body { font-family: DejaVu Sans, Arial, Helvetica, sans-serif; font-size: 10pt; color: #1f2937; line-height: 1.5; }
                .page { padding: 40px 50px; }
                .header { display: table; width: 100%; margin-bottom: 30px; }
                .header-left { display: table-cell; width: 60%; vertical-align: top; }
                .header-right { display: table-cell; width: 40%; vertical-align: top; text-align: right; }
                .logo img { max-height: 60px; max-width: 200px; }
                .company-name { font-size: 16pt; font-weight: bold; color: <?php echo esc_attr($color); ?>; margin-bottom: 4px; }
                .company-details { font-size: 8pt; color: #6b7280; }
                .sender-line { font-size: 7pt; color: #9ca3af; border-bottom: 1px solid #e5e7eb; padding-bottom: 3px; margin-bottom: 10px; }
                .address-block { margin-bottom: 25px; }
                .address-block .name { font-weight: bold; }
                .doc-info { display: table; width: 100%; margin-bottom: 25px; }
                .doc-info-left { display: table-cell; width: 50%; vertical-align: top; }
                .doc-info-right { display: table-cell; width: 50%; vertical-align: top; }
                .doc-title { font-size: 18pt; font-weight: bold; color: <?php echo esc_attr($color); ?>; margin-bottom: 10px; }
                .info-table { width: 100%; }
                .info-table td { padding: 2px 0; font-size: 9pt; }
                .info-table td:first-child { color: #6b7280; width: 130px; }
                table.items { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
                table.items thead th { background: <?php echo esc_attr($color); ?>; color: #fff; padding: 8px 10px; font-size: 9pt; text-align: left; }
                table.items thead th:last-child,
                table.items thead th:nth-child(3),
                table.items thead th:nth-child(4),
                table.items thead th:nth-child(5) { text-align: right; }
                table.items tbody td { padding: 8px 10px; border-bottom: 1px solid #e5e7eb; font-size: 9pt; }
                table.items tbody td:last-child,
                table.items tbody td:nth-child(3),
                table.items tbody td:nth-child(4),
                table.items tbody td:nth-child(5) { text-align: right; }
                table.items tbody tr:nth-child(even) { background: #f9fafb; }
                .totals { width: 300px; margin-left: auto; margin-bottom: 25px; }
                .totals table { width: 100%; }
                .totals td { padding: 4px 0; font-size: 9pt; }
                .totals td:last-child { text-align: right; }
                .totals .total-row { border-top: 2px solid <?php echo esc_attr($color); ?>; font-weight: bold; font-size: 11pt; }
                .totals .total-row td { padding-top: 8px; }
                .kleinunternehmer { font-size: 8pt; color: #6b7280; margin-bottom: 20px; font-style: italic; }
                .payment-info { margin-bottom: 25px; }
                .payment-info h4 { font-size: 10pt; color: <?php echo esc_attr($color); ?>; margin-bottom: 5px; }
                .payment-info p { font-size: 9pt; }
                .footer { position: fixed; bottom: 30px; left: 50px; right: 50px; border-top: 1px solid #e5e7eb; padding-top: 10px; }
                .footer-cols { display: table; width: 100%; }
                .footer-col { display: table-cell; width: 33.33%; font-size: 7pt; color: #9ca3af; vertical-align: top; }
                .footer-col:nth-child(2) { text-align: center; }
                .footer-col:last-child { text-align: right; }
                <?php if ($is_cancellation): ?>
                .watermark { position: fixed; top: 40%; left: 15%; font-size: 60pt; color: rgba(239, 68, 68, 0.1); transform: rotate(-30deg); font-weight: bold; }
                <?php endif; ?>
            </style>
        </head>
        <body>
        <div class="page">
            <?php if ($is_cancellation): ?>
            <div class="watermark">STORNO</div>
            <?php endif; ?>

            <!-- Header -->
            <div class="header">
                <div class="header-left">
                    <?php if ($logo_path): ?>
                    <div class="logo"><img src="<?php echo esc_attr($logo_path); ?>" alt="Logo"></div>
                    <?php else: ?>
                    <div class="company-name"><?php echo esc_html($company['name']); ?></div>
                    <?php endif; ?>
                </div>
                <div class="header-right">
                    <div class="company-name"><?php echo esc_html($company['name']); ?></div>
                    <div class="company-details">
                        <?php echo esc_html($company['address']); ?><br>
                        <?php echo esc_html($company['zip'] . ' ' . $company['city']); ?><br>
                        <?php if ($company['email']): ?>
                        <?php echo esc_html($company['email']); ?><br>
                        <?php endif; ?>
                        <?php if ($company['phone']): ?>
                        <?php echo esc_html($company['phone']); ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Absenderzeile + Empfänger -->
            <div class="sender-line">
                <?php echo esc_html($company['name'] . ' · ' . $company['address'] . ' · ' . $company['zip'] . ' ' . $company['city']); ?>
            </div>
            <div class="address-block">
                <?php if ($billing_company): ?>
                <div class="name"><?php echo esc_html($billing_company); ?></div>
                <?php endif; ?>
                <div class="name"><?php echo esc_html($billing_name); ?></div>
                <div><?php echo esc_html($order->get_billing_address_1()); ?></div>
                <?php if ($order->get_billing_address_2()): ?>
                <div><?php echo esc_html($order->get_billing_address_2()); ?></div>
                <?php endif; ?>
                <div><?php echo esc_html($order->get_billing_postcode() . ' ' . $order->get_billing_city()); ?></div>
                <div><?php echo esc_html(WC()->countries->countries[$order->get_billing_country()] ?? $order->get_billing_country()); ?></div>
            </div>

            <!-- Dokumentinfo -->
            <div class="doc-info">
                <div class="doc-info-left">
                    <div class="doc-title"><?php echo esc_html($doc_title); ?></div>
                </div>
                <div class="doc-info-right">
                    <table class="info-table">
                        <tr><td>Rechnungsnr.:</td><td><strong><?php echo esc_html($invoice->get_invoice_number()); ?></strong></td></tr>
                        <tr><td>Rechnungsdatum:</td><td><?php echo esc_html($invoice->get_formatted_date()); ?></td></tr>
                        <tr><td>Bestellnr.:</td><td><?php echo esc_html($order->get_order_number()); ?></td></tr>
                        <tr><td>Bestelldatum:</td><td><?php echo esc_html(date_i18n('d.m.Y', strtotime((string) $order->get_date_created()))); ?></td></tr>
                        <?php if ($company['vat_id']): ?>
                        <tr><td>USt-IdNr.:</td><td><?php echo esc_html($company['vat_id']); ?></td></tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

            <!-- Positionen -->
            <table class="items">
                <thead>
                    <tr>
                        <th style="width:5%">Pos.</th>
                        <th style="width:40%">Bezeichnung</th>
                        <th style="width:10%">Menge</th>
                        <th style="width:15%">Einzelpreis</th>
                        <th style="width:10%">MwSt</th>
                        <th style="width:20%">Gesamt</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $pos = 1;
                    foreach ($order->get_items() as $item):
                        $product = $item->get_product();
                        $qty = $item->get_quantity();
                        $line_total = (float) $item->get_total();
                        $line_tax = (float) $item->get_total_tax();
                        $unit_price = $qty > 0 ? $line_total / $qty : 0;
                        $tax_rate = $line_total > 0 ? round(($line_tax / $line_total) * 100, 0) : 19;
                        if ($is_cancellation) {
                            $line_total = -abs($line_total);
                            $line_tax = -abs($line_tax);
                        }
                    ?>
                    <tr>
                        <td><?php echo (int) $pos++; ?></td>
                        <td>
                            <?php echo esc_html($item->get_name()); ?>
                            <?php if ($product && $product->get_sku()): ?>
                            <br><small style="color:#9ca3af">Art.-Nr.: <?php echo esc_html($product->get_sku()); ?></small>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html($qty); ?></td>
                        <td><?php echo esc_html( number_format($unit_price, 2, ',', '.') ); ?> €</td>
                        <td><?php echo MDEI_Settings::is_kleinunternehmer() ? '-' : esc_html( (float) $tax_rate . '%' ); ?></td>
                        <td><?php echo esc_html( number_format($line_total, 2, ',', '.') ); ?> €</td>
                    </tr>
                    <?php endforeach; ?>

                    <?php
                    // Versandkosten
                    foreach ($order->get_shipping_methods() as $shipping):
                        $ship_total = (float) $shipping->get_total();
                        $ship_tax = (float) $shipping->get_total_tax();
                        $ship_tax_rate = $ship_total > 0 ? round(($ship_tax / $ship_total) * 100, 0) : 0;
                        if ($is_cancellation) {
                            $ship_total = -abs($ship_total);
                        }
                    ?>
                    <tr>
                        <td><?php echo (int) $pos++; ?></td>
                        <td>Versand: <?php echo esc_html($shipping->get_name()); ?></td>
                        <td>1</td>
                        <td><?php echo esc_html( number_format($ship_total, 2, ',', '.') ); ?> €</td>
                        <td><?php echo MDEI_Settings::is_kleinunternehmer() ? '-' : esc_html( (float) $ship_tax_rate . '%' ); ?></td>
                        <td><?php echo esc_html( number_format($ship_total, 2, ',', '.') ); ?> €</td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <!-- Summen -->
            <div class="totals">
                <table>
                    <tr>
                        <td>Zwischensumme (netto):</td>
                        <td><?php echo number_format($invoice->get_total_net(), 2, ',', '.'); ?> €</td>
                    </tr>
                    <?php if (!MDEI_Settings::is_kleinunternehmer()): ?>
                        <?php foreach ($order->get_tax_totals() as $tax):
                            $tax_amount = $is_cancellation ? -abs((float) $tax->amount) : (float) $tax->amount;
                        ?>
                        <tr>
                            <td><?php echo esc_html($tax->label); ?>:</td>
                            <td><?php echo number_format($tax_amount, 2, ',', '.'); ?> €</td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <tr class="total-row">
                        <td>Gesamtbetrag:</td>
                        <td><?php echo number_format($invoice->get_total_gross(), 2, ',', '.'); ?> €</td>
                    </tr>
                </table>
            </div>

            <?php if (MDEI_Settings::is_kleinunternehmer()): ?>
            <div class="kleinunternehmer">
                Gemäß § 19 UStG wird keine Umsatzsteuer berechnet (Kleinunternehmerregelung).
            </div>
            <?php endif; ?>

            <!-- Zahlungsinformationen -->
            <div class="payment-info">
                <h4>Zahlungsinformationen</h4>
                <p>
                    Zahlungsart: <?php echo esc_html($order->get_payment_method_title()); ?><br>
                    <?php if ($company['iban']): ?>
                    IBAN: <?php echo esc_html($company['iban']); ?><br>
                    <?php endif; ?>
                    <?php if ($company['bic']): ?>
                    BIC: <?php echo esc_html($company['bic']); ?><br>
                    <?php endif; ?>
                    <?php if ($company['bank_name']): ?>
                    Bank: <?php echo esc_html($company['bank_name']); ?>
                    <?php endif; ?>
                </p>
            </div>

            <!-- Footer -->
            <div class="footer">
                <div class="footer-cols">
                    <div class="footer-col">
                        <?php echo esc_html($company['name']); ?><br>
                        <?php echo esc_html($company['address']); ?><br>
                        <?php echo esc_html($company['zip'] . ' ' . $company['city']); ?>
                    </div>
                    <div class="footer-col">
                        <?php if ($company['vat_id']): ?>USt-IdNr.: <?php echo esc_html($company['vat_id']); ?><br><?php endif; ?>
                        <?php if ($company['tax_number']): ?>St.-Nr.: <?php echo esc_html($company['tax_number']); ?><?php endif; ?>
                    </div>
                    <div class="footer-col">
                        <?php if ($company['iban']): ?>IBAN: <?php echo esc_html($company['iban']); ?><br><?php endif; ?>
                        <?php if ($company['bic']): ?>BIC: <?php echo esc_html($company['bic']); ?><?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        </body>
        </html>
        <?php
        return ob_get_clean();
    }

    /**
     * HTML zu PDF rendern (mit dompdf)
     */
    private function render_pdf(string $html): string {
        // Prüfe ob dompdf via Composer geladen ist
        $autoload = MDEI_PLUGIN_DIR . 'vendor/autoload.php';
        if (file_exists($autoload)) {
            require_once $autoload;
        }

        if (class_exists('Dompdf\Dompdf')) {
            $dompdf = new \Dompdf\Dompdf([
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
                'defaultFont' => 'DejaVu Sans',
                'fontDir' => MDEI_PLUGIN_DIR . 'assets/fonts',
                'fontCache' => wp_upload_dir()['basedir'] . '/moduldeck-e-invoice/font-cache',
            ]);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();
            return $dompdf->output();
        }

        // Fallback: mpdf
        if (class_exists('Mpdf\Mpdf')) {
            $mpdf = new \Mpdf\Mpdf([
                'mode' => 'utf-8',
                'format' => 'A4',
                'margin_left' => 0,
                'margin_right' => 0,
                'margin_top' => 0,
                'margin_bottom' => 0,
            ]);
            $mpdf->WriteHTML($html);
            return $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);
        }

        // Kein PDF-Renderer verfügbar – abbrechen statt ungültige Datei erzeugen
        throw new \RuntimeException(
            'ModulDeck E-Invoice benötigt dompdf oder mpdf zur PDF-Erzeugung. Bitte führe "composer install" im Plugin-Verzeichnis aus.'
        );
    }
}
