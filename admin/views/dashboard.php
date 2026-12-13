<?php
defined('ABSPATH') || exit;
/**
 * @var array  $invoices     Array von MDEI_Invoice-Objekten
 * @var int    $total        Gesamtanzahl Rechnungen
 * @var int    $total_pages  Seiten gesamt
 * @var int    $page         Aktuelle Seite
 * @var string $nonce        Admin-Nonce
 */
?>
<div class="wrap mdei-dashboard">

    <?php $setup_param = isset($_GET['setup']) ? sanitize_text_field( wp_unslash( $_GET['setup'] ) ) : '';
    if ($setup_param === 'complete'): ?>
        <div class="notice notice-success is-dismissible">
            <p><strong>Setup abgeschlossen!</strong> ModulDeck E-Invoice ist einsatzbereit. Deine Rechnungen werden jetzt automatisch erstellt.</p>
        </div>
    <?php endif; ?>

    <div class="mdei-header">
        <div>
            <h1>Rechnungen</h1>
            <p class="mdei-header-count"><?php echo esc_html($total); ?> Rechnungen gesamt</p>
        </div>
        <div class="mdei-header-actions">
            <a href="<?php echo esc_url(admin_url('admin.php?page=mdei-export')); ?>" class="button">Export</a>
            <a href="<?php echo esc_url(admin_url('admin.php?page=mdei-settings')); ?>" class="button">Einstellungen</a>
        </div>
    </div>

    <?php if (empty($invoices)): ?>
        <div class="mdei-empty-state">
            <span class="dashicons dashicons-media-spreadsheet" style="font-size:48px;color:#94a3b8;width:48px;height:48px;"></span>
            <h3>Noch keine Rechnungen vorhanden</h3>
            <p>Rechnungen werden automatisch erstellt, sobald eine Bestellung den konfigurierten Status erreicht.</p>
        </div>
    <?php else: ?>
        <table class="wp-list-table widefat fixed striped mdei-table">
            <thead>
                <tr>
                    <th class="column-number" style="width:15%;">Rechnungsnr.</th>
                    <th class="column-date" style="width:12%;">Datum</th>
                    <th class="column-type" style="width:10%;">Typ</th>
                    <th class="column-order" style="width:12%;">Bestellung</th>
                    <th class="column-customer" style="width:20%;">Kunde</th>
                    <th class="column-amount" style="width:12%;text-align:right;">Betrag</th>
                    <th class="column-status" style="width:9%;">Status</th>
                    <th class="column-actions" style="width:10%;">Aktionen</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($invoices as $invoice):
                    $order = wc_get_order($invoice->get_order_id());
                    $customer_name = $order ? $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() : '—';
                    $is_cancelled = $invoice->is_cancelled();
                    $is_storno = $invoice->get_invoice_type() === 'cancellation';
                    $download_url = wp_nonce_url(
                        admin_url('admin-ajax.php?action=mdei_download_invoice&invoice_id=' . $invoice->get_id()),
                        'mdei_admin_nonce',
                        'nonce'
                    );
                ?>
                    <tr class="<?php echo $is_cancelled ? 'mdei-row-cancelled' : ''; ?> <?php echo $is_storno ? 'mdei-row-storno' : ''; ?>">
                        <td class="column-number">
                            <strong><?php echo esc_html($invoice->get_invoice_number()); ?></strong>
                        </td>
                        <td class="column-date"><?php echo esc_html($invoice->get_formatted_date()); ?></td>
                        <td class="column-type">
                            <?php if ($is_storno): ?>
                                <span class="mdei-badge mdei-badge-storno">Storno</span>
                            <?php else: ?>
                                <span class="mdei-badge mdei-badge-invoice">Rechnung</span>
                            <?php endif; ?>
                        </td>
                        <td class="column-order">
                            <?php if ($order): ?>
                                <a href="<?php echo esc_url($order->get_edit_order_url()); ?>">#<?php echo esc_html($order->get_order_number()); ?></a>
                            <?php else: ?>
                                #<?php echo esc_html($invoice->get_order_id()); ?>
                            <?php endif; ?>
                        </td>
                        <td class="column-customer"><?php echo esc_html($customer_name); ?></td>
                        <td class="column-amount" style="text-align:right;">
                            <?php echo esc_html($invoice->get_formatted_total()); ?>
                        </td>
                        <td class="column-status">
                            <?php if ($is_cancelled): ?>
                                <span class="mdei-badge mdei-badge-cancelled">Storniert</span>
                            <?php elseif ($invoice->get_hash()): ?>
                                <span class="mdei-badge mdei-badge-ok" title="GoBD-Hash vorhanden">Geprüft</span>
                            <?php else: ?>
                                <span class="mdei-badge mdei-badge-ok">OK</span>
                            <?php endif; ?>
                        </td>
                        <td class="column-actions">
                            <?php if ($invoice->get_pdf_path()): ?>
                                <a href="<?php echo esc_url($download_url); ?>" class="button button-small" title="PDF herunterladen" target="_blank">
                                    <span class="dashicons dashicons-pdf" style="font-size:16px;width:16px;height:16px;vertical-align:text-bottom;"></span>
                                </a>
                            <?php endif; ?>
                            <?php if ($invoice->get_xml_path()): ?>
                                <a href="<?php echo esc_url($download_url . '&type=xml'); ?>" class="button button-small" title="XML herunterladen" target="_blank">
                                    <span class="dashicons dashicons-media-code" style="font-size:16px;width:16px;height:16px;vertical-align:text-bottom;"></span>
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($total_pages > 1): ?>
            <div class="mdei-pagination">
                <?php
                echo wp_kses_post( paginate_links([
                    'base'      => add_query_arg('paged', '%#%'),
                    'format'    => '',
                    'current'   => $page,
                    'total'     => $total_pages,
                    'prev_text' => '&laquo; Zurück',
                    'next_text' => 'Weiter &raquo;',
                ]) );
                ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
