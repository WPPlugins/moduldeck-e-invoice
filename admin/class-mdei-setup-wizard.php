<?php
defined('ABSPATH') || exit;

/**
 * 3-Schritt Setup-Wizard: Firmendaten → Design → E-Rechnung aktivieren
 */
class MDEI_Setup_Wizard {

    public function __construct() {
        add_action('admin_menu', [$this, 'add_page']);
        add_action('admin_init', [$this, 'save_step']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Skripte und Styles für den Setup-Wizard einreihen.
     *
     * @param string $hook_suffix Aktueller Admin-Seiten-Hook.
     * @return void
     */
    public function enqueue_assets(string $hook_suffix): void {
        // Nur auf der Setup-Wizard-Seite laden
        if (false === strpos($hook_suffix, 'mdei-setup')) {
            return;
        }
        wp_enqueue_style(
            'mdei-setup-wizard',
            MDEI_PLUGIN_URL . 'admin/css/mdei-setup-wizard.css',
            [],
            MDEI_VERSION
        );
        wp_enqueue_script(
            'mdei-setup-wizard',
            MDEI_PLUGIN_URL . 'admin/js/mdei-setup-wizard.js',
            [],
            MDEI_VERSION,
            true
        );
    }

    public function add_page(): void {
        $hook = add_submenu_page(
            '', // verstecktes Menü
            'ModulDeck E-Invoice Setup',
            'Setup',
            'manage_woocommerce',
            'mdei-setup',
            [$this, 'render']
        );

        // Versteckte Seiten bekommen von WordPress keinen Seitentitel. Titel vor admin-header.php setzen.
        if ($hook) {
            add_action('load-' . $hook, [$this, 'set_page_title']);
        }
    }

    /**
     * Seitentitel der versteckten Setup-Seite setzen.
     *
     * @return void
     */
    public function set_page_title(): void {
        global $title;
        $title = 'ModulDeck E-Invoice Setup';
    }

    public function render(): void {
        $step = max(1, min(3, absint( wp_unslash( $_GET['step'] ?? 1 ) )));
        $nonce = wp_create_nonce('mdei_setup_nonce');
        ?>
        <div class="wrap mdei-setup-wrap">
            <div class="mdei-setup-container">
                <div class="mdei-setup-header">
                    <h1>ModulDeck E-Invoice</h1>
                    <p class="mdei-setup-subtitle">In 3 Schritten zur E-Rechnung</p>
                </div>

                <div class="mdei-setup-steps">
                    <?php
                    $steps = [
                        1 => 'Firmendaten',
                        2 => 'Design',
                        3 => 'E-Rechnung',
                    ];
                    foreach ($steps as $num => $label): ?>
                        <div class="mdei-step <?php echo $num < $step ? 'completed' : ($num === $step ? 'active' : ''); ?>">
                            <span class="mdei-step-number"><?php echo $num < $step ? '&#10003;' : (int) $num; ?></span>
                            <span class="mdei-step-label"><?php echo esc_html($label); ?></span>
                        </div>
                        <?php if ($num < 3): ?>
                            <div class="mdei-step-connector <?php echo $num < $step ? 'completed' : ''; ?>"></div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>

                <div class="mdei-setup-body">
                    <?php
                    match ($step) {
                        1 => $this->render_step_company(),
                        2 => $this->render_step_design(),
                        3 => $this->render_step_einvoice(),
                    };
                    ?>
                </div>
            </div>
        </div>
        <?php
    }

    private function render_step_company(): void {
        $company = MDEI_Settings::get_company_data();
        $nonce = wp_create_nonce('mdei_setup_nonce');
        ?>
        <h2>Firmendaten eingeben</h2>
        <p class="description">Diese Daten erscheinen auf deinen Rechnungen. Du kannst sie jederzeit in den Einstellungen anpassen.</p>

        <form method="post" action="">
            <input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>">
            <input type="hidden" name="mdei_setup_step" value="1">

            <div class="mdei-field-group">
                <label for="mdei_company_name">Firmenname *</label>
                <input type="text" id="mdei_company_name" name="mdei_company_name" value="<?php echo esc_attr($company['name']); ?>" required>
            </div>

            <div class="mdei-field-group">
                <label for="mdei_company_address">Straße & Hausnummer *</label>
                <input type="text" id="mdei_company_address" name="mdei_company_address" value="<?php echo esc_attr($company['address']); ?>" required>
            </div>

            <div class="mdei-field-row">
                <div class="mdei-field-group">
                    <label for="mdei_company_zip">PLZ *</label>
                    <input type="text" id="mdei_company_zip" name="mdei_company_zip" value="<?php echo esc_attr($company['zip']); ?>" required>
                </div>
                <div class="mdei-field-group">
                    <label for="mdei_company_city">Ort *</label>
                    <input type="text" id="mdei_company_city" name="mdei_company_city" value="<?php echo esc_attr($company['city']); ?>" required>
                </div>
            </div>

            <div class="mdei-field-row">
                <div class="mdei-field-group">
                    <label for="mdei_company_country">Land</label>
                    <select id="mdei_company_country" name="mdei_company_country">
                        <option value="DE" <?php selected($company['country'], 'DE'); ?>>Deutschland</option>
                        <option value="AT" <?php selected($company['country'], 'AT'); ?>>Österreich</option>
                        <option value="CH" <?php selected($company['country'], 'CH'); ?>>Schweiz</option>
                    </select>
                </div>
                <div class="mdei-field-group">
                    <label for="mdei_company_email">E-Mail *</label>
                    <input type="email" id="mdei_company_email" name="mdei_company_email" value="<?php echo esc_attr($company['email']); ?>" required>
                </div>
            </div>

            <div class="mdei-field-row">
                <div class="mdei-field-group">
                    <label for="mdei_company_vat_id">USt-IdNr.</label>
                    <input type="text" id="mdei_company_vat_id" name="mdei_company_vat_id" value="<?php echo esc_attr($company['vat_id']); ?>" placeholder="DE123456789">
                </div>
                <div class="mdei-field-group">
                    <label for="mdei_company_tax_number">Steuernummer</label>
                    <input type="text" id="mdei_company_tax_number" name="mdei_company_tax_number" value="<?php echo esc_attr($company['tax_number']); ?>" placeholder="123/456/78901">
                </div>
            </div>

            <div class="mdei-field-row">
                <div class="mdei-field-group">
                    <label for="mdei_company_phone">Telefon</label>
                    <input type="tel" id="mdei_company_phone" name="mdei_company_phone" value="<?php echo esc_attr($company['phone']); ?>">
                </div>
                <div class="mdei-field-group">
                    <label for="mdei_company_bank_name">Bankname</label>
                    <input type="text" id="mdei_company_bank_name" name="mdei_company_bank_name" value="<?php echo esc_attr($company['bank_name']); ?>">
                </div>
            </div>

            <div class="mdei-field-row">
                <div class="mdei-field-group">
                    <label for="mdei_company_iban">IBAN</label>
                    <input type="text" id="mdei_company_iban" name="mdei_company_iban" value="<?php echo esc_attr($company['iban']); ?>" placeholder="DE89 3704 0044 0532 0130 00">
                </div>
                <div class="mdei-field-group">
                    <label for="mdei_company_bic">BIC</label>
                    <input type="text" id="mdei_company_bic" name="mdei_company_bic" value="<?php echo esc_attr($company['bic']); ?>">
                </div>
            </div>

            <div class="mdei-setup-actions">
                <span></span>
                <button type="submit" class="mdei-btn mdei-btn-primary">Weiter &rarr;</button>
            </div>
        </form>
        <?php
    }

    private function render_step_design(): void {
        $number_format = MDEI_Settings::get_number_format();
        $primary_color = MDEI_Settings::get_primary_color();
        $is_klein = MDEI_Settings::is_kleinunternehmer();
        $nonce = wp_create_nonce('mdei_setup_nonce');

        $example_number = $number_format['prefix'] . str_pad('1', $number_format['digits'], '0', STR_PAD_LEFT) . $number_format['suffix'];
        ?>
        <h2>Rechnungsdesign anpassen</h2>
        <p class="description">Lege fest, wie deine Rechnungsnummern aussehen und welche Farbe dein Rechnungsdesign hat.</p>

        <form method="post" action="">
            <input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>">
            <input type="hidden" name="mdei_setup_step" value="2">

            <div class="mdei-field-row-3">
                <div class="mdei-field-group">
                    <label for="mdei_invoice_prefix">Prefix</label>
                    <input type="text" id="mdei_invoice_prefix" name="mdei_invoice_prefix" value="<?php echo esc_attr($number_format['prefix']); ?>" placeholder="RE-">
                </div>
                <div class="mdei-field-group">
                    <label for="mdei_invoice_digits">Ziffern</label>
                    <input type="number" id="mdei_invoice_digits" name="mdei_invoice_digits" value="<?php echo esc_attr($number_format['digits']); ?>" min="2" max="10">
                </div>
                <div class="mdei-field-group">
                    <label for="mdei_invoice_suffix">Suffix</label>
                    <input type="text" id="mdei_invoice_suffix" name="mdei_invoice_suffix" value="<?php echo esc_attr($number_format['suffix']); ?>" placeholder="optional">
                </div>
            </div>

            <div class="mdei-preview-box">
                <div style="font-size:12px;color:#64748b;margin-bottom:4px;">Vorschau Rechnungsnummer</div>
                <div class="mdei-preview-number" id="mdei-preview-number"><?php echo esc_html($example_number); ?></div>
            </div>

            <div class="mdei-field-group">
                <label for="mdei_primary_color">
                    Primärfarbe
                    <span class="mdei-color-preview" id="mdei-color-preview" style="background:<?php echo esc_attr($primary_color); ?>"></span>
                </label>
                <input type="color" id="mdei_primary_color" name="mdei_primary_color" value="<?php echo esc_attr($primary_color); ?>">
            </div>

            <div class="mdei-toggle-row">
                <div>
                    <label>Jährlicher Nummernkreis-Reset</label>
                    <div class="mdei-toggle-desc">Rechnungsnummern starten jedes Jahr bei 1</div>
                </div>
                <label class="mdei-toggle-switch">
                    <input type="checkbox" name="mdei_invoice_yearly_reset" value="yes" <?php checked($number_format['yearly_reset']); ?>>
                    <span class="mdei-toggle-slider"></span>
                </label>
            </div>

            <div class="mdei-toggle-row">
                <div>
                    <label>Kleinunternehmerregelung (§19 UStG)</label>
                    <div class="mdei-toggle-desc">Keine MwSt auf Rechnungen ausweisen</div>
                </div>
                <label class="mdei-toggle-switch">
                    <input type="checkbox" name="mdei_kleinunternehmer" value="yes" <?php checked($is_klein); ?>>
                    <span class="mdei-toggle-slider"></span>
                </label>
            </div>

            <div class="mdei-setup-actions">
                <a href="<?php echo esc_url(admin_url('admin.php?page=mdei-setup&step=1')); ?>" class="mdei-btn mdei-btn-secondary">&larr; Zurück</a>
                <button type="submit" class="mdei-btn mdei-btn-primary">Weiter &rarr;</button>
            </div>
        </form>
        <?php
    }

    private function render_step_einvoice(): void {
        $zugferd = MDEI_Settings::is_zugferd_enabled();
        $xrechnung = MDEI_Settings::is_xrechnung_enabled();
        $gobd = MDEI_Settings::is_gobd_hash_enabled();
        $email_pdf = MDEI_Settings::is_email_attach_enabled();
        $auto = MDEI_Settings::is_auto_generate();
        $nonce = wp_create_nonce('mdei_setup_nonce');
        ?>
        <h2>E-Rechnung aktivieren</h2>
        <p class="description">Ab 2025 sind E-Rechnungen in Deutschland Pflicht. Aktiviere ZUGFeRD und XRechnung mit einem Klick.</p>

        <form method="post" action="">
            <input type="hidden" name="_wpnonce" value="<?php echo esc_attr($nonce); ?>">
            <input type="hidden" name="mdei_setup_step" value="3">

            <div class="mdei-toggle-row">
                <div>
                    <label>ZUGFeRD 2.0 (EN 16931)</label>
                    <div class="mdei-toggle-desc">Hybrid-Rechnung: PDF mit eingebettetem XML – Standard für B2B in DACH</div>
                </div>
                <label class="mdei-toggle-switch">
                    <input type="checkbox" name="mdei_zugferd_enabled" value="yes" <?php checked($zugferd); ?>>
                    <span class="mdei-toggle-slider"></span>
                </label>
            </div>

            <div class="mdei-toggle-row">
                <div>
                    <label>XRechnung 3.0</label>
                    <div class="mdei-toggle-desc">Reine XML-Rechnung – Pflicht für öffentliche Auftraggeber</div>
                </div>
                <label class="mdei-toggle-switch">
                    <input type="checkbox" name="mdei_xrechnung_enabled" value="yes" <?php checked($xrechnung); ?>>
                    <span class="mdei-toggle-slider"></span>
                </label>
            </div>

            <div class="mdei-toggle-row">
                <div>
                    <label>GoBD-Hashwert (SHA-256)</label>
                    <div class="mdei-toggle-desc">Dokumenten-Integrität nachweisen – Pflicht für Betriebsprüfung</div>
                </div>
                <label class="mdei-toggle-switch">
                    <input type="checkbox" name="mdei_gobd_hash_enabled" value="yes" <?php checked($gobd); ?>>
                    <span class="mdei-toggle-slider"></span>
                </label>
            </div>

            <div class="mdei-toggle-row">
                <div>
                    <label>PDF automatisch an E-Mail anhängen</label>
                    <div class="mdei-toggle-desc">Kunden erhalten ihre Rechnung direkt mit der Bestellbestätigung</div>
                </div>
                <label class="mdei-toggle-switch">
                    <input type="checkbox" name="mdei_email_attach_pdf" value="yes" <?php checked($email_pdf); ?>>
                    <span class="mdei-toggle-slider"></span>
                </label>
            </div>

            <div class="mdei-toggle-row">
                <div>
                    <label>Automatische Rechnungserstellung</label>
                    <div class="mdei-toggle-desc">Rechnung wird bei Bestellstatus-Wechsel automatisch erzeugt</div>
                </div>
                <label class="mdei-toggle-switch">
                    <input type="checkbox" name="mdei_auto_generate" value="yes" <?php checked($auto); ?>>
                    <span class="mdei-toggle-slider"></span>
                </label>
            </div>

            <div class="mdei-setup-actions">
                <a href="<?php echo esc_url(admin_url('admin.php?page=mdei-setup&step=2')); ?>" class="mdei-btn mdei-btn-secondary">&larr; Zurück</a>
                <button type="submit" class="mdei-btn mdei-btn-success">Setup abschließen &#10003;</button>
            </div>
        </form>
        <?php
    }

    public function save_step(): void {
        $nonce_value = isset($_POST['_wpnonce']) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
        if (!isset($_POST['mdei_setup_step']) || !wp_verify_nonce($nonce_value, 'mdei_setup_nonce')) {
            return;
        }

        if (!current_user_can('manage_woocommerce')) {
            return;
        }

        $step = (int) $_POST['mdei_setup_step'];

        if ($step === 1) {
            // Serverseitige Pflichtfeld-Validierung (§14 Abs. 4 UStG)
            $required = ['mdei_company_name', 'mdei_company_address', 'mdei_company_zip', 'mdei_company_city', 'mdei_company_email'];
            foreach ($required as $req) {
                if (empty(trim($_POST[$req] ?? ''))) {
                    add_action('admin_notices', function () {
                        echo '<div class="notice notice-error is-dismissible"><p>Bitte alle Pflichtfelder ausfüllen (Firmenname, Adresse, PLZ, Ort, E-Mail).</p></div>';
                    });
                    return;
                }
            }

            $fields = [
                'mdei_company_name', 'mdei_company_address', 'mdei_company_zip', 'mdei_company_city',
                'mdei_company_country', 'mdei_company_email', 'mdei_company_vat_id', 'mdei_company_tax_number',
                'mdei_company_phone', 'mdei_company_bank_name', 'mdei_company_iban', 'mdei_company_bic',
            ];
            foreach ($fields as $field) {
                if (isset($_POST[$field])) {
                    update_option($field, sanitize_text_field($_POST[$field]));
                }
            }
            wp_safe_redirect(admin_url('admin.php?page=mdei-setup&step=2'));
            exit;
        }

        if ($step === 2) {
            $text_fields = ['mdei_invoice_prefix', 'mdei_invoice_suffix'];
            foreach ($text_fields as $field) {
                if (isset($_POST[$field])) {
                    update_option($field, sanitize_text_field($_POST[$field]));
                }
            }
            if (isset($_POST['mdei_primary_color'])) {
                $color = sanitize_hex_color($_POST['mdei_primary_color']) ?: '#2563eb';
                update_option('mdei_primary_color', $color);
            }
            if (isset($_POST['mdei_invoice_digits'])) {
                update_option('mdei_invoice_digits', max(2, min(10, (int) $_POST['mdei_invoice_digits'])));
            }
            update_option('mdei_invoice_yearly_reset', isset($_POST['mdei_invoice_yearly_reset']) ? 'yes' : 'no');
            update_option('mdei_kleinunternehmer', isset($_POST['mdei_kleinunternehmer']) ? 'yes' : 'no');

            wp_safe_redirect(admin_url('admin.php?page=mdei-setup&step=3'));
            exit;
        }

        if ($step === 3) {
            $toggles = ['mdei_zugferd_enabled', 'mdei_xrechnung_enabled', 'mdei_gobd_hash_enabled', 'mdei_email_attach_pdf', 'mdei_auto_generate'];
            foreach ($toggles as $field) {
                update_option($field, isset($_POST[$field]) ? 'yes' : 'no');
            }

            update_option('mdei_setup_complete', 'yes');
            wp_safe_redirect(admin_url('admin.php?page=mdei&setup=complete'));
            exit;
        }
    }
}

new MDEI_Setup_Wizard();
