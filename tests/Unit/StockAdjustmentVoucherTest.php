<?php

namespace Tests\Unit;

use App\Http\Controllers\Inventory\StockController;
use App\Models\TblInveStock;
use App\Services\StockAdjustmentVoucherService;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Facade;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;

/** All writes use disposable SQLite, never the configured ERP connection. */
class StockAdjustmentVoucherTest extends TestCase
{
    private $db;
    private $stock;
    private $service;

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
        $this->db->bootEloquent();
        $app->instance('db', $this->db->getDatabaseManager());
        $app->instance('validator', new \Illuminate\Validation\Factory(
            new \Illuminate\Translation\Translator(new \Illuminate\Translation\ArrayLoader(), 'en'), $app));
        $tables = [
            'tbl_inve_stock' => ['stock_id', 'stock_code_type', 'stock_code', 'stock_date', 'stock_user_id',
                'business_id', 'company_id', 'branch_id', 'voucher_id', 'posted', 'staging_apply', 'current_stg_id'],
            'tbl_inve_stock_dtl' => ['stock_dtl_id', 'stock_id', 'stock_dtl_amount', 'business_id', 'company_id', 'branch_id'],
            'tbl_defi_configuration_branches' => ['configuration_branches_id', 'business_id', 'company_id',
                'branch_id', 'acc_branch_id', 'stk_adjust_debit_ac', 'stk_adjust_credit_ac',
                'stk_opening_debit_ac', 'stk_opening_credit_ac', 'damage_item_debit_ac', 'damage_item_credit_ac'],
            'tbl_acco_chart_account' => ['chart_account_id', 'business_id', 'company_id', 'chart_level'],
            'tbl_acco_voucher' => ['voucher_id', 'voucher_document_id', 'voucher_no', 'voucher_date', 'voucher_type',
                'voucher_descrip', 'business_id', 'company_id', 'branch_id', 'voucher_user_id', 'posted',
                'staging_apply', 'current_stg_id', 'voucher_sr_no', 'chart_account_id', 'voucher_debit', 'voucher_credit'],
        ];
        foreach ($tables as $name => $columns) {
            $this->db->schema()->create($name, function (Blueprint $t) use ($columns, $name) {
                foreach ($columns as $column) {
                    if (($name === 'tbl_inve_stock' && $column === 'stock_id') || ($name === 'tbl_inve_stock_dtl' && $column === 'stock_dtl_id') || $column === 'configuration_branches_id') $t->bigIncrements($column);
                    elseif ($column === 'stock_id') $t->bigInteger($column)->nullable();
                    else $t->text($column)->nullable();
                }
                $t->timestamps();
            });
        }
        $this->db->table('tbl_inve_stock')->insert(['stock_id' => 100, 'stock_code_type' => 'sa',
            'stock_code' => 'SA-0001', 'stock_date' => '2026-12-22', 'stock_user_id' => 7,
            'business_id' => 1, 'company_id' => 1, 'branch_id' => 2, 'posted' => 0]);
        $this->stock = TblInveStock::find(100);
        foreach ([11, 12, 21, 22] as $id) {
            $this->db->table('tbl_acco_chart_account')->insert(['chart_account_id' => $id,
                'business_id' => 1, 'company_id' => 1, 'chart_level' => 4]);
        }
        $this->mapping(2, 2, 11, 12);
        $this->service = new StockAdjustmentVoucherService();
    }

    protected function tearDown(): void
    {
        \Mockery::close();
        $this->db->getDatabaseManager()->disconnect();
        \Illuminate\Database\Eloquent\Model::unsetConnectionResolver();
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication(null);
        Container::setInstance(null);
        parent::tearDown();
    }

    private function mapping($owner, $target, $debit, $credit, $company = 1)
    {
        $this->db->table('tbl_defi_configuration_branches')->insert(['business_id' => 1,
            'company_id' => $company, 'branch_id' => $owner, 'acc_branch_id' => $target,
            'stk_adjust_debit_ac' => $debit, 'stk_adjust_credit_ac' => $credit]);
    }

    private function amounts(array $amounts)
    {
        $this->db->table('tbl_inve_stock_dtl')->delete();
        foreach ($amounts as $amount) {
            $this->db->table('tbl_inve_stock_dtl')->insert(['stock_id' => 100, 'stock_dtl_amount' => $amount,
                'business_id' => 1, 'company_id' => 1, 'branch_id' => 2]);
        }
    }

    private function rows()
    {
        return $this->db->table('tbl_acco_voucher')->where('voucher_type', 'SA')
            ->where('voucher_document_id', 100)->orderBy('voucher_sr_no')->get();
    }

    /** @dataProvider signedTotals */
    public function test_balanced_two_line_voucher_for_positive_negative_and_mixed_items($amounts, $debit, $credit, $value)
    {
        $this->amounts($amounts);
        $this->service->sync($this->stock);
        $rows = $this->rows();
        $this->assertCount(2, $rows);
        $this->assertEquals($debit, $rows[0]->chart_account_id);
        $this->assertEquals($credit, $rows[1]->chart_account_id);
        $this->assertEquals($value, $rows->sum('voucher_debit'));
        $this->assertEquals($value, $rows->sum('voucher_credit'));
        $this->assertEquals($this->stock->voucher_id, $rows[0]->voucher_id);
        $this->assertEquals(2, $rows[0]->branch_id);
    }

    public function signedTotals(): array
    {
        return [[[100], 11, 12, 100], [[-100], 12, 11, 100],
            [[500, -300], 11, 12, 200], [[300, -500], 12, 11, 200], [[0.125, 0.25], 11, 12, 0.375]];
    }

    public function test_voucher_uses_two_individual_inserts_with_oracle_values_grammar()
    {
        $this->amounts([2.000]);
        $connection = $this->db->getConnection();
        $connection->enableQueryLog();
        $this->service->sync($this->stock);
        $inserts = collect($connection->getQueryLog())->filter(function ($query) {
            return preg_match('/^insert into ["`]?tbl_acco_voucher/i', $query['query']);
        })->values();
        $this->assertCount(2, $inserts);
        $grammar = new \Yajra\Oci8\Query\Grammars\OracleGrammar();
        foreach ($inserts as $insert) {
            $this->assertSame(1, substr_count(strtolower($insert['query']), 'values'));
            $row = [
                'voucher_debit' => $insert['bindings'][array_search('voucher_debit', $this->insertColumns($insert['query']))],
                'voucher_credit' => $insert['bindings'][array_search('voucher_credit', $this->insertColumns($insert['query']))],
            ];
            $this->assertTrue(is_float($row['voucher_debit']) !== is_float($row['voucher_credit']));
            $sql = $grammar->compileInsert($connection->table('tbl_acco_voucher'), $row);
            $this->assertStringNotContainsString('union all', strtolower($sql));
            $this->assertStringContainsString('values', strtolower($sql));
        }
    }

    private function insertColumns(string $sql): array
    {
        preg_match('/\(([^)]+)\)/', $sql, $match);
        return array_map(function ($column) { return trim($column, ' "`'); }, explode(',', $match[1]));
    }

    public function test_edit_replaces_two_lines_and_zero_net_removes_old_lines()
    {
        $this->amounts([100]); $this->service->sync($this->stock);
        $id = $this->stock->voucher_id;
        $this->amounts([-50]); $this->service->sync($this->stock);
        $this->assertCount(2, $this->rows());
        $this->assertEquals($id, $this->stock->voucher_id);
        $this->assertEquals(50, $this->rows()[0]->voucher_debit);
        $this->amounts([500, -500]); $this->service->sync($this->stock);
        $this->assertCount(0, $this->rows());
        $this->assertNull($this->stock->fresh()->voucher_id);
    }

    public function test_branch_own_mapping_wins_and_other_company_mapping_is_ignored()
    {
        $this->mapping(1, 2, 21, 22);
        $this->mapping(2, 2, 21, 22, 9);
        $this->amounts([100]); $this->service->sync($this->stock);
        $this->assertEquals(11, $this->rows()[0]->chart_account_id);
    }

    public function test_adjustment_never_borrows_another_owners_configuration()
    {
        $this->db->table('tbl_defi_configuration_branches')->delete();
        $this->mapping(1, 2, 21, 22);
        $this->amounts([100]);
        $this->expectException(ValidationException::class);
        $this->service->sync($this->stock);
    }

    /** @dataProvider badMappings */
    public function test_invalid_or_ambiguous_accounts_fail_before_replacing_existing_voucher($case)
    {
        $this->amounts([100]); $this->service->sync($this->stock);
        $before = $this->rows();
        if ($case === 'missing') $this->db->table('tbl_defi_configuration_branches')->delete();
        if ($case === 'same') $this->db->table('tbl_defi_configuration_branches')->update(['stk_adjust_credit_ac' => 11]);
        if ($case === 'wrong_company') $this->db->table('tbl_acco_chart_account')->where('chart_account_id', 11)->update(['company_id' => 9]);
        if ($case === 'wrong_level') $this->db->table('tbl_acco_chart_account')->where('chart_account_id', 11)->update(['chart_level' => 3]);
        if ($case === 'ambiguous') {
            $this->db->table('tbl_defi_configuration_branches')->delete();
            $this->mapping(1, 2, 11, 12); $this->mapping(3, 2, 21, 22);
        }
        try {
            $this->service->sync($this->stock);
            $this->fail('Expected invalid account configuration to stop the save.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors()['stock_accounts']);
            $this->assertEquals($before, $this->rows());
        }
    }

    public function badMappings(): array
    {
        return [['missing'], ['same'], ['wrong_company'], ['wrong_level'], ['ambiguous']];
    }

    public function test_outer_save_transaction_rolls_back_header_and_voucher_together()
    {
        $this->amounts([100]);
        try {
            $this->db->getConnection()->transaction(function () {
                $this->service->sync($this->stock);
                throw new \RuntimeException('Simulated staging failure');
            });
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated staging failure', $e->getMessage());
        }
        $this->assertCount(0, $this->rows());
        $this->assertNull($this->stock->fresh()->voucher_id);
    }

    public function test_existing_status_sync_handles_post_unpost_and_cancel_with_document_scope()
    {
        $this->amounts([100]); $this->service->sync($this->stock);
        $controller = (new \ReflectionClass(StockController::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod($controller, 'syncStockAccountingVoucherPosted');
        $method->setAccessible(true);
        foreach ([1, 0, 2] as $status) {
            $this->stock->posted = $status;
            $this->stock->staging_apply = 1;
            $this->stock->current_stg_id = 9;
            $method->invoke($controller, $this->stock);
            foreach ($this->rows() as $row) {
                $this->assertEquals($status, $row->posted);
                $this->assertEquals(9, $row->current_stg_id);
            }
        }
        $this->assertCount(2, $this->rows());
    }

    public function test_unrelated_stock_types_are_not_changed()
    {
        $this->stock->stock_code_type = 'st';
        $this->service->sync($this->stock);
        $this->assertCount(0, $this->rows());
        $this->assertNull($this->stock->voucher_id);
    }

    public function test_missing_nonzero_voucher_cannot_be_posted_but_zero_is_allowed()
    {
        $service = new \App\Services\InventoryVoucherService();
        $this->amounts([2]);
        try {
            $service->assertAdjustmentVoucherComplete($this->stock);
            $this->fail('Missing voucher must block posting.');
        } catch (\RuntimeException $e) {
            $this->assertSame(422, $e->getCode());
        }
        $this->amounts([2, -2]);
        $service->assertAdjustmentVoucherComplete($this->stock);
        $this->assertCount(0, $this->rows());
    }

    public function test_verified_identical_accounts_reject_save_and_repair_without_writes()
    {
        $this->amounts([2]);
        $this->db->table('tbl_defi_configuration_branches')->update(['stk_adjust_credit_ac' => 11]);
        $repair = new \App\Services\StockAdjustmentVoucherRepair();
        $this->assertSame('blocked', $repair->run($this->stock)['status']);
        $this->assertSame('blocked', $repair->run($this->stock, true)['status']);
        $this->assertCount(0, $this->rows());
        $this->assertNull($this->stock->fresh()->voucher_id);
        $this->expectException(ValidationException::class);
        $this->service->sync($this->stock);
    }

    public function test_repair_is_readonly_by_default_and_explicit_apply_is_idempotent()
    {
        $this->amounts([-2200.800]);
        $this->stock->posted = 1; $this->stock->save();
        $repair = new \App\Services\StockAdjustmentVoucherRepair();
        $this->db->getConnection()->enableQueryLog();
        $report = $repair->run($this->stock);
        $queries = $this->db->getConnection()->getQueryLog();
        foreach ($queries as $query) $this->assertSame(0, preg_match('/^\s*(insert|update|delete)/i', $query['query']));
        $this->assertSame('ready', $report['status']);
        $this->assertEquals(12, $report['debit_account']);
        $this->assertCount(0, $this->rows());
        $this->db->getConnection()->flushQueryLog();
        $this->assertSame('applied', $repair->run($this->stock, true)['status']);
        $this->assertCount(2, collect($this->db->getConnection()->getQueryLog())->filter(function ($query) {
            return preg_match('/^insert into ["`]?tbl_acco_voucher/i', $query['query']);
        }));
        $this->assertCount(2, $this->rows());
        $this->assertEquals(1, $this->rows()[0]->posted);
        $this->assertSame('blocked', $repair->run($this->stock, true)['status']);
        $this->assertCount(2, $this->rows());
    }

    public function test_configuration_rejects_same_or_partial_pair_but_accepts_unconfigured_rows()
    {
        \App\Models\TblDefiConfigBranches::validateInventoryPairs([]);
        \App\Models\TblDefiConfigBranches::validateInventoryPairs(['stk_adjust_debit_ac' => 11, 'stk_adjust_credit_ac' => 12]);
        foreach ([['stk_adjust_debit_ac' => 11], ['stk_adjust_debit_ac' => 11, 'stk_adjust_credit_ac' => '11']] as $values) {
            try {
                \App\Models\TblDefiConfigBranches::validateInventoryPairs($values, 'acc.19');
                $this->fail('Expected account-pair validation.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('acc.19.stk_adjust_credit_ac', $e->errors());
            }
        }
    }

    public function test_configuration_update_preserves_all_target_rows_ids_and_omitted_accounts()
    {
        $this->storeController(); // Auth/validator/response bindings only, disposable SQLite.
        $this->db->schema()->table('tbl_defi_configuration_branches', function (Blueprint $t) {
            foreach (['configuration_branches_user_id', 'stock_transfer_income', 'stock_transfer_stock',
                'stock_transfer_branch', 'stock_transfer_cash', 'stock_transfer_vat', 'stock_transfer_discount',
                'store_receive_stock', 'stock_receive_cash', 'stock_receive_branch', 'stock_receive_vat',
                'stock_receive_discount', 'prod_cons_debit_ac', 'prod_cons_credit_ac', 'recipe_debit_ac', 'recipe_credit_ac'] as $field) $t->text($field)->nullable();
        });
        foreach (range(5, 22) as $target) $this->mapping(1, $target, 11, 12);
        $before = $this->db->table('tbl_defi_configuration_branches')->where('branch_id', 1)->get();
        $controller = new \App\Http\Controllers\Setting\ConfigurationController();
        $method = new \ReflectionMethod($controller, 'saveBranchAccounts'); $method->setAccessible(true);
        $this->db->getConnection()->transaction(function () use ($method, $controller) {
            $method->invoke($controller, [['branch_id' => 19, 'stock_transfer_income' => 21]]);
        });
        $after = $this->db->table('tbl_defi_configuration_branches')->where('branch_id', 1)->get();
        $this->assertCount(18, $after);
        $this->assertEquals($before->pluck('configuration_branches_id'), $after->pluck('configuration_branches_id'));
        $this->assertEquals(11, $after->firstWhere('acc_branch_id', 19)->stk_adjust_debit_ac);
        $this->assertEquals(21, $after->firstWhere('acc_branch_id', 19)->stock_transfer_income);
        $this->assertEquals($before->firstWhere('acc_branch_id', 20), $after->firstWhere('acc_branch_id', 20));
        try {
            $this->db->getConnection()->transaction(function () use ($method, $controller) {
                $method->invoke($controller, [
                    ['branch_id' => 19, 'stk_adjust_debit_ac' => 21, 'stk_adjust_credit_ac' => 22],
                    ['branch_id' => 20, 'stk_adjust_debit_ac' => 11, 'stk_adjust_credit_ac' => 11],
                ]);
            });
            $this->fail('Invalid second row must roll back the entire update.');
        } catch (ValidationException $e) {
            $this->assertEquals($after, $this->db->table('tbl_defi_configuration_branches')->where('branch_id', 1)->get());
        }
    }

    private function storeController()
    {
        $app = Container::getInstance();
        $app->instance(\Illuminate\Contracts\Auth\Factory::class, new class {
            public function user() { return (object) ['id' => 7, 'business_id' => 1, 'company_id' => 1, 'branch_id' => 1]; }
        });
        $app->instance('translator', new \Illuminate\Translation\Translator(new \Illuminate\Translation\ArrayLoader(), 'en'));
        $response = \Mockery::mock(\Illuminate\Contracts\Routing\ResponseFactory::class);
        $response->shouldReceive('json')->andReturnUsing(function ($data, $status = 200) {
            return new \Illuminate\Http\JsonResponse($data, $status);
        });
        $app->instance(\Illuminate\Contracts\Routing\ResponseFactory::class, $response);
        foreach ([
            'tbl_soft_user_branch' => ['user_id', 'branch_id'],
            'tbl_defi_store' => ['store_id', 'branch_id', 'business_id', 'company_id'],
            'tbl_purc_product_barcode' => ['product_barcode_id', 'product_id', 'uom_id', 'product_barcode_barcode', 'business_id'],
        ] as $name => $columns) {
            $this->db->schema()->create($name, function (Blueprint $t) use ($columns) {
                foreach ($columns as $column) $t->text($column)->nullable();
            });
        }
        $stockColumns = ['stock_menu_id','sales_rate_type','sales_rate_perc','start_date','end_date','is_expiry',
            'sale_rate','cost_rate','stock_total_qty','stock_total_amount','product_id','product_barcode_id',
            'formulation_id','product_barcode_packing','uom_id','product_qty_base_unit','assamble_qty',
            'stock_rate_type','stock_rate_perc','ref_grn_id','ref_grn_code','stock_store_from_id','stock_branch_from_id','sales_sales_type',
            'stock_rate_by','stock_remarks','stock_request_id','stock_location_id','stock_entry_status','supplier_id',
            'stock_total_items','stock_total_gross_net_amount','stock_advance_tax_perc','stock_advance_tax_amount','stock_total_net_amount'];
        $detailColumns = ['stock_dtl_sr_no','product_id','product_barcode_id','product_barcode_barcode','uom_id',
            'stock_dtl_packing','stock_dtl_quantity','stock_dtl_qty_base_unit','stock_dtl_rate','stock_dtl_sale_rate',
            'stock_dtl_sale_amount','stock_dtl_demand_quantity','stock_dtl_stock_transfer_qty','stock_dtl_formula_qty',
            'stock_dtl_batch_no','stock_dtl_store','stock_dtl_disc_percent','stock_dtl_disc_amount','stock_dtl_vat_percent',
            'stock_dtl_vat_amount','stock_dtl_total_amount','stock_dtl_stock_quantity','stock_dtl_physical_quantity',
            'stock_dtl_production_date','stock_dtl_expiry_date','dtl_user_id'];
        foreach (['tbl_inve_stock' => $stockColumns, 'tbl_inve_stock_dtl' => $detailColumns] as $name => $columns) {
            $this->db->schema()->table($name, function (Blueprint $t) use ($columns) {
                foreach ($columns as $column) $t->text($column)->nullable();
            });
        }
        $this->db->table('tbl_soft_user_branch')->insert(['user_id' => 7, 'branch_id' => 2]);
        $this->db->table('tbl_defi_store')->insert(['store_id' => 4, 'branch_id' => 2, 'business_id' => 1, 'company_id' => 1]);
        $this->db->table('tbl_purc_product_barcode')->insert(['product_barcode_id' => 9, 'product_id' => 8,
            'uom_id' => 1, 'product_barcode_barcode' => 'B9', 'business_id' => 1]);
        return (new \ReflectionClass(StockAdjustmentStoreHarness::class))->newInstanceWithoutConstructor();
    }

    public function test_configuration_load_uses_one_scoped_chart_query_for_all_branches()
    {
        $this->storeController();
        foreach (['tbl_defi_configuration', 'tbl_defi_shortcut_keys', 'tbl_soft_branch'] as $table) {
            $this->db->schema()->create($table, function (Blueprint $t) {
                foreach (['business_id', 'company_id', 'branch_id', 'branch_active_status'] as $field) $t->integer($field)->nullable();
            });
        }
        $this->db->table('tbl_defi_configuration')->insert(['business_id' => 1, 'company_id' => 1, 'branch_id' => 1]);
        foreach (range(5, 22) as $branch) $this->db->table('tbl_soft_branch')->insert([
            'business_id' => 1, 'company_id' => 1, 'branch_id' => $branch, 'branch_active_status' => 1]);
        $this->db->schema()->table('tbl_acco_chart_account', function (Blueprint $t) {
            $t->text('chart_code')->nullable(); $t->text('chart_name')->nullable();
        });
        $this->db->table('tbl_acco_chart_account')->insert(['chart_account_id' => 999, 'business_id' => 1, 'company_id' => 9, 'chart_level' => 4]);
        $factory = \Mockery::mock(\Illuminate\Contracts\View\Factory::class);
        $factory->shouldReceive('make')->andReturnUsing(function ($name, $data) { return $data['data']; });
        Container::getInstance()->instance(\Illuminate\Contracts\View\Factory::class, $factory);
        $this->db->getConnection()->enableQueryLog();
        $data = (new \App\Http\Controllers\Setting\ConfigurationController())->create();
        $queries = collect($this->db->getConnection()->getQueryLog());
        $this->assertCount(5, $queries);
        $this->assertCount(1, $queries->filter(function ($q) { return strpos($q['query'], 'tbl_acco_chart_account') !== false; }));
        $this->assertCount(18, $data['branches']);
        $this->assertFalse($data['account_lookup']->has(999));
        $this->assertCount(4, $data['account_options']);
    }

    public function test_real_post_and_bulk_post_block_missing_vouchers_and_preserve_two_rows()
    {
        $controller = $this->storeController();
        $this->amounts([2]); // Existing document 100 has no voucher.
        $request = new \Illuminate\Http\Request(['stock_id' => 100]);
        $failed = $controller->post($request, 'stock-adjustment');
        $this->assertSame(422, $failed->getStatusCode());
        $this->assertEquals(0, $this->stock->fresh()->posted);
        $created = $controller->store($this->request(), 'stock-adjustment');
        $this->assertSame('success', $created->getData(true)['status']);
        $saved = TblInveStock::where('stock_id', '!=', 100)->first();
        $bulk = $controller->Posted(new \Illuminate\Http\Request(['data' => [$saved->stock_id, 100]]), 'stock-adjustment');
        $this->assertSame(422, $bulk->getStatusCode());
        $this->assertEquals(0, $saved->fresh()->posted);
        foreach ([1, 2] as $repeat) {
            $response = $controller->post(new \Illuminate\Http\Request(['stock_id' => $saved->stock_id]), 'stock-adjustment');
            $this->assertSame(200, $response->getStatusCode());
            $rows = $this->db->table('tbl_acco_voucher')->where('voucher_document_id', $saved->stock_id)->get();
            $this->assertCount(2, $rows);
            $this->assertEquals(1, $rows[0]->posted);
        }
    }

    private function request()
    {
        return \Illuminate\Http\Request::create('/', 'POST', ['new_branch_id' => 2, 'stock_menu_id' => 55,
            'stock_date' => '22-12-2026', 'store' => 4, 'rate_type' => 'cost_rate',
            'pd' => [['product_id' => 8, 'product_barcode_id' => 9, 'uom_id' => 1, 'pd_barcode' => 'B9',
                'pd_packing' => 5, 'stock_quantity' => 10, 'physical_quantity' => 12,
                'quantity' => 999, 'rate' => '1,000.000', 'amount' => 999, 'gross_amount' => 999]]]);
    }

    public function test_real_store_recalculates_amounts_and_edit_keeps_exactly_two_voucher_rows()
    {
        $controller = $this->storeController();
        $result = $controller->store($this->request(), 'stock-adjustment');
        $this->assertSame('success', $result->getData(true)['status'], json_encode($result->getData(true)));
        $saved = TblInveStock::where('stock_id', '!=', 100)->first();
        $this->assertEquals(2000, $saved->stock_total_amount);
        $this->assertEquals(2000, $saved->stock_total_net_amount);
        $this->assertEquals(2, $saved->stock_total_qty);
        $detail = $this->db->table('tbl_inve_stock_dtl')->where('stock_id', $saved->stock_id)->first();
        $this->assertEquals(2000, $detail->stock_dtl_amount);
        $this->assertEquals(10, $detail->stock_dtl_qty_base_unit);
        $this->assertEquals(2, $this->db->table('tbl_acco_voucher')->where('voucher_document_id', $saved->stock_id)->count());
        $request = $this->request(); $items = $request->pd;
        $items[0]['physical_quantity'] = 8; $request->merge(['pd' => $items]);
        $edited = $controller->store($request, 'stock-adjustment', $saved->stock_id);
        $this->assertSame('success', $edited->getData(true)['status'], json_encode($edited->getData(true)));
        $rows = $this->db->table('tbl_acco_voucher')->where('voucher_document_id', $saved->stock_id)->orderBy('voucher_sr_no')->get();
        $this->assertCount(2, $rows);
        $this->assertEquals(12, $rows[0]->chart_account_id);
        $this->assertEquals(2000, $rows[0]->voucher_debit);
        $this->assertEquals(-2000, $saved->fresh()->stock_total_amount);
        \Mockery::close();
    }

    public function test_real_store_rolls_back_stock_and_details_when_branch_accounts_are_missing()
    {
        $controller = $this->storeController();
        $this->db->table('tbl_defi_configuration_branches')->delete();
        $result = $controller->store($this->request(), 'stock-adjustment');
        $this->assertSame(422, $result->getStatusCode());
        $this->assertStringContainsString('Stock Adjustment Debit/Credit', $result->getData(true)['message']);
        $this->assertSame(1, $this->db->table('tbl_inve_stock')->count());
        $this->assertSame(0, $this->db->table('tbl_inve_stock_dtl')->count());
        $this->assertSame(0, $this->db->table('tbl_acco_voucher')->count());
        \Mockery::close();
    }

    public function test_failed_real_edit_restores_previous_details_totals_and_voucher()
    {
        $controller = $this->storeController();
        $created = $controller->store($this->request(), 'stock-adjustment');
        $this->assertSame('success', $created->getData(true)['status']);
        $saved = TblInveStock::where('stock_id', '!=', 100)->first();
        $before = $this->db->table('tbl_acco_voucher')->where('voucher_document_id', $saved->stock_id)->get();
        $this->db->table('tbl_defi_configuration_branches')->delete();
        $request = $this->request(); $items = $request->pd;
        $items[0]['physical_quantity'] = 8; $request->merge(['pd' => $items]);
        $result = $controller->store($request, 'stock-adjustment', $saved->stock_id);
        $this->assertSame(422, $result->getStatusCode());
        $this->assertEquals(2000, $saved->fresh()->stock_total_amount);
        $this->assertEquals(2000, $this->db->table('tbl_inve_stock_dtl')->where('stock_id', $saved->stock_id)->value('stock_dtl_amount'));
        $this->assertEquals($before, $this->db->table('tbl_acco_voucher')->where('voucher_document_id', $saved->stock_id)->get());
    }

    /** @dataProvider additionalStockTypes */
    public function test_opening_and_damage_real_save_edit_zero_and_status_sync($type, $codeType, $debitField, $creditField)
    {
        $controller = $this->storeController();
        $this->db->table('tbl_defi_configuration_branches')->update([$debitField => 21, $creditField => 22]);
        $request = $this->request(); $items = $request->pd;
        $items[0]['quantity'] = 3; $request->merge(['pd' => $items]);
        $response = $controller->store($request, $type);
        $this->assertSame('success', $response->getData(true)['status'], json_encode($response->getData(true)));
        $saved = TblInveStock::where('stock_code_type', $codeType)->first();
        $this->assertEquals(3000, $saved->stock_total_amount);
        $rows = $this->db->table('tbl_acco_voucher')->where('voucher_document_id', $saved->stock_id)->orderBy('voucher_sr_no')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(strtoupper($codeType), $rows[0]->voucher_type);
        $this->assertEquals(21, $rows[0]->chart_account_id);
        $this->assertEquals(22, $rows[1]->chart_account_id);
        $this->assertEquals(3000, $rows[0]->voucher_debit);
        $this->assertEquals(3000, $rows[1]->voucher_credit);
        $sync = new \ReflectionMethod(StockController::class, 'syncStockAccountingVoucherPosted');
        $sync->setAccessible(true);
        foreach ([1, 0, 2] as $status) {
            $saved->posted = $status; $sync->invoke($controller, $saved);
            $this->assertEquals($status, $this->db->table('tbl_acco_voucher')->where('voucher_document_id', $saved->stock_id)->value('posted'));
        }
        $items[0]['quantity'] = 2; $request->merge(['pd' => $items]);
        $edit = $controller->store($request, $type, $saved->stock_id);
        $this->assertSame('success', $edit->getData(true)['status']);
        $this->assertEquals(2, $this->db->table('tbl_acco_voucher')->where('voucher_document_id', $saved->stock_id)->count());
        $this->assertEquals(2000, $saved->fresh()->stock_total_amount);
        $items[0]['rate'] = 0; $request->merge(['pd' => $items]);
        $zero = $controller->store($request, $type, $saved->stock_id);
        $this->assertSame('success', $zero->getData(true)['status']);
        $this->assertEquals(0, $this->db->table('tbl_acco_voucher')->where('voucher_document_id', $saved->stock_id)->count());
        $this->assertNull($saved->fresh()->voucher_id);
    }

    /** @dataProvider additionalStockTypes */
    public function test_opening_and_damage_missing_own_accounts_roll_back($type, $codeType, $debitField, $creditField)
    {
        $controller = $this->storeController();
        $request = $this->request(); $items = $request->pd;
        $items[0]['quantity'] = 2; $request->merge(['pd' => $items]);
        $result = $controller->store($request, $type);
        $this->assertSame(422, $result->getStatusCode());
        $this->assertEquals(0, $this->db->table('tbl_inve_stock')->where('stock_code_type', $codeType)->count());
        $this->assertEquals(0, $this->db->table('tbl_inve_stock_dtl')->count());
        $this->assertEquals(0, $this->db->table('tbl_acco_voucher')->count());
    }

    public function additionalStockTypes(): array
    {
        return [
            ['opening-stock', 'os', 'stk_opening_debit_ac', 'stk_opening_credit_ac'],
            ['damaged-items', 'di', 'damage_item_debit_ac', 'damage_item_credit_ac'],
        ];
    }
}

/** Real save code with only external workflow coordination replaced for isolation. */
class StockAdjustmentStoreHarness extends StockController
{
    protected function guardUmDocumentAction($menuDtlId, $model, string $permSuffix, string $stateAction): void
    {
        if (!$model) throw new \RuntimeException('Document not found', 422);
    }
    protected function assertCanSaveWithStaging($request, $menuDtlId, $formId, $isNew = false, $model = null) {}
    protected function stagingShouldPersistFormChanges($request, $menuDtlId, $formId, $model = null): bool { return true; }
    protected function finalizeDocumentStaging($request, $menuDtlId, $formId, $model, $isNew, array $options = []): void
    {
        $model->posted = 0;
        $model->save();
        $options['sync_after_save']($model);
    }
    protected function documentFormStayRedirect(string $basePath, $formId): string { return $basePath.'/form/'.$formId; }
}
