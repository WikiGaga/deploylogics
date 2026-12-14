<?php

namespace Tests\Unit;

use App\Http\Controllers\Api\OrderRecipeUsageController;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Events\Dispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;

/** Executes the real controller and Eloquent writes against disposable SQLite only. */
class IngredientUsageControllerFlowTest extends TestCase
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
        $this->db->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $this->db->setEventDispatcher(new Dispatcher($app));
        $this->db->setAsGlobal();
        $this->db->bootEloquent();
        $app->instance('db', $this->db->getDatabaseManager());
        $auth = new class {
            public function user() { return (object) ['business_id' => 1, 'company_id' => 1, 'branch_id' => 1]; }
        };
        $app->instance(\Illuminate\Contracts\Auth\Factory::class, $auth);
        $validator = new \Illuminate\Validation\Factory(new \Illuminate\Translation\Translator(
            new \Illuminate\Translation\ArrayLoader(), 'en'), $app);
        $app->instance('validator', $validator);
        $response = \Mockery::mock(\Illuminate\Contracts\Routing\ResponseFactory::class);
        $response->shouldReceive('json')->andReturnUsing(function ($data, $status = 200) { return new JsonResponse($data, $status); });
        $app->instance(\Illuminate\Contracts\Routing\ResponseFactory::class, $response);
        $tables = [
            'tbl_soft_branch' => ['branch_id', 'business_id', 'company_id'],
            'orders' => ['id', 'restaurant_id', 'order_date', 'payment_status', 'order_status'],
            'order_details' => ['id', 'order_id', 'food_id', 'quantity', 'variation', 'add_ons', 'is_deleted'],
            'variation_options' => ['id', 'food_id', 'options_list_id'],
            'food_recipes' => ['id', 'food_id', 'recipe_type', 'recipe_date', 'business_id', 'company_id', 'branch_id'],
            'food_recipes_detail' => ['id', 'food_recipe_id', 'product_id', 'quantity', 'packing_id', 'uom_id'],
            'food_recipe_addon_dtls' => ['id', 'food_recipe_id', 'addon_id', 'product_id', 'quantity', 'packing_id', 'uom_id'],
            'tbl_purc_product' => ['product_id'],
            'tbl_purc_product_barcode' => ['product_barcode_id', 'product_id', 'product_barcode_barcode', 'uom_id', 'product_barcode_packing'],
            'order_recipe_usages' => ['id', 'order_id', 'order_detail_id', 'restaurant_id', 'food_id', 'option_list_id', 'food_recipe_id', 'source_breakdown', 'product_id', 'order_quantity', 'product_quantity', 'product_quantity_used', 'measure_unit', 'usage_date'],
        ];
        foreach ($tables as $name => $columns) {
            $this->db->schema()->create($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    if ($column === 'id') $table->increments('id');
                    else $table->text($column)->nullable();
                }
                $table->timestamps();
            });
        }
        $this->table('tbl_soft_branch')->insert(['branch_id' => 2, 'business_id' => 1, 'company_id' => 1]);
        $this->table('tbl_purc_product')->insert(['product_id' => 100]);
        $this->table('tbl_purc_product_barcode')->insert(['product_barcode_id' => 1, 'product_id' => 100, 'product_barcode_barcode' => 'BAR100', 'uom_id' => 1, 'product_barcode_packing' => 1]);
        $this->table('food_recipes')->insert(['id' => 8, 'food_id' => 34, 'recipe_type' => 'option', 'recipe_date' => '2026-12-01', 'business_id' => 1, 'company_id' => 1, 'branch_id' => 1]);
        $this->table('food_recipes_detail')->insert(['food_recipe_id' => 8, 'product_id' => 100, 'quantity' => 0.02, 'packing_id' => 1, 'uom_id' => 1]);
        $this->table('food_recipe_addon_dtls')->insert(['food_recipe_id' => 8, 'addon_id' => 11, 'product_id' => 100, 'quantity' => -0.02, 'packing_id' => 1, 'uom_id' => 1]);
        $this->table('variation_options')->insert(['id' => 72, 'food_id' => 510, 'options_list_id' => 34]);
    }

    protected function tearDown(): void
    {
        $this->db->getDatabaseManager()->disconnect();
        \Illuminate\Database\Eloquent\Model::unsetConnectionResolver();
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);
        \Mockery::close();
        parent::tearDown();
    }

    private function table($name) { return $this->db->table($name); }

    private function order($id, $list = 34, array $addons = [], $date = '2026-12-09 12:00:00')
    {
        $this->table('orders')->insert(['id' => $id, 'restaurant_id' => 2, 'order_date' => $date, 'payment_status' => 'paid', 'order_status' => 'delivered']);
        $this->table('order_details')->insert(['id' => $id, 'order_id' => $id, 'food_id' => 510, 'quantity' => 2,
            'variation' => json_encode([['values' => [$list === 34 ? ['option_id' => 72] : ['options_list_id' => $list]], 'addons' => $addons]]), 'add_ons' => '[]', 'is_deleted' => 'N']);
    }

    private function sync()
    {
        $response = (new OrderRecipeUsageController())->store(new Request(['branch_id' => 2, 'date_from' => '2026-12-07', 'date_to' => '2026-12-10']));
        return [$response->getStatusCode(), $response->getData(true)];
    }

    public function testCompanyWideRecipeNegativeAddonAndRepeatSyncWriteOneNetRow(): void
    {
        $this->order(1, 34, [['id' => 11, 'quantity' => 1, 'option_id' => 72]]);
        list($status, $result) = $this->sync();
        $this->assertSame(200, $status);
        $this->assertTrue($result['success']);
        $row = $this->table('order_recipe_usages')->first();
        $this->assertSame(2, (int) $row->restaurant_id);
        $this->assertEquals(0.02, $row->product_quantity_used);
        $this->assertCount(2, json_decode($row->source_breakdown, true));
        $this->sync();
        $this->assertSame(1, $this->table('order_recipe_usages')->count());
        $this->assertEquals(0.02, $this->table('order_recipe_usages')->sum('product_quantity_used'));
    }

    public function testUnconfiguredFoodAndAddonDoNotBlockValidRecipe(): void
    {
        $this->order(1, 34, [['id' => 5, 'quantity' => 1, 'option_id' => 72]]);
        $this->order(2, 999, [['id' => 11, 'quantity' => 1]]);
        list($status, $result) = $this->sync();
        $this->assertSame(200, $status);
        $this->assertSame(1, $result['unmatched']['no_recipe']);
        $this->assertSame(1, $result['unmatched']['no_addon_recipe']);
        $this->assertSame(1, $result['inserted_rows']);
        $this->assertEquals(0.04, $this->table('order_recipe_usages')->sum('product_quantity_used'));
    }

    public function testFutureRecipeSkipsWholeLineAndPreservesItsOldUsageWhileOtherOrdersSync(): void
    {
        $this->table('food_recipes')->where('id', 8)->update(['recipe_date' => '2026-12-10']);
        $this->order(1);
        $this->order(2, 34, [], '2026-12-10 12:00:00');
        $this->table('order_recipe_usages')->insert(['order_detail_id' => 1, 'restaurant_id' => 2, 'usage_date' => '2026-12-09', 'product_id' => 100, 'product_quantity_used' => 0.123]);
        list($status, $result) = $this->sync();
        $this->assertSame(200, $status);
        $this->assertSame(1, $result['unmatched']['recipe_not_effective']);
        $this->assertSame(1, $result['inserted_rows']);
        $this->assertEquals(0.123, $this->table('order_recipe_usages')->where('order_detail_id', 1)->value('product_quantity_used'));
    }

    public function testPositiveAddonPackingAndRepeatedSelectionsAreNotMultipliedByFoodQuantity(): void
    {
        $this->table('food_recipe_addon_dtls')->update(['quantity' => 0.01, 'packing_id' => 6]);
        $this->order(1, 34, [
            ['id' => 11, 'quantity' => 1, 'option_id' => 72],
            ['id' => 11, 'quantity' => 2, 'option_id' => 72],
        ]);
        list($status, $result) = $this->sync();
        $this->assertSame(200, $status);
        $this->assertSame(1, $result['inserted_rows']);
        $row = $this->table('order_recipe_usages')->first();
        // Base .02 * 2, plus .01 * packing 6 * selected total 3.
        $this->assertEquals(0.22, $row->product_quantity_used);
        $this->assertCount(3, json_decode($row->source_breakdown, true));
    }

    public function testNestedAndTopLevelSelectionsRemainIndependent(): void
    {
        $this->order(1, 34, [['id' => 11, 'quantity' => 1, 'option_id' => 72]]);
        $this->table('order_details')->where('id', 1)->update(['add_ons' => '[{"id":11,"quantity":1}]']);
        list($status, $result) = $this->sync();
        $this->assertSame(200, $status);
        $this->assertSame(1, $result['inserted_rows']);
        $this->assertEquals(0.0, $this->table('order_recipe_usages')->sum('product_quantity_used'));
    }

    public function testCompanyIsolationDoesNotUseAnotherCompanyRecipe(): void
    {
        $this->table('food_recipes')->update(['company_id' => 99]);
        $this->order(1);
        list($status, $result) = $this->sync();
        $this->assertSame(200, $status);
        $this->assertSame(0, $result['inserted_rows']);
        $this->assertTrue($result['existing_usage_preserved']);
        $this->assertSame(0, $this->table('order_recipe_usages')->count());
    }

    public function testUnresolvedAddonAssociationPreservesEveryExistingRow(): void
    {
        $this->order(1, 34, [['id' => 11, 'quantity' => 1, 'option_id' => 999]]);
        $this->table('order_recipe_usages')->insert(['order_detail_id' => 1, 'restaurant_id' => 2, 'usage_date' => '2026-12-09', 'product_quantity_used' => 0.123]);
        list($status, $result) = $this->sync();
        $this->assertSame(422, $status);
        $this->assertSame('unresolved_addon_option', $result['resolution_errors'][0]['reason']);
        $this->assertSame(0, $result['stale_rows_removed']);
        $this->assertEquals(0.123, $this->table('order_recipe_usages')->sum('product_quantity_used'));
    }

    public function testInvalidConfiguredIngredientPreventsPartialReplacement(): void
    {
        $this->table('food_recipes_detail')->update(['product_id' => 999]);
        $this->order(1);
        list($status, $result) = $this->sync();
        $this->assertSame(422, $status);
        $this->assertSame(1, $result['unmatched']['invalid_product']);
        $this->assertSame(0, $result['inserted_rows']);
    }

    public function testCanceledOrdersAreExcludedAndTheirStaleUsageIsRemoved(): void
    {
        $this->order(1);
        $this->sync();
        $this->table('orders')->where('id', 1)->update(['order_status' => 'canceled']);
        list($status, $result) = $this->sync();
        $this->assertSame(200, $status);
        $this->assertSame(1, $result['stale_rows_removed']);
        $this->assertSame(0, $this->table('order_recipe_usages')->count());
    }

    public function testResyncDoesNotDeleteOtherBranchOrOutsideDateUsage(): void
    {
        $this->order(1);
        $this->table('order_recipe_usages')->insert([
            ['order_detail_id' => 900, 'restaurant_id' => 3, 'usage_date' => '2026-12-09', 'product_quantity_used' => 1],
            ['order_detail_id' => 901, 'restaurant_id' => 2, 'usage_date' => '2026-12-01', 'product_quantity_used' => 1],
        ]);
        $this->sync();
        $this->assertSame(3, $this->table('order_recipe_usages')->count());
        $this->assertSame(2, $this->table('order_recipe_usages')->whereIn('order_detail_id', [900, 901])->count());
    }

    public function testOnlyFutureOrdersReturnSkippedSuccessWithoutDeletingExistingUsage(): void
    {
        $this->table('food_recipes')->update(['recipe_date' => '2026-12-14']);
        $this->order(1);
        $this->table('order_recipe_usages')->insert(['order_detail_id' => 1, 'restaurant_id' => 2, 'usage_date' => '2026-12-09', 'product_quantity_used' => 0.123]);
        list($status, $result) = $this->sync();
        $this->assertSame(200, $status);
        $this->assertTrue($result['success']);
        $this->assertSame(0, $result['inserted_rows']);
        $this->assertTrue($result['existing_usage_preserved']);
        $this->assertEquals(0.123, $this->table('order_recipe_usages')->sum('product_quantity_used'));
    }

    public function testChangingOrderQuantityReplacesRatherThanAddsToPreviousUsage(): void
    {
        $this->order(1);
        $this->sync();
        $this->table('order_details')->update(['quantity' => 3]);
        $this->sync();
        $this->assertSame(1, $this->table('order_recipe_usages')->count());
        $this->assertEquals(0.06, $this->table('order_recipe_usages')->sum('product_quantity_used'));
    }

    public function testFailedInsertRollsBackRangeDeletion(): void
    {
        $this->order(1);
        $this->sync();
        $logger = \Mockery::mock();
        $logger->shouldReceive('error')->once();
        Container::getInstance()->instance('log', $logger);
        $this->db->getConnection()->statement("CREATE TRIGGER fail_usage_insert BEFORE INSERT ON order_recipe_usages BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        list($status, $result) = $this->sync();
        $this->assertSame(500, $status);
        $this->assertFalse($result['success']);
        $this->assertSame(1, $this->table('order_recipe_usages')->count());
        $this->assertEquals(0.04, $this->table('order_recipe_usages')->sum('product_quantity_used'));
    }
}
