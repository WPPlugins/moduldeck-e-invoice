/**
 * ModulDeck E-Invoice – Admin JavaScript
 */
(function ($) {
    'use strict';

    /* ==========================================
       Tabs (Settings-Seite)
       ========================================== */
    $(document).on('click', '.mdei-tab', function (e) {
        e.preventDefault();
        var target = $(this).data('tab');

        $('.mdei-tab').removeClass('active');
        $(this).addClass('active');

        $('.mdei-tab-content').removeClass('active');
        $('#' + target).addClass('active');

        // URL-Hash aktualisieren
        if (history.replaceState) {
            history.replaceState(null, null, '#' + target);
        }
    });

    // Tab aus URL-Hash wiederherstellen
    $(function () {
        var hash = window.location.hash.replace('#', '');
        if (hash && $('#' + hash).length) {
            $('.mdei-tab[data-tab="' + hash + '"]').trigger('click');
        }
    });

    /* ==========================================
       Manuelle Rechnungserstellung (Metabox)
       ========================================== */
    $(document).on('click', '.mdei-generate-invoice', function () {
        var $btn = $(this);
        var orderId = $btn.data('order-id');

        if (!orderId) return;

        $btn.prop('disabled', true).text('Wird erstellt...');

        $.ajax({
            url: mdeiAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'mdei_generate_invoice',
                order_id: orderId,
                nonce: mdeiAdmin.nonce
            },
            success: function (response) {
                if (response.success) {
                    $btn.closest('.inside, div').html(
                        '<div style="padding:8px 0">' +
                        '<p style="color:#16a34a;font-weight:600;">' + response.data.message + '</p>' +
                        '<p>Seite wird neu geladen...</p>' +
                        '</div>'
                    );
                    setTimeout(function () {
                        location.reload();
                    }, 1500);
                } else {
                    $btn.prop('disabled', false).text('Rechnung jetzt erstellen');
                    alert('Fehler: ' + (response.data || 'Unbekannter Fehler'));
                }
            },
            error: function () {
                $btn.prop('disabled', false).text('Rechnung jetzt erstellen');
                alert('Verbindungsfehler. Bitte versuche es erneut.');
            }
        });
    });

    /* ==========================================
       ZIP-Export
       ========================================== */
    $(document).on('click', '.mdei-export-zip', function () {
        var from = $('#mdei-zip-from').val();
        var to = $('#mdei-zip-to').val();
        var nonce = $(this).data('nonce');

        if (!from || !to) {
            alert('Bitte wähle einen Zeitraum aus.');
            return;
        }

        var url = mdeiAdmin.ajaxUrl + '?action=mdei_export_zip&from=' + encodeURIComponent(from) +
            '&to=' + encodeURIComponent(to) + '&nonce=' + encodeURIComponent(nonce);

        window.location.href = url;
    });

    /* ==========================================
       Audit-Log Export
       ========================================== */
    $(document).on('click', '.mdei-export-audit', function () {
        var from = $('#mdei-audit-from').val();
        var to = $('#mdei-audit-to').val();
        var nonce = $(this).data('nonce');

        if (!from || !to) {
            alert('Bitte wähle einen Zeitraum aus.');
            return;
        }

        var url = mdeiAdmin.ajaxUrl + '?action=mdei_export_audit_log&from=' + encodeURIComponent(from) +
            '&to=' + encodeURIComponent(to) + '&nonce=' + encodeURIComponent(nonce);

        window.location.href = url;
    });

    /* ==========================================
       Logo-Upload (Media Library)
       ========================================== */
    $(document).on('click', '.mdei-upload-logo', function (e) {
        e.preventDefault();

        var $input = $(this).prev('input');
        var frame = wp.media({
            title: 'Logo auswählen',
            button: { text: 'Logo verwenden' },
            multiple: false,
            library: { type: 'image' }
        });

        frame.on('select', function () {
            var attachment = frame.state().get('selection').first().toJSON();
            $input.val(attachment.url);
            // Vorschau aktualisieren
            var $preview = $input.closest('td').find('img');
            if ($preview.length) {
                $preview.attr('src', attachment.url);
            } else {
                $input.closest('td').append('<div style="margin-top:8px;"><img src="' + attachment.url + '" style="max-height:60px;"></div>');
            }
        });

        frame.open();
    });

})(jQuery);
