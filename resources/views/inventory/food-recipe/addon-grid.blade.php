<div class="form-group-block" id="recipe-addon-editor">
    <h5>Optional Add-on Ingredients</h5>
    <p>Add an optional add-on, then build its recipe using its own barcode search. Quantities are per add-on unit; negative adjustments reduce consumption.</p>
    <div class="row">
        <div class="col-lg-5"><select id="recipe-addon-choice" class="form-control"><option value="">Select add-on</option></select></div>
        <div class="col-lg-4"><button type="button" id="recipe-addon-create" class="btn btn-primary">Add Add-on Recipe</button></div>
    </div>
    <p id="recipe-addon-message" role="status"></p>
    <div id="recipe-addon-sections"></div>
</div>
<script>
window.recipeAddonInitial = @json(isset($data['current']) ? $data['current']->addonDtls : []);
window.recipeAddonChoices = @json($data['linked_addons']);
window.recipeAddonLegacy = @json(($recipe_type ?? 'option') === 'addon');
</script>
