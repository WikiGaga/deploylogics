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

class FoodRecipeDuplicateTest extends TestCase
{
    private $db;
    private $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $app = new Container(); Container::setInstance($app);
        Facade::clearResolvedInstances(); Facade::setFacadeApplication($app);
        $this->db = new Capsule($app);
        $this->db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->db->setAsGlobal(); $this->db->bootEloquent();
        $app->instance('db', $this->db->getDatabaseManager());
        $app->instance(\Illuminate\Contracts\Auth\Factory::class, new class {
            public function user() { return new class {
                public $business_id = 1, $company_id = 1, $branch_id = 2;
                public function isAbleTo($permission) { return $permission === '341-create'; }
            }; }
        });
        $validator = new \Illuminate\Validation\Factory(new \Illuminate\Translation\Translator(new \Illuminate\Translation\ArrayLoader(), 'en'), $app);
        $validator->setPresenceVerifier(new \Illuminate\Validation\DatabasePresenceVerifier($this->db->getDatabaseManager()));
        $app->instance('validator', $validator);
        $response = \Mockery::mock(\Illuminate\Contracts\Routing\ResponseFactory::class);
        $response->shouldReceive('json')->andReturnUsing(function ($data, $status = 200) { return new JsonResponse($data, $status); });
        $app->instance(\Illuminate\Contracts\Routing\ResponseFactory::class, $response);
        $views = \Mockery::mock(\Illuminate\Contracts\View\Factory::class);
        $views->shouldReceive('make')->andReturnUsing(function ($view, $data) { return $data['data']; });
        $app->instance(\Illuminate\Contracts\View\Factory::class, $views);
        $tables = [
            'food_recipes' => ['id','food_id','food_name','recipe_type','recipe_date','notes','business_id','company_id','branch_id'],
            'food_recipes_detail' => ['id','food_recipe_id','product_id','product_name','quantity','uom_id','packing_id'],
            'food_recipe_addon_dtls' => ['id','food_recipe_id','addon_id','product_id','product_name','quantity','uom_id','packing_id'],
            'options_list' => ['id','name'], 'add_ons' => ['id','name'],
            'food_option_addons' => ['id','option_list_id','addon_id'],
            'tbl_purc_product' => ['product_id','product_name'], 'tbl_defi_uom' => ['uom_id','uom_name'],
            'tbl_purc_packing' => ['packing_id'],
            'tbl_purc_product_barcode' => ['product_barcode_id','product_id','product_barcode_barcode','uom_id','product_barcode_packing'],
        ];
        foreach ($tables as $name => $columns) {
            $this->db->schema()->create($name, function (Blueprint $t) use ($columns) {
                foreach ($columns as $column) { if ($column === 'id') $t->increments('id'); else $t->text($column)->nullable(); }
                $t->timestamps();
            });
        }
        $this->db->table('food_recipes')->insert(['id'=>10,'food_id'=>100,'recipe_type'=>'option','business_id'=>1,'company_id'=>1,'branch_id'=>1]);
        $this->db->table('food_recipes_detail')->insert(['id'=>20,'food_recipe_id'=>10,'product_id'=>1,'quantity'=>2,'uom_id'=>1,'packing_id'=>1]);
        $this->db->table('food_recipe_addon_dtls')->insert(['id'=>30,'food_recipe_id'=>10,'addon_id'=>5,'product_id'=>1,'quantity'=>-0.5,'uom_id'=>1,'packing_id'=>1]);
        $this->db->table('options_list')->insert([['id'=>100,'name'=>'Original'],['id'=>101,'name'=>'New food']]);
        $this->db->table('add_ons')->insert(['id'=>5,'name'=>'No onion']);
        $this->db->table('food_option_addons')->insert(['option_list_id'=>101,'addon_id'=>5]);
        $this->db->table('tbl_purc_product')->insert(['product_id'=>1,'product_name'=>'Onion']);
        $this->db->table('tbl_defi_uom')->insert(['uom_id'=>1,'uom_name'=>'PCS']);
        $this->db->table('tbl_purc_product_barcode')->insert(['product_barcode_id'=>1,'product_id'=>1,'product_barcode_barcode'=>'B1','uom_id'=>1,'product_barcode_packing'=>1]);
        $this->controller = (new \ReflectionClass(FoodRecipeController::class))->newInstanceWithoutConstructor();
    }

    protected function tearDown(): void
    {
        $this->db->getDatabaseManager()->disconnect();
        \Illuminate\Database\Eloquent\Model::unsetConnectionResolver();
        Facade::clearResolvedInstances(); Facade::setFacadeApplication(null); Container::setInstance(null);
        \Mockery::close(); parent::tearDown();
    }

    private function payload()
    {
        return ['duplicate_from'=>10,'food_id'=>101,'recipe_type'=>'option','formulation_date'=>'01-01-2026',
            'pd'=>[1=>['product_id'=>1,'pd_barcode'=>'B1','pd_uom'=>1,'pd_packing'=>1,'quantity'=>2]],
            'addon_pd'=>[['addon_id'=>5,'product_id'=>1,'uom_id'=>1,'packing_id'=>1,'quantity'=>-0.5]]];
    }

    public function test_duplicate_creates_new_rows_and_preserves_original_and_signed_addons()
    {
        $before = $this->db->table('food_recipes')->where('id',10)->first();
        $response = $this->controller->store(Request::create('/food-recipes/form','POST',$this->payload()));
        $this->assertSame('success', $response->getData(true)['status']);
        $this->assertEquals($before, $this->db->table('food_recipes')->where('id',10)->first());
        $this->assertSame(2, $this->db->table('food_recipes')->count());
        $this->assertEquals(2, $this->db->table('food_recipes_detail')->where('food_recipe_id',11)->value('quantity'));
        $this->assertEquals(-0.5, $this->db->table('food_recipe_addon_dtls')->where('food_recipe_id',11)->value('quantity'));
        $this->assertEquals(2, $this->db->table('food_recipes')->where('id',11)->value('branch_id'));
        $this->assertEquals(1, $this->db->table('food_recipes')->where('id',10)->value('branch_id'));
    }

    public function test_duplicate_open_is_new_mode_with_all_details_and_no_database_writes()
    {
        $data = $this->controller->create(Request::create('/food-recipes/form','GET',['duplicate_from'=>10]));
        $this->assertSame('new', $data['page_data']['type']);
        $this->assertSame('341-create', $data['permission']);
        $this->assertEquals(11, $data['document_code']);
        $this->assertArrayNotHasKey('id', $data);
        $this->assertArrayNotHasKey('print', $data['page_data']);
        $this->assertCount(1, $data['current']->dtls);
        $this->assertEquals(-0.5, $data['current']->addonDtls->first()->quantity);
        $this->assertSame(1, $this->db->table('food_recipes')->count());
    }

    public function test_normal_new_and_edit_modes_remain_distinct()
    {
        $new = $this->controller->create(Request::create('/food-recipes/form','GET'));
        $edit = $this->controller->create(Request::create('/food-recipes/form/10','GET'),10);
        $this->assertSame('new', $new['page_data']['type']);
        $this->assertArrayNotHasKey('current', $new);
        $this->assertSame('edit', $edit['page_data']['type']);
        $this->assertSame('341-edit', $edit['permission']);
        $this->assertEquals(10, $edit['id']);
        $this->assertArrayNotHasKey('duplicate_from', $edit);
    }

    public function test_duplicate_source_from_another_company_is_not_accessible()
    {
        $this->db->table('food_recipes')->where('id',10)->update(['company_id'=>9]);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->controller->store(Request::create('/','POST',$this->payload()));
    }

    public function test_duplicate_cannot_overwrite_source_or_save_same_food()
    {
        $payload = $this->payload();
        $this->assertSame(422, $this->controller->store(Request::create('/','POST',$payload),10)->getStatusCode());
        $payload['food_id'] = 100;
        $this->assertSame(422, $this->controller->store(Request::create('/','POST',$payload))->getStatusCode());
        $this->assertSame(1, $this->db->table('food_recipes')->count());
    }

    public function test_unlinked_addon_is_rejected_without_writes()
    {
        $this->db->table('food_option_addons')->delete();
        $this->assertSame(422, $this->controller->store(Request::create('/','POST',$this->payload()))->getStatusCode());
        $this->assertSame(1, $this->db->table('food_recipes')->count());
    }

    public function test_normal_create_and_edit_still_work_without_duplicate_marker()
    {
        $payload = $this->payload(); unset($payload['duplicate_from']);
        $this->assertSame('success', $this->controller->store(Request::create('/','POST',$payload))->getData(true)['status']);
        $payload['pd'][1]['quantity'] = 3;
        $this->assertSame('success', $this->controller->store(Request::create('/','POST',$payload),11)->getData(true)['status']);
        $this->assertSame(2, $this->db->table('food_recipes')->count());
        $this->assertEquals(3, $this->db->table('food_recipes_detail')->where('food_recipe_id',11)->value('quantity'));
        $this->assertSame(1, $this->db->table('food_recipe_addon_dtls')->where('food_recipe_id',11)->count());
    }
}
