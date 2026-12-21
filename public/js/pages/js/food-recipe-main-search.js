$(function () {
    var input = $('#pd_barcode');
    if (!input.length || !$.ui || !$.ui.autocomplete) return;

    var pending = null;
    function clearSelection() {
        $('#product_id, #uom_id, #packing_id').val('');
        $('#product_name').val('');
        $('#pd_uom').html('<option value="">Select</option>').val('');
        $('#pd_packing').val('');
    }

    input.on('input', clearSelection).autocomplete({
        minLength: 0,
        delay: 250,
        appendTo: 'body',
        source: function (request, respond) {
            if (pending) pending.abort();
            pending = $.getJSON(window.foodRecipeIngredientSearchUrl, {term: request.term})
                .done(function (items) {
                    respond(items.map(function (item) {
                        return {label: item.barcode + ' - ' + item.product_name, value: item.barcode, ingredient: item};
                    }));
                })
                .fail(function (xhr, status) {
                    respond([]);
                    if (status !== 'abort') toastr.error('Ingredient search failed. Please try again.');
                });
        },
        open: function () {
            $(this).autocomplete('widget').css('width', Math.min(720, window.innerWidth - 32) + 'px')
                .position({my: 'left top', at: 'left bottom', of: this, collision: 'flipfit'});
        },
        focus: function () { return false; },
        select: function (event, ui) {
            var row = ui.item.ingredient;
            input.val(row.barcode);
            $('#product_id').val(row.product_id);
            $('#uom_id').val(row.uom_id);
            $('#packing_id').val(row.packing_id);
            $('#product_name').val(row.product_name);
            $('#pd_uom').html($('<option>').val(row.uom_id).text(row.uom_name)).val(row.uom_id);
            $('#pd_packing').val(row.packing_id);
            return false;
        }
    });

    input.autocomplete('instance')._renderItem = function (ul, item) {
        var row = item.ingredient;
        var line = $('<div>', {class: 'food-recipe-product-result'});
        [row.barcode, row.product_name, row.product_arabic_name || '', row.uom_name, row.packing_id, row.variant || '']
            .forEach(function (value) { $('<span>', {dir: 'auto'}).text(value).appendTo(line); });
        return $('<li>').append(line).appendTo(ul);
    };
    input.autocomplete('instance')._renderMenu = function (ul, items) {
        var header = $('<li>', {class: 'food-recipe-product-header', role: 'presentation'});
        var line = $('<div>', {class: 'food-recipe-product-result'}).appendTo(header);
        ['Barcode', 'Name', 'Arabic Name', 'UOM', 'Packing', 'Variant']
            .forEach(function (label) { $('<span>').text(label).appendTo(line); });
        ul.append(header);
        var instance = this;
        items.forEach(function (item) { instance._renderItemData(ul, item); });
    };
    input.autocomplete('widget').addClass('food-recipe-product-menu')
        .menu('option', 'items', '> li:not(.food-recipe-product-header)');

    // Open the form-local picker on the first click, including an empty search.
    // This mirrors the add-on ingredient picker and does not affect shared barcode helpers.
    input.on('click.foodRecipeMainSearch', function () {
        $('#recipe-addon-sections input.ui-autocomplete-input').each(function () {
            if ($(this).autocomplete('instance')) $(this).autocomplete('close');
        });
        input.autocomplete('search', input.val());
    });

    $('#foodRecipeBarcodeHelp').on('click', function (event) {
        event.preventDefault();
        event.stopImmediatePropagation();
        input.trigger('focus').autocomplete('search', input.val());
    });
});
