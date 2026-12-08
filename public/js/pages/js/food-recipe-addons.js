$(function () {
    var choices = window.recipeAddonChoices || [], groups = new Map(), nextRow = 0;
    var selectedFood = String($('#food_id').val() || '').trim(), requestNumber = 0;
    var host = $('#recipe-addon-sections');
    function refreshChoices() {
        var select = $('#recipe-addon-choice').empty().append($('<option>').val('').text('Select add-on'));
        choices.forEach(function (a) { select.append($('<option>').val(a.id).text(a.name)); });
        $('#recipe-addon-message').text(choices.length ? '' : 'No linked add-ons for this food option.');
    }
    function addRow(group, row) {
        var prefix = 'addon_pd[' + nextRow++ + ']';
        var tr = $('<tr>');
        $('<td>').text(row.barcode || 'Saved ingredient').appendTo(tr);
        $('<td>').text(row.product_name || row.product_id).appendTo(tr);
        $('<td>').text(row.uom_name || (row.uom && row.uom.uom_name) || row.uom_id).appendTo(tr);
        $('<td>').text(row.packing_id).appendTo(tr);
        var qty = $('<input>', {type: 'number', step: 'any', required: true, name: prefix + '[quantity]', 'class': 'form-control'}).val(row.quantity);
        qty.on('input', function () { this.setCustomValidity(Number(this.value) === 0 ? 'Enter a non-zero quantity.' : ''); });
        $('<td>').append(qty).appendTo(tr);
        var actions = $('<td>').appendTo(tr);
        ['product_id', 'uom_id', 'packing_id'].forEach(function (key) {
            actions.append($('<input>', {type: 'hidden', name: prefix + '[' + key + ']'}).val(row[key]));
        });
        actions.append($('<input>', {type: 'hidden', name: prefix + '[addon_id]'}).val(group.id));
        actions.append($('<button>', {type: 'button', 'class': 'btn btn-sm btn-danger'}).text('Remove').on('click', function () { tr.remove(); }));
        group.body.append(tr);
    }
    function createGroup(id, name) {
        id = String(id);
        if (groups.has(id)) { groups.get(id).panel.prop('open', true); return groups.get(id); }
        var panel = $('<details>', {open: true, 'class': 'border rounded p-3 mb-3'}).appendTo(host);
        $('<summary>').text(name).appendTo(panel);
        var remove = $('<button>', {type: 'button', 'class': 'btn btn-sm btn-danger my-2'}).text('Remove add-on recipe').appendTo(panel);
        var table = $('<table>', {'class': 'table'}).appendTo($('<div>', {'class': 'table-responsive'}).appendTo(panel));
        var head = $('<thead>').appendTo(table);
        $('<tr>').append(['Barcode / product search', 'Ingredient', 'UOM', 'Packing', 'Quantity (+ / -)', 'Action'].map(function (label) { return $('<th>').text(label); })).appendTo(head);
        var entry = $('<tr>').appendTo(head);
        var searchCell = $('<td>').appendTo(entry), search = $('<input>', {type: 'text', 'class': 'form-control', placeholder: 'Search barcode or product'}).appendTo(searchCell);
        var nameCell = $('<td>').appendTo(entry), uomCell = $('<td>').appendTo(entry), packingCell = $('<td>').appendTo(entry);
        var quantity = $('<input>', {type: 'number', step: 'any', 'class': 'form-control'}).appendTo($('<td>').appendTo(entry));
        var add = $('<button>', {type: 'button', 'class': 'btn btn-primary', title: 'Add ingredient'}).text('+').appendTo($('<td>').appendTo(entry));
        var group = {id: id, panel: panel, body: $('<tbody>').appendTo(table)}, selected = null;
        groups.set(id, group);
        search.on('input', function () { selected = null; nameCell.empty(); uomCell.empty(); packingCell.empty(); });
        search.on('keydown', function (event) { if (event.key === 'Enter') event.preventDefault(); });
        search.autocomplete({minLength: 1, delay: 250, appendTo: searchCell,
            source: function (request, respond) {
                $.getJSON('/food-recipes/ingredient-search', {term: request.term})
                    .done(function (items) { respond(items.map(function (item) { return {label: item.barcode + ' ? ' + item.product_name + ' / ' + item.uom_name + ' / ' + item.packing_id, value: item.barcode, ingredient: item}; })); })
                    .fail(function () { respond([]); toastr.error('Ingredient search failed. Please try again.'); });
            },
            select: function (event, ui) {
                selected = ui.item.ingredient; nameCell.text(selected.product_name); uomCell.text(selected.uom_name); packingCell.text(selected.packing_id);
            }
        });
        add.on('click', function () {
            if (!selected) { toastr.error('Select an ingredient from this add-on barcode search.'); search.focus(); return; }
            var qty = Number(quantity.val());
            if (!Number.isFinite(qty) || qty === 0 || !(Number(selected.packing_id) > 0)) { toastr.error('Enter a non-zero quantity and select an ingredient with valid packing.'); return; }
            addRow(group, $.extend({}, selected, {quantity: qty}));
            selected = null; search.val(''); nameCell.empty(); uomCell.empty(); packingCell.empty(); quantity.val(''); search.focus();
        });
        remove.on('click', function () {
            if (!window.confirm('Remove this add-on recipe and all its ingredients?')) return;
            search.autocomplete('destroy'); panel.remove(); groups.delete(id);
        });
        return group;
    }
    if (window.recipeAddonLegacy) { $('#recipe-addon-editor').hide(); $('#food-recipe_form :submit').prop('disabled', true); return; }
    refreshChoices();
    (window.recipeAddonInitial || []).forEach(function (row) {
        var choice = choices.find(function (a) { return String(a.id) === String(row.addon_id); });
        addRow(createGroup(row.addon_id, choice ? choice.name : 'Saved add-on #' + row.addon_id), row);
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
        selectedFood = food; groups.clear(); host.empty(); choices = []; refreshChoices();
        var serial = ++requestNumber;
        if (!food) return;
        $.ajax({url: '/food-recipes/get-food-detail', type: 'POST', data: {food_id: food, _token: $('input[name="_token"]').val()}})
            .done(function (response) {
                if (serial !== requestNumber || String($('#food_id').val() || '').trim() !== food) return;
                choices = response.data.addons || []; $('#food_name').val(response.data.option.name || ''); refreshChoices();
            }).fail(function () { if (serial === requestNumber) $('#recipe-addon-message').text('Could not load linked add-ons. Reselect the food to retry.'); });
    }, 400);
});
