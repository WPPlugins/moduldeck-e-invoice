<?php
defined('ABSPATH') || exit;
/**
 * @var array $company       Firmendaten
 * @var array $number_format Rechnungsnummern-Format
 */

$is_klein = MDEI_Settings::is_kleinunternehmer();
$zugferd = MDEI_Settings::is_zugferd_enabled();
$zugferd_profile = MDEI_Settings::get_zugferd_profile();
$xrechnung = MDEI_Settings::is_xrechnung_enabled();
$gobd = MDEI_Settings::is_gobd_hash_enabled();
$email_pdf = MDEI_Settings::is_email_attach_enabled();
$auto = MDEI_Settings::is_auto_generate();
$statuses = MDEI_Settings::get_generate_statuses();
$primary_color = MDEI_Settings::get_primary_color();

$wc_statuses = function_exists('wc_get_order_statuses') ? wc_get_order_statuses() : [];
?>
<div class="wrap mdei-settings">
    <h1>ModulDeck E-Invoice Einstellungen</h1>

    <form method="post" action="">
        <?php wp_nonce_field('mdei_settings_nonce'); ?>
        <input type="hidden" name="mdei_save_settings" value="1">

        <!-- Tab-Navigation -->
        <nav class="mdei-tabs">
            <a href="#mdei-tab-company" class="mdei-tab active" data-tab="mdei-tab-company">Firmendaten</a>
            <a href="#mdei-tab-invoice" class="mdei-tab" data-tab="mdei-tab-invoice">Rechnung</a>
            <a href="#mdei-tab-einvoice" class="mdei-tab" data-tab="mdei-tab-einvoice">E-Rechnung</a>
            <a href="#mdei-tab-automation" class="mdei-tab" data-tab="mdei-tab-automation">Automatisierung</a>
        </nav>

        <!-- Tab: Firmendaten -->
        <div id="mdei-tab-company" class="mdei-tab-content active">
            <div class="mdei-card">
                <h2>Unternehmensdaten</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="mdei_company_name">Firmenname</label></th>
                        <td><input type="text" id="mdei_company_name" name="mdei_company_name" value="<?php echo esc_attr($company['name']); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label for="mdei_company_address">Straße & Hausnr.</label></th>
                        <td><input type="text" id="mdei_company_address" name="mdei_company_address" value="<?php echo esc_attr($company['address']); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label for="mdei_company_zip">PLZ / Ort</label></th>
                        <td>
                            <input type="text" id="mdei_company_zip" name="mdei_company_zip" value="<?php echo esc_attr($company['zip']); ?>" style="width:80px;">
                            <input type="text" id="mdei_company_city" name="mdei_company_city" value="<?php echo esc_attr($company['city']); ?>" style="width:200px;">
                        </td>
                    </tr>
                    <tr>
                        <th><label for="mdei_company_country">Land</label></th>
                        <td>
                            <select id="mdei_company_country" name="mdei_company_country">
                                <option value="DE" <?php selected($company['country'], 'DE'); ?>>Deutschland</option>
                                <option value="AT" <?php selected($company['country'], 'AT'); ?>>Österreich</option>
                                <option value="CH" <?php selected($company['country'], 'CH'); ?>>Schweiz</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="mdei_company_email">E-Mail</label></th>
                        <td><input type="email" id="mdei_company_email" name="mdei_company_email" value="<?php echo esc_attr($company['email']); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label for="mdei_company_phone">Telefon</label></th>
                        <td><input type="tel" id="mdei_company_phone" name="mdei_company_phone" value="<?php echo esc_attr($company['phone']); ?>" class="regular-text"></td>
                    </tr>
                </table>
            </div>

            <div class="mdei-card">
                <h2>Steuerdaten</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="mdei_company_vat_id">USt-IdNr.</label></th>
                        <td><input type="text" id="mdei_company_vat_id" name="mdei_company_vat_id" value="<?php echo esc_attr($company['vat_id']); ?>" class="regular-text" placeholder="DE123456789"></td>
                    </tr>
                    <tr>
                        <th><label for="mdei_company_tax_number">Steuernummer</label></th>
                        <td><input type="text" id="mdei_company_tax_number" name="mdei_company_tax_number" value="<?php echo esc_attr($company['tax_number']); ?>" class="regular-text" placeholder="123/456/78901"></td>
                    </tr>
                    <tr>
                        <th><label for="mdei_kleinunternehmer">Kleinunternehmer</label></th>
                        <td>
                            <label>
                                <input type="checkbox" id="mdei_kleinunternehmer" name="mdei_kleinunternehmer" value="yes" <?php checked($is_klein); ?>>
                                Kleinunternehmerregelung nach §19 UStG anwenden
                            </label>
                            <p class="description">Keine MwSt auf Rechnungen ausweisen.</p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="mdei-card">
                <h2>Bankverbindung</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="mdei_company_bank_name">Bankname</label></th>
                        <td><input type="text" id="mdei_company_bank_name" name="mdei_company_bank_name" value="<?php echo esc_attr($company['bank_name']); ?>" class="regular-text"></td>
                    </tr>
                    <tr>
                        <th><label for="mdei_company_iban">IBAN</label></th>
                        <td><input type="text" id="mdei_company_iban" name="mdei_company_iban" value="<?php echo esc_attr($company['iban']); ?>" class="regular-text" placeholder="DE89 3704 0044 0532 0130 00"></td>
                    </tr>
                    <tr>
                        <th><label for="mdei_company_bic">BIC</label></th>
                        <td><input type="text" id="mdei_company_bic" name="mdei_company_bic" value="<?php echo esc_attr($company['bic']); ?>" class="regular-text"></td>
                    </tr>
                </table>
            </div>

            <div class="mdei-card">
                <h2>Logo</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="mdei_company_logo">Logo-URL</label></th>
                        <td>
                            <input type="text" id="mdei_company_logo" name="mdei_company_logo" value="<?php echo esc_attr($company['logo']); ?>" class="regular-text">
                            <button type="button" class="button mdei-upload-logo">Bild auswählen</button>
                            <?php if ($company['logo']): ?>
                                <div style="margin-top:8px;"><img src="<?php echo esc_url($company['logo']); ?>" style="max-height:60px;"></div>
                            <?php endif; ?>
                            <p class="description">Empfohlen: PNG mit transparentem Hintergrund, max. 300x100px</p>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Tab: Rechnung -->
        <div id="mdei-tab-invoice" class="mdei-tab-content">
            <div class="mdei-card">
                <h2>Rechnungsnummern-Format</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="mdei_invoice_prefix">Prefix</label></th>
                        <td><input type="text" id="mdei_invoice_prefix" name="mdei_invoice_prefix" value="<?php echo esc_attr($number_format['prefix']); ?>" style="width:120px;" placeholder="RE-"></td>
                    </tr>
                    <tr>
                        <th><label for="mdei_invoice_digits">Ziffernanzahl</label></th>
                        <td><input type="number" id="mdei_invoice_digits" name="mdei_invoice_digits" value="<?php echo esc_attr($number_format['digits']); ?>" min="2" max="10" style="width:80px;"></td>
                    </tr>
                    <tr>
                        <th><label for="mdei_invoice_suffix">Suffix</label></th>
                        <td><input type="text" id="mdei_invoice_suffix" name="mdei_invoice_suffix" value="<?php echo esc_attr($number_format['suffix']); ?>" style="width:120px;" placeholder="optional"></td>
                    </tr>
                    <tr>
                        <th><label for="mdei_invoice_yearly_reset">Jährlicher Reset</label></th>
                        <td>
                            <label>
                                <input type="checkbox" id="mdei_invoice_yearly_reset" name="mdei_invoice_yearly_reset" value="yes" <?php checked($number_format['yearly_reset']); ?>>
                                Nummernkreis jedes Jahr zurücksetzen
                            </label>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="mdei-card">
                <h2>Design</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="mdei_primary_color">Primärfarbe</label></th>
                        <td>
                            <input type="color" id="mdei_primary_color" name="mdei_primary_color" value="<?php echo esc_attr($primary_color); ?>">
                            <span style="margin-left:8px;color:#64748b;"><?php echo esc_html($primary_color); ?></span>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Tab: E-Rechnung -->
        <div id="mdei-tab-einvoice" class="mdei-tab-content">
            <div class="mdei-card">
                <h2>ZUGFeRD / Factur-X</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="mdei_zugferd_enabled">ZUGFeRD 2.0</label></th>
                        <td>
                            <label>
                                <input type="checkbox" id="mdei_zugferd_enabled" name="mdei_zugferd_enabled" value="yes" <?php checked($zugferd); ?>>
                                ZUGFeRD/Factur-X XML in PDF einbetten
                            </label>
                            <p class="description">Hybrid-Rechnung: Mensch-lesbare PDF mit maschinen-lesbarem XML.</p>
                        </td>
                    </tr>
                    <tr>
                        <th><label for="mdei_zugferd_profile">Profil</label></th>
                        <td>
                            <select id="mdei_zugferd_profile" name="mdei_zugferd_profile">
                                <option value="minimum" <?php selected($zugferd_profile, 'minimum'); ?>>MINIMUM</option>
                                <option value="basicwl" <?php selected($zugferd_profile, 'basicwl'); ?>>BASIC WL</option>
                                <option value="basic" <?php selected($zugferd_profile, 'basic'); ?>>BASIC</option>
                                <option value="en16931" <?php selected($zugferd_profile, 'en16931'); ?>>EN 16931 (Comfort) – Empfohlen</option>
                                <option value="extended" <?php selected($zugferd_profile, 'extended'); ?>>EXTENDED</option>
                            </select>
                            <p class="description">EN 16931 erfüllt die Anforderungen der E-Rechnungspflicht.</p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="mdei-card">
                <h2>XRechnung</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="mdei_xrechnung_enabled">XRechnung 3.0</label></th>
                        <td>
                            <label>
                                <input type="checkbox" id="mdei_xrechnung_enabled" name="mdei_xrechnung_enabled" value="yes" <?php checked($xrechnung); ?>>
                                Zusätzlich XRechnung-XML generieren
                            </label>
                            <p class="description">Pflicht bei Rechnungen an öffentliche Auftraggeber (Bund, Länder, Kommunen).</p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="mdei-card">
                <h2>GoBD-Funktionen</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="mdei_gobd_hash_enabled">SHA-256 Hash</label></th>
                        <td>
                            <label>
                                <input type="checkbox" id="mdei_gobd_hash_enabled" name="mdei_gobd_hash_enabled" value="yes" <?php checked($gobd); ?>>
                                GoBD-Hashwert für jede Rechnung berechnen
                            </label>
                            <p class="description">Dokumenten-Integrität nachweisen. Wichtig für die Betriebsprüfung.</p>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Tab: Automatisierung -->
        <div id="mdei-tab-automation" class="mdei-tab-content">
            <div class="mdei-card">
                <h2>Automatische Rechnungserstellung</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="mdei_auto_generate">Automatisch erstellen</label></th>
                        <td>
                            <label>
                                <input type="checkbox" id="mdei_auto_generate" name="mdei_auto_generate" value="yes" <?php checked($auto); ?>>
                                Rechnung automatisch bei Bestellstatus-Wechsel erstellen
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th><label>Auslöser-Status</label></th>
                        <td>
                            <?php foreach ($wc_statuses as $status_key => $status_label): ?>
                                <label style="display:block;margin-bottom:4px;">
                                    <input type="checkbox" name="mdei_generate_on_status[]" value="<?php echo esc_attr($status_key); ?>" <?php checked(in_array($status_key, $statuses, true)); ?>>
                                    <?php echo esc_html($status_label); ?>
                                </label>
                            <?php endforeach; ?>
                            <p class="description">Rechnung wird erstellt, wenn eine Bestellung diesen Status erreicht.</p>
                        </td>
                    </tr>
                </table>
            </div>

            <div class="mdei-card">
                <h2>E-Mail-Versand</h2>
                <table class="form-table">
                    <tr>
                        <th><label for="mdei_email_attach_pdf">PDF anhängen</label></th>
                        <td>
                            <label>
                                <input type="checkbox" id="mdei_email_attach_pdf" name="mdei_email_attach_pdf" value="yes" <?php checked($email_pdf); ?>>
                                Rechnung als PDF an WooCommerce-E-Mails anhängen
                            </label>
                            <p class="description">Wird an Bestellbestätigungen und Rechnungs-E-Mails angehängt.</p>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <?php submit_button('Einstellungen speichern', 'primary', 'submit', true); ?>
    </form>
</div>
