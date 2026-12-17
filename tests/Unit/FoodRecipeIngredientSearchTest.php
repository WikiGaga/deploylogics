<?php

namespace Tests\Unit;

use App\Http\Controllers\Inventory\FoodRecipeController;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

class FoodRecipeIngredientSearchTest extends TestCase
{
    private $db;

    protected function setUp(): void
    {
        parent::setUp();
        $app = new Container();
        Container::setInstance($app);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($app);
        $this->db = new Capsule($app);
        $this->db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->db->setAsGlobal();
        $app->instance('db', $this->db->getDatabaseManager());
        $app->instance(\Illuminate\Contracts\Auth\Factory::class, new class {
            public function user() { return (object) ['business_id' => 1]; }
        });
        $response = \Mockery::mock(\Illuminate\Contracts\Routing\ResponseFactory::class);
        $response->shouldReceive('json')->andReturnUsing(function ($data) { return new JsonResponse($data); });
        $app->instance(\Illuminate\Contracts\Routing\ResponseFactory::class, $response);
        $this->db->schema()->create('tbl_purc_product', function (Blueprint $table) {
            $table->integer('product_id'); $table->string('product_name'); $table->string('product_arabic_name');
        });
        $this->db->schema()->create('tbl_defi_uom', function (Blueprint $table) {
            $table->integer('uom_id'); $table->string('uom_name');
        });
        $this->db->schema()->create('tbl_purc_product_barcode', function (Blueprint $table) {
            $table->integer('product_barcode_id'); $table->integer('product_id'); $table->integer('business_id');
            $table->string('product_barcode_barcode'); $table->decimal('product_barcode_packing', 10, 3);
            $table->integer('uom_id'); $table->string('product_barcode_variant')->nullable();
        });
        $this->db->table('tbl_defi_uom')->insert(['uom_id' => 1, 'uom_name' => 'PCS']);
    }

    protected function tearDown(): void
    {
        $this->db->getDatabaseManager()->disconnect();
        Facade::clearResolvedInstances(); Facade::setFacadeApplication(null); Container::setInstance(null);
        \Mockery::close();
        parent::tearDown();
    }

    public function test_all_products_return_one_preferred_packing_and_search_filters_them()
    {
        for ($id = 1; $id <= 35; $id++) {
            $this->db->table('tbl_purc_product')->insert(['product_id' => $id, 'product_name' => 'Product '.$id, 'product_arabic_name' => $id === 1 ? 'بصل' : 'منتج']);
            foreach (($id === 1 ? [0.425, 1, 1] : ($id === 2 ? [0.5, 2] : [1])) as $index => $packing) {
                $this->db->table('tbl_purc_product_barcode')->insert([
                    'product_barcode_id' => $id * 10 + $index, 'product_id' => $id, 'business_id' => 1,
                    'product_barcode_barcode' => 'B'.$id.'-'.$index, 'product_barcode_packing' => $packing, 'uom_id' => 1,
                ]);
            }
        }
        $controller = (new \ReflectionClass(FoodRecipeController::class))->newInstanceWithoutConstructor();
        $all = collect($controller->ingredientSearch(Request::create('/', 'GET'))->getData(true))->keyBy('product_id');
        $this->assertCount(35, $all);
        $this->assertEquals(1, $all[1]['packing_id']);
        $this->assertSame('B1-1', $all[1]['barcode']);
        $this->assertEquals(0.5, $all[2]['packing_id']);
        foreach (['بصل', 'Product 1', 'B1-0'] as $term) {
            $results = collect($controller->ingredientSearch(Request::create('/', 'GET', ['term' => $term]))->getData(true));
            $this->assertTrue($results->contains('barcode', 'B1-1'));
        }
    }
}
