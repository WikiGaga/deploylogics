<?php
// Synthetic local render benchmark; no application bootstrap or database access.
require __DIR__.'/../vendor/autoload.php';
$path = 'resources/views/setting/configuration/form.blade.php';
$sources = ['before' => shell_exec('git show HEAD:'.$path), 'after' => file_get_contents(__DIR__.'/../'.$path)];
$compiler = new Illuminate\View\Compilers\BladeCompiler(new Illuminate\Filesystem\Filesystem(), sys_get_temp_dir());
$__env = new class { use Illuminate\View\Concerns\ManagesLoops; };
$accounts = collect(range(1, 1000))->map(function ($id) {
    return (object) ['chart_account_id' => $id, 'chart_code' => '6-01-'.$id, 'chart_name' => 'Account '.$id];
});
$data = ['branches' => collect(range(5, 22))->map(function ($id) { return ['branch_id' => $id, 'branch_name' => 'Branch '.$id]; }),
    'Chart_L4' => $accounts, 'inventory_accounts' => $accounts,
    'account_lookup' => $accounts->keyBy('chart_account_id'),
    'inventory_account_fields' => App\Models\TblDefiConfigBranches::INVENTORY_ACCOUNT_FIELDS,
    'branch_wise_acc' => collect(), 'branch_accounts_by_id' => collect()];
$data['account_options'] = $accounts->map(function ($a) { return ['id' => (string) $a->chart_account_id, 'text' => $a->chart_code.' - '.$a->chart_name]; })->values();
$fields = array_merge(['stock_transfer_income', 'stock_transfer_stock', 'stock_transfer_branch', 'stock_transfer_cash',
    'stock_transfer_vat', 'stock_transfer_discount', 'store_receive_stock', 'stock_receive_cash', 'stock_receive_branch',
    'stock_receive_vat', 'stock_receive_discount'], array_keys($data['inventory_account_fields']));
$data['branch_wise_acc'] = collect(range(5, 22))->map(function ($branch) use ($fields) {
    return (object) array_merge(array_fill_keys($fields, 100), ['acc_branch_id' => $branch]);
});
foreach ($sources as $benchmarkLabel => $source) {
    if (in_array('--controller-only', $argv)) continue;
    $start = strpos($source, '@for($i=0;count($data[\'branches\'])');
    preg_match('/@endfor\b/', $source, $match, PREG_OFFSET_CAPTURE, $start);
    $end = $match[0][1] + strlen('@endfor');
    $fragment = substr($source, $start, $end - $start);
    $times = [];
    for ($run = 0; $run < 5; $run++) {
        $time = microtime(true);
        $compiled = $compiler->compileString($fragment);
        ob_start(); eval('?>'.$compiled); $html = ob_get_clean();
        $times[] = (microtime(true) - $time) * 1000;
    }
    sort($times);
    if (strpos($html, '@php') !== false || strpos($html, '@if') !== false) throw new RuntimeException('Uncompiled Blade directive');
    printf("%s: rows=18 accounts=1000 options=%d bytes=%d compile+render_median_ms=%.2f\n",
        $benchmarkLabel, substr_count($html, '<option'), strlen($html), $times[2]);
    if (in_array('--html', $argv)) {
        $script = "$('.kt-acc-select2').select2();";
        if ($benchmarkLabel === 'after') {
            $jsStart = strpos($source, 'var accountOptions =');
            $script = substr($source, $jsStart, strpos($source, '@endpermission', $jsStart) - $jsStart);
            $script = str_replace("@json(\$data['account_options'])", json_encode($data['account_options']), $script);
        }
        $bundle = 'file:///'.str_replace('\\', '/', realpath(__DIR__.'/../public/assets/plugins/global/plugins.bundle.js'));
        $checks = <<<'JS'
var initialMs = performance.now() - begin;
var selects = $('.kt-acc-select2');
var initialCount = $('.select2-hidden-accessible').length;
var saved = selects.map(function(){return $(this).val();}).get();
var first = selects.first();
var openTime = performance.now();
first.trigger('mousedown');
var instance = first.data('select2');
if (!instance) throw Error('Select failed to initialize');
instance.dataAdapter.query({term: 'Account 999', page: 1}, function(result) {
    if (!result.results.some(function(r){return r.id === '999';})) throw Error('Search failed');
    instance.trigger('select', {data: {id: '999', text: 'Account 999'}});
    if (first.val() !== '999') throw Error('Selection failed');
    instance.close();
    first.val('').trigger('change');
    if (first.val() && first.val() !== '0') throw Error('Clear failed');
    if (selects.eq(1).val() !== saved[1]) throw Error('Untouched selection lost');
    document.getElementById('result').textContent = JSON.stringify({initialMs: initialMs,
        initialWidgets: initialCount, searchSelectClearMs: performance.now()-openTime,
        selectedBefore: saved[1], controls: selects.length, result: 'PASS'});
});
JS;
        $fixture = '<!doctype html><html><head><meta charset="utf-8"></head><body><pre id="result">pending</pre><form><table>'.$html.'</table></form><script>window.fixtureErrors=[];window.onerror=function(m){fixtureErrors.push(m);};</script><script src="'.$bundle.'"></script><script>try { var begin=performance.now();'.$script.$checks.' } catch(e) {document.getElementById("result").textContent="FAIL: "+e.message+" "+JSON.stringify(window.fixtureErrors);}</script></body></html>';
        file_put_contents(sys_get_temp_dir().'/configuration-'.$benchmarkLabel.'.html', $fixture);
    }
}

// Isolated controller measurements with SQLite fixtures and a view-factory stub.
// No ERP boot, credentials, Oracle connection or full-page/layout middleware.
$app = new Illuminate\Container\Container();
Illuminate\Container\Container::setInstance($app);
Illuminate\Support\Facades\Facade::setFacadeApplication($app);
$db = new Illuminate\Database\Capsule\Manager($app);
$db->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
$db->setAsGlobal(); $db->bootEloquent();
$app->instance('db', $db->getDatabaseManager());
$app->instance(Illuminate\Contracts\Auth\Factory::class, new class {
    public function user() { return (object) ['business_id' => 1, 'company_id' => 1, 'branch_id' => 19]; }
});
$view = Mockery::mock(Illuminate\Contracts\View\Factory::class);
$view->shouldReceive('make')->andReturnUsing(function ($name, $values) { return $values; });
$app->instance(Illuminate\Contracts\View\Factory::class, $view);
foreach (['tbl_defi_configuration', 'tbl_defi_shortcut_keys', 'tbl_defi_configuration_branches', 'tbl_soft_branch', 'tbl_acco_chart_account'] as $table) {
    $db->schema()->create($table, function ($t) {
        foreach (['business_id', 'company_id', 'branch_id', 'acc_branch_id', 'branch_active_status', 'chart_level', 'chart_account_id'] as $field) $t->integer($field)->nullable();
        $t->text('chart_code')->nullable(); $t->text('chart_name')->nullable();
    });
}
$db->table('tbl_defi_configuration')->insert(['business_id' => 1, 'company_id' => 1, 'branch_id' => 19]);
foreach (range(5, 22) as $branch) {
    $db->table('tbl_soft_branch')->insert(['business_id' => 1, 'company_id' => 1, 'branch_id' => $branch, 'branch_active_status' => 1]);
    $db->table('tbl_defi_configuration_branches')->insert(['business_id' => 1, 'company_id' => 1, 'branch_id' => 19, 'acc_branch_id' => $branch]);
}
foreach ($accounts as $account) $db->table('tbl_acco_chart_account')->insert(array_merge((array) $account, ['business_id' => 1, 'company_id' => 1, 'chart_level' => 4]));
$original = shell_exec('git show HEAD:app/Http/Controllers/Setting/ConfigurationController.php');
$original = str_replace('class ConfigurationController extends', 'class ConfigurationBeforeBenchmarkController extends', $original);
eval(substr($original, strpos($original, '<?php') + 5));
foreach (['before' => App\Http\Controllers\Setting\ConfigurationBeforeBenchmarkController::class,
    'after' => App\Http\Controllers\Setting\ConfigurationController::class] as $name => $class) {
    $times = [];
    for ($run = 0; $run < 5; $run++) {
        $db->getConnection()->flushQueryLog(); $db->getConnection()->enableQueryLog();
        $time = microtime(true); (new $class())->create(); $times[] = (microtime(true) - $time) * 1000;
    }
    sort($times);
    printf("%s controller: queries=%d median_ms=%.2f (SQLite fixture, excludes Blade/layout)\n", $name, count($db->getConnection()->getQueryLog()), $times[2]);
}
Mockery::close();
