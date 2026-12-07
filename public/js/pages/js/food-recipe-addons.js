$(function () {
    var rows = window.recipeAddonInitial || [], choices = window.recipeAddonChoices || [];
    var selectedFood = String($('#food_id').val() || ''), requestNumber = 0;
    function render() {
        var select = $('#recipe-addon-choice').empty().append($('<option>').val('').text('Select add-on'));
        choices.forEach(function (a) { select.append($('<option>').val(a.id).text(a.name)); });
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
        var food = String($('#food_id').val() || '');
        if (food === selectedFood) return;
        selectedFood = food;
        rows = []; choices = []; render();
        var serial = ++requestNumber;
        if (!food) return;
        $.ajax({url: '/food-recipes/get-food-detail', type: 'POST', data: {food_id: food, _token: $('input[name="_token"]').val()}})
            .done(function (response) { if (serial !== requestNumber) return; choices = response.data.addons || []; render(); })
            .fail(function () { if (serial === requestNumber) $('#recipe-addon-message').text('Could not load linked add-ons. Reselect the food to retry.'); });
    }, 400);
    $('#recipe-addon-add').on('click', function () {
        var addon = $('#recipe-addon-choice').val(), qty = Number($('#recipe-addon-quantity').val());
        var product = $('#product_id').val(), uom = $('#pd_uom').val(), packing = $('#pd_packing').val();
        if (!addon || !product || !uom || !(Number(packing) > 0) || !Number.isFinite(qty) || qty === 0) {
            toastr.error('Select an add-on, ingredient, UOM/packing and a non-zero adjustment quantity.'); return;
        }
        rows.push({addon_id: addon, product_id: product, product_name: $('#product_name').val(), uom_id: uom, packing_id: packing, quantity: qty});
        render(); $('#recipe-addon-quantity').val('');
    });
});
