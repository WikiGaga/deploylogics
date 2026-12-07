<div class="form-group-block" id="recipe-addon-editor">
    <h5>Optional Add-on Ingredients</h5>
    <p>Select an ingredient in the product entry fields above, then select its add-on and enter the adjustment per add-on unit. Negative quantities reduce usage.</p>
    <div class="row">
        <div class="col-lg-4"><select id="recipe-addon-choice" class="form-control"><option value="">Select add-on</option></select></div>
        <div class="col-lg-3"><input id="recipe-addon-quantity" type="number" step="any" class="form-control" placeholder="Adjustment quantity (+ / -)"></div>
        <div class="col-lg-4"><button type="button" id="recipe-addon-add" class="btn btn-primary">Add selected ingredient to add-on</button></div>
    </div>
    <p id="recipe-addon-message" role="status"></p>
    <table class="table"><thead><tr><th>Add-on</th><th>Ingredient</th><th>UOM</th><th>Packing</th><th>Adjustment</th><th></th></tr></thead><tbody id="recipe-addon-rows"></tbody></table>
</div>
<script>
window.recipeAddonInitial = @json(isset($data['current']) ? $data['current']->addonDtls : []);
window.recipeAddonChoices = @json($data['linked_addons']);
window.recipeAddonLegacy = @json(($recipe_type ?? 'option') === 'addon');
</script>
