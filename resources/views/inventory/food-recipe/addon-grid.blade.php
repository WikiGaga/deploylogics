<style>
    .recipe-addon-panel { border: 1px solid #ddd; background: #fff; }
    .recipe-addon-panel summary { padding: 7px 10px; background: #f7f8fa; cursor: pointer; font-weight: 600; }
    .recipe-addon-panel > button { margin-left: 8px; }
    #recipe-addon-editor .recipe-addon-grid { width: 100%; table-layout: fixed; border-collapse: collapse; margin: 0; font-size: 11px; }
    #recipe-addon-editor .recipe-addon-grid th, #recipe-addon-editor .recipe-addon-grid td { border: 1px solid #d5d5d5; padding: 2px 4px; vertical-align: middle; overflow-wrap: anywhere; }
    #recipe-addon-editor .recipe-addon-grid th { background: #f7f8fa; text-align: center; font-weight: 500; }
    #recipe-addon-editor .recipe-addon-grid tbody tr:nth-child(odd) { background: #efefef; }
    #recipe-addon-editor .recipe-addon-grid .form-control { width: 100%; min-width: 0; height: 23px; min-height: 23px; padding: 1px 3px; border: 0; border-radius: 0; font-size: 11px; background: transparent; }
    #recipe-addon-editor .recipe-addon-grid .form-control:focus { outline: 1px solid #5867dd; background: #fff; }
    #recipe-addon-editor .recipe-addon-grid .btn { padding: 2px 5px; border-radius: 0; }
    .recipe-addon-search-menu { position: absolute; z-index: 10050; list-style: none; padding: 0; margin: 0; max-height: 260px; overflow-y: auto; overflow-x: hidden; background: white; border: 1px solid #b9becb; box-shadow: 0 4px 12px #0002; font-size: 12px; }
    .recipe-addon-search-menu li { list-style: none; padding: 0; margin: 0; border-bottom: 1px solid #e5e7eb; cursor: pointer; }
    .recipe-addon-search-result { display: grid; grid-template-columns: 22% 24% 20% 8% 8% 18%; padding: 7px 8px; gap: 0; }
    .recipe-addon-search-menu .recipe-addon-search-header { position: sticky; top: 0; z-index: 1; background: #5867dd; color: white; font-weight: 600; cursor: default; }
    .recipe-addon-search-menu .recipe-addon-search-header:hover { background: #5867dd; color: white; }
    .recipe-addon-search-result span { padding: 0 5px; overflow-wrap: anywhere; }
    .recipe-addon-search-menu .ui-state-active, .recipe-addon-search-menu li:hover { background: #edf1ff; color: #273c8c; border: 0; }
</style>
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
window.recipeDuplicating = @json(isset($data['duplicate_from']));
</script>
