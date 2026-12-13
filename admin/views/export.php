<?php
defined('ABSPATH') || exit;
/**
 * @var string $nonce Admin-Nonce
 */
$current_year = (int) gmdate('Y');
$from_default = gmdate('Y-01-01');
$to_default = gmdate('Y-12-31');
?>
<div class="wrap mdei-export">
    <h1>Rechnungs-Export</h1>
    <p class="mdei-page-desc">Exportiere deine Rechnungen als ZIP-Archiv oder erstelle ein GoBD-Prüfprotokoll für deinen Steuerberater.</p>

    <div class="mdei-export-grid">

        <!-- ZIP-Export -->
        <div class="mdei-card mdei-export-card">
            <div class="mdei-card-icon">
                <span class="dashicons dashicons-download" style="font-size:32px;width:32px;height:32px;color:#2563eb;"></span>
            </div>
            <h2>ZIP-Export</h2>
            <p>Alle Rechnungen (PDF + XML) eines Zeitraums als ZIP-Datei herunterladen. Enthält automatisch das GoBD-Prüfprotokoll.</p>

            <div class="mdei-export-form">
                <div class="mdei-field-row">
                    <div class="mdei-field-group">
                        <label for="mdei-zip-from">Von</label>
                        <input type="date" id="mdei-zip-from" value="<?php echo esc_attr($from_default); ?>">
                    </div>
                    <div class="mdei-field-group">
                        <label for="mdei-zip-to">Bis</label>
                        <input type="date" id="mdei-zip-to" value="<?php echo esc_attr($to_default); ?>">
                    </div>
                </div>
                <button type="button" class="button button-primary mdei-export-zip" data-nonce="<?php echo esc_attr($nonce); ?>">
                    <span class="dashicons dashicons-download" style="font-size:16px;width:16px;height:16px;vertical-align:text-bottom;margin-right:4px;"></span>
                    ZIP herunterladen
                </button>
            </div>

            <div class="mdei-export-details">
                <strong>Enthaltene Dateien:</strong>
                <ul>
                    <li><code>PDF/</code> – Alle Rechnungs-PDFs</li>
                    <li><code>XML/</code> – ZUGFeRD/XRechnung XML-Dateien</li>
                    <li><code>Pruefprotokoll_*.txt</code> – GoBD-Prüfprotokoll</li>
                </ul>
            </div>
        </div>

        <!-- Prüfprotokoll -->
        <div class="mdei-card mdei-export-card">
            <div class="mdei-card-icon">
                <span class="dashicons dashicons-shield" style="font-size:32px;width:32px;height:32px;color:#16a34a;"></span>
            </div>
            <h2>GoBD-Prüfprotokoll</h2>
            <p>Exportiert ein Textprotokoll mit SHA-256-Hashwerten aller Rechnungen. Ideal für Steuerberater und Betriebsprüfer.</p>

            <div class="mdei-export-form">
                <div class="mdei-field-row">
                    <div class="mdei-field-group">
                        <label for="mdei-audit-from">Von</label>
                        <input type="date" id="mdei-audit-from" value="<?php echo esc_attr($from_default); ?>">
                    </div>
                    <div class="mdei-field-group">
                        <label for="mdei-audit-to">Bis</label>
                        <input type="date" id="mdei-audit-to" value="<?php echo esc_attr($to_default); ?>">
                    </div>
                </div>
                <button type="button" class="button mdei-export-audit" data-nonce="<?php echo esc_attr($nonce); ?>">
                    <span class="dashicons dashicons-shield" style="font-size:16px;width:16px;height:16px;vertical-align:text-bottom;margin-right:4px;"></span>
                    Prüfprotokoll herunterladen
                </button>
            </div>

            <div class="mdei-export-details">
                <strong>Enthaltene Daten:</strong>
                <ul>
                    <li>Rechnungsnummer, Datum, Beträge</li>
                    <li>SHA-256-Hashwerte pro Dokument</li>
                    <li>Integritäts-Status (OK / WARNUNG)</li>
                    <li>Gesamtergebnis der Prüfung</li>
                </ul>
            </div>
        </div>

    </div>

    <!-- Schnell-Export -->
    <div class="mdei-card" style="margin-top:24px;">
        <h2>Schnell-Export nach Jahr</h2>
        <p>Komplettes Steuerjahr exportieren:</p>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <?php for ($y = $current_year; $y >= $current_year - 4; $y--): ?>
                <a href="<?php echo esc_url(wp_nonce_url(
                    admin_url('admin-ajax.php?action=mdei_export_zip&from=' . $y . '-01-01&to=' . $y . '-12-31'),
                    'mdei_admin_nonce',
                    'nonce'
                )); ?>" class="button">
                    <?php echo esc_html($y); ?>
                </a>
            <?php endfor; ?>
        </div>
    </div>
</div>
