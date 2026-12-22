$(function () {
    var choices = window.recipeAddonChoices || [], groups = new Map(), nextRow = 0;
    var selectedFood = String($('#food_id').val() || '').trim(), requestNumber = 0;
    var host = $('#recipe-addon-sections');
    function refreshChoices() {
        var select = $('#recipe-addon-choice').empty().append($('<option>').val('').text('Select add-on'));
        choices.forEach(function (a) { select.append($('<option>').val(a.id).text(a.name)); });
        $('#recipe-addon-message').text(choices.length ? '' : 'No linked add-ons for this food option.');
    }
    function validateCopiedAddons(loading) {
        if (!window.recipeDuplicating) return;
        var unmatched = false;
        groups.forEach(function (group) {
            var linked = !loading && choices.some(function (choice) { return String(choice.id) === group.id; });
            var message = loading ? 'Wait for linked add-ons to load.' : (linked ? '' : 'This copied add-on is not linked to the selected food. Remove it before saving.');
            group.body.find('input[type="number"]').each(function () {
                this.setCustomValidity(message || (Number(this.value) === 0 ? 'Enter a non-zero quantity.' : ''));
                $(this).off('input.duplicateValidation').on('input.duplicateValidation', function () {
                    this.setCustomValidity(message || (Number(this.value) === 0 ? 'Enter a non-zero quantity.' : ''));
                });
            });
            group.panel.toggleClass('border-danger', !linked);
            group.panel.children('.recipe-copy-warning').remove();
            if (message) $('<p>', {'class': 'recipe-copy-warning text-danger px-2', role: 'status'}).text(message).insertAfter(group.panel.children('summary'));
            if (!linked) { unmatched = true; group.panel.prop('open', true); }
        });
        if (unmatched) $('#recipe-addon-message').text(loading ? 'Checking copied add-ons for the selected food...' : 'Copied add-ons marked in red are not linked to this food. Remove them or select a food that supports them.');
    }
    function addRow(group, row) {
        var prefix = 'addon_pd[' + nextRow++ + ']';
        var tr = $('<tr>');
        $('<td>', {'class': 'addon-row-number'}).text(group.body.children().length + 1).appendTo(tr);
        $('<td>').text(row.barcode || row.product_barcode_barcode || '').appendTo(tr);
        $('<td>').text(row.product_name || row.product_id).appendTo(tr);
        $('<td>').text(row.uom_name || (row.uom && row.uom.uom_name) || row.uom_id).appendTo(tr);
        $('<td>').text(row.packing_id).appendTo(tr);
        var qty = $('<input>', {type: 'number', step: '0.001', required: true, name: prefix + '[quantity]', 'class': 'form-control erp-form-control-sm text-right'}).val(Number(row.quantity).toFixed(3));
        qty.on('input', function () { this.setCustomValidity(Number(this.value) === 0 ? 'Enter a non-zero quantity.' : ''); });
        $('<td>').append(qty).appendTo(tr);
        var actions = $('<td>').appendTo(tr);
        ['product_id', 'uom_id', 'packing_id'].forEach(function (key) {
            actions.append($('<input>', {type: 'hidden', name: prefix + '[' + key + ']'}).val(row[key]));
        });
        actions.append($('<input>', {type: 'hidden', name: prefix + '[addon_id]'}).val(group.id));
        actions.append($('<button>', {type: 'button', 'class': 'btn btn-sm btn-danger'}).attr('title', 'Remove ingredient').html('<i class="la la-trash"></i>').on('click', function () { tr.remove(); group.body.children().each(function (index) { $(this).find('.addon-row-number').text(index + 1); }); }));
        group.body.append(tr);
    }
    function createGroup(id, name) {
        id = String(id);
        if (groups.has(id)) { var existing = groups.get(id); existing.panel.prop('open', true).prependTo(host); return existing; }
        var panel = $('<details>', {open: true, 'class': 'recipe-addon-panel mb-3'}).prependTo(host);
        $('<summary>').text(name).appendTo(panel);
        var remove = $('<button>', {type: 'button', 'class': 'btn btn-sm btn-danger my-2'}).text('Remove add-on recipe').appendTo(panel);
        var table = $('<table>', {'class': 'table recipe-addon-grid'}).appendTo(panel);
        $('<colgroup>').append([3, 19, 19, 18, 18, 19, 4].map(function (width) { return $('<col>').css('width', width + '%'); })).appendTo(table);
        var head = $('<thead>').appendTo(table);
        $('<tr>').append(['Sr.', 'Barcode', 'Product Name', 'UOM', 'Packing', 'Qty', 'Action'].map(function (label) { return $('<th>').text(label); })).appendTo(head);
        var entry = $('<tr>', {'class': 'recipe-addon-entry'}).appendTo(head);
        $('<td>').appendTo(entry);
        var searchCell = $('<td>').appendTo(entry), search = $('<input>', {type: 'text', 'class': 'form-control erp-form-control-sm', placeholder: 'Barcode / product / Arabic name', 'aria-label': name + ' ingredient search'}).appendTo(searchCell);
        function displayCell() { return $('<input>', {type: 'text', readonly: true, 'class': 'form-control erp-form-control-sm'}).appendTo($('<td>').appendTo(entry)); }
        var nameCell = displayCell(), uomCell = displayCell(), packingCell = displayCell();
        var quantity = $('<input>', {type: 'number', step: 'any', 'class': 'form-control erp-form-control-sm text-right', 'aria-label': 'Ingredient quantity'}).appendTo($('<td>').appendTo(entry));
        var add = $('<button>', {type: 'button', 'class': 'btn btn-primary btn-sm', title: 'Add ingredient'}).html('<i class="la la-plus"></i>').appendTo($('<td>').appendTo(entry));
        var group = {id: id, panel: panel, body: $('<tbody>').appendTo(table)}, selected = null, pendingSearch = null, disposed = false;
        groups.set(id, group);
        search.on('input', function () { selected = null; nameCell.val(''); uomCell.val(''); packingCell.val(''); });
        search.on('keydown', function (event) { if (event.key === 'Enter') event.preventDefault(); });
        search.autocomplete({minLength: 0, delay: 250, appendTo: 'body',
            open: function () {
                $(this).autocomplete('widget').css('width', Math.min(720, window.innerWidth - 32) + 'px')
                    .position({my: 'left top', at: 'left bottom', of: this, collision: 'flipfit'});
            },
            focus: function () { return false; },
            source: function (request, respond) {
                if (pendingSearch) pendingSearch.abort();
                pendingSearch = $.getJSON('/food-recipes/ingredient-search', {term: request.term})
                    .done(function (items) { if (disposed) return; respond(items.map(function (item) { return {label: item.barcode + ' - ' + item.product_name + ' / ' + item.uom_name + ' / ' + item.packing_id, value: item.barcode, ingredient: item}; })); })
                    .fail(function (xhr, status) { if (disposed) return; respond([]); if (status !== 'abort') toastr.error('Ingredient search failed. Please try again.'); });
            },
            select: function (event, ui) {
                selected = ui.item.ingredient; nameCell.val(selected.product_name); uomCell.val(selected.uom_name); packingCell.val(selected.packing_id);
            }
        });
        search.on('click', function () {
            var mainSearch = $('#pd_barcode');
            if (mainSearch.autocomplete('instance')) mainSearch.autocomplete('close');
            $(this).autocomplete('search', this.value);
        });
        search.autocomplete('widget').addClass('recipe-addon-search-menu');
        search.autocomplete('instance')._renderItem = function (ul, item) {
            var product = item.ingredient;
            var line = $('<div>', {'class': 'recipe-addon-search-result'});
            $('<span>').text(product.barcode).appendTo(line);
            $('<span>').text(product.product_name).appendTo(line);
            $('<span>', {dir: 'auto'}).text(product.product_arabic_name || '').appendTo(line);
            $('<span>').text(product.uom_name).appendTo(line);
            $('<span>').text(product.packing_id).appendTo(line);
            $('<span>', {dir: 'auto'}).text(product.variant || '').appendTo(line);
            return $('<li>').append(line).appendTo(ul);
        };
        search.autocomplete('instance')._renderMenu = function (ul, items) {
            var header = $('<li>', {'class': 'recipe-addon-search-header', role: 'presentation'});
            var line = $('<div>', {'class': 'recipe-addon-search-result'}).appendTo(header);
            ['Barcode', 'Name', 'Arabic Name', 'UOM', 'Packing', 'Variant'].forEach(function (label) {
                $('<span>').text(label).appendTo(line);
            });
            ul.append(header);
            var instance = this;
            items.forEach(function (item) { instance._renderItemData(ul, item); });
        };
        search.autocomplete('widget').menu('option', 'items', '> li:not(.recipe-addon-search-header)');
        add.on('click', function () {
            if (!selected) { toastr.error('Select an ingredient from this add-on barcode search.'); search.focus(); return; }
            var qty = Number(quantity.val());
            if (!Number.isFinite(qty) || qty === 0 || !(Number(selected.packing_id) > 0)) { toastr.error('Enter a non-zero quantity and select an ingredient with valid packing.'); return; }
            addRow(group, $.extend({}, selected, {barcode: selected.barcode, quantity: qty}));
            selected = null; search.val(''); nameCell.val(''); uomCell.val(''); packingCell.val(''); quantity.val(''); search.focus();
        });
        group.dispose = function () {
            disposed = true;
            if (pendingSearch) pendingSearch.abort();
            search.autocomplete('destroy');
        };
        panel.on('toggle', function () { if (!this.open) search.autocomplete('close'); });
        remove.on('click', function () {
            if (!window.confirm('Remove this add-on recipe and all its ingredients?')) return;
            group.dispose(); panel.remove(); groups.delete(id);
        });
        return group;
    }
    if (window.recipeAddonLegacy) { $('#recipe-addon-editor').hide(); $('#food-recipe_form :submit').prop('disabled', true); return; }
    refreshChoices();
    (window.recipeAddonInitial || []).forEach(function (row) {
        var choice = choices.find(function (a) { return String(a.id) === String(row.addon_id); });
        addRow(createGroup(row.addon_id, choice ? choice.name : 'Saved add-on #' + row.addon_id), row);
    });
    validateCopiedAddons(false);
    $('#recipe-addon-choice').on('change', function () {
        var group = groups.get(String($(this).val()));
        if (group) group.panel.prop('open', true).prependTo(host);
    });
    $('#recipe-addon-create').on('click', function () {
        if (String($('#food_id').val() || '').trim() !== selectedFood) return;
        var id = $('#recipe-addon-choice').val(), choice = choices.find(function (a) { return String(a.id) === id; });
        if (!choice) { toastr.error('Select an add-on first.'); return; }
        createGroup(choice.id, choice.name);
    });
    // Food inline help assigns values programmatically; retain compatibility with that picker.
    setInterval(function () {
        var food = String($('#food_id').val() || '').trim();
        if (food === selectedFood) return;
        selectedFood = food;
        if (!window.recipeDuplicating) {
            groups.forEach(function (group) { group.dispose(); }); groups.clear(); host.empty();
        }
        choices = []; refreshChoices();
        validateCopiedAddons(!!food);
        var serial = ++requestNumber;
        if (!food) return;
        $.ajax({url: '/food-recipes/get-food-detail', type: 'POST', data: {food_id: food, _token: $('input[name="_token"]').val()}})
            .done(function (response) {
                if (serial !== requestNumber || String($('#food_id').val() || '').trim() !== food) return;
                choices = response.data.addons || []; $('#food_name').val(response.data.option.name || ''); refreshChoices();
                validateCopiedAddons(false);
            }).fail(function () { if (serial === requestNumber) $('#recipe-addon-message').text('Could not load linked add-ons. Reselect the food to retry.'); });
    }, 400);
});
