<?php
namespace App\Models;

class FoodRecipeAddonDtl extends FoodRecipeDtl
{
    protected $table = 'food_recipe_addon_dtls';
    protected $casts = ['quantity' => 'decimal:6'];
    protected $fillable = ['food_recipe_id', 'addon_id', 'product_id', 'product_name', 'quantity', 'uom_id', 'packing_id'];
}
