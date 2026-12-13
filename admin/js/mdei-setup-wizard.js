/* ModulDeck E-Invoice – Setup Wizard live preview */
(function(){
    var prefix = document.getElementById('mdei_invoice_prefix');
    var digits = document.getElementById('mdei_invoice_digits');
    var suffix = document.getElementById('mdei_invoice_suffix');
    var preview = document.getElementById('mdei-preview-number');
    var color = document.getElementById('mdei_primary_color');
    var colorBox = document.getElementById('mdei-color-preview');

    if (!prefix || !digits || !suffix || !preview) return;

    function update() {
        var p = prefix.value || '';
        var d = parseInt(digits.value) || 4;
        var s = suffix.value || '';
        var num = '1'.padStart(d, '0');
        preview.textContent = p + num + s;
    }

    prefix.addEventListener('input', update);
    digits.addEventListener('input', update);
    suffix.addEventListener('input', update);

    if (color && colorBox) {
        color.addEventListener('input', function(){ colorBox.style.background = color.value; });
    }
})();
