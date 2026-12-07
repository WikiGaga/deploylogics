$(function () {
    var rows = window.recipeAddonInitial || [], choices = window.recipeAddonChoices || [];
    var selectedFood = String($('#food_id').val() || ''), requestNumber = 0;
    function render() {
        var selectedAddon = $('#recipe-addon-choice').val();
        var select = $('#recipe-addon-choice').empty().append($('<option>').val('').text('Select add-on'));
        choices.forEach(function (a) { select.append($('<option>').val(a.id).text(a.name)); });
        if (selectedAddon) select.val(selectedAddon);
        $('#recipe-addon-message').text(choices.length ? '' : 'No linked add-ons for this food option.');
        var body = $('#recipe-addon-rows').empty();
        rows.forEach(function (row, index) {
            var addon = choices.find(function (a) { return String(a.id) === String(row.addon_id); });
            var tr = $('<tr>');
            $('<td>').text(addon ? addon.name : 'Saved add-on #' + row.addon_id).appendTo(tr);
            $('<td>').text(row.product_name || row.product_id).appendTo(tr);
            $('<td>').text(row.uom_id).appendTo(tr);
            $('<td>').text(row.packing_id).appendTo(tr);
            $('<td>').append($('<input>', {type: 'number', step: 'any', required: true, name: 'addon_pd[' + index + '][quantity]'}).val(row.quantity).on('input', function () { row.quantity = this.value; })).appendTo(tr);
            var controls = $('<td>').appendTo(tr);
            ['addon_id', 'product_id', 'uom_id', 'packing_id'].forEach(function (key) {
                controls.append($('<input>', {type: 'hidden', name: 'addon_pd[' + index + '][' + key + ']'}).val(row[key]));
            });
            controls.append($('<button>', {type: 'button', 'class': 'btn btn-sm btn-danger'}).text('Remove').on('click', function () { rows.splice(index, 1); render(); }));
            body.append(tr);
        });
    }
    if (window.recipeAddonLegacy) {
        $('#recipe-addon-editor').hide();
        $('#food-recipe_form :submit').prop('disabled', true);
        return;
    }
    render();
    // Inline help assigns food_id programmatically without always firing change.
    setInterval(function () {
        var food = String($('#food_id').val() || '').trim();
        if (food === selectedFood) return;
        selectedFood = food;
        rows = []; choices = []; render();
        var serial = ++requestNumber;
        if (!food) return;
        $.ajax({url: '/food-recipes/get-food-detail', type: 'POST', data: {food_id: food, _token: $('input[name="_token"]').val()}})
            .done(function (response) { if (serial !== requestNumber || String($('#food_id').val() || '').trim() !== food) return; choices = response.data.addons || []; $('#food_name').val(response.data.option.name || ''); render(); })
            .fail(function () { if (serial === requestNumber) $('#recipe-addon-message').text('Could not load linked add-ons. Reselect the food to retry.'); });
    }, 400);
    $('#recipe-addon-add').on('click', function () {
        if (String($('#food_id').val() || '').trim() !== selectedFood) { toastr.error('Wait for the selected food add-ons to load.'); return; }
        var addon = $('#recipe-addon-choice').val(), qty = Number($('#recipe-addon-quantity').val());
        var product = $('#product_id').val(), uom = $('#pd_uom').val(), packing = $('#pd_packing').val();
        if (!addon) { toastr.error('Select an add-on first.'); return; }
        if (!product) { toastr.error('Select an inventory ingredient using the Barcode field above. The add-on itself is not an inventory product.'); return; }
        if (!uom || !Number.isFinite(Number(uom)) || Number(uom) <= 0) { toastr.error('Select a valid UOM for the ingredient above.'); return; }
        if (!(Number(packing) > 0)) { toastr.error('The selected ingredient needs a valid packing value above.'); return; }
        if (!Number.isFinite(qty) || qty === 0) { toastr.error('Enter a non-zero adjustment quantity. Negative quantities are allowed.'); return; }
        rows.push({addon_id: addon, product_id: product, product_name: $('#product_name').val(), uom_id: uom, packing_id: packing, quantity: qty});
        render(); $('#recipe-addon-quantity').val('');
    });
});
