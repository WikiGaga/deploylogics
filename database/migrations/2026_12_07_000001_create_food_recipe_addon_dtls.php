<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateFoodRecipeAddonDtls extends Migration
{
    public function up()
    {
        Schema::create('food_recipe_addon_dtls', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('food_recipe_id')->index();
            $table->unsignedBigInteger('addon_id')->index();
            $table->unsignedBigInteger('product_id');
            $table->string('product_name', 255)->nullable();
            $table->unsignedBigInteger('uom_id');
            $table->decimal('packing_id', 18, 6);
            $table->decimal('quantity', 18, 6);
            $table->timestamps();
        });
    }
    public function down()
    {
        Schema::dropIfExists('food_recipe_addon_dtls');
    }
}
