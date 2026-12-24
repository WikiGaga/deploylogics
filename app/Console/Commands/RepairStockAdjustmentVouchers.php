<?php

namespace App\Console\Commands;

use App\Models\TblInveStock;
use App\Services\StockAdjustmentVoucherRepair;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RepairStockAdjustmentVouchers extends Command
{
    protected $signature = 'inventory:repair-sa-vouchers {--business=1} {--company=1}
        {--stock=* : Explicit Stock IDs; defaults to the three reported missing vouchers}
        {--apply : Write repairs after reviewing dry-run output; default is read-only}';
    protected $description = 'Inspect missing SA vouchers, branch accounts and timestamps; repair only with --apply';

    public function handle()
    {
        $ids = $this->option('stock') ?: ['41107126082118', '92196126171132', '16924126231903'];
        foreach (array_merge($ids, [$this->option('business'), $this->option('company')]) as $id) {
            if (!ctype_digit((string) $id) || (float) $id <= 0) {
                $this->error('IDs must be positive integers.'); return 1;
            }
        }
        $this->info($this->option('apply') ? 'APPLY: explicit repair requested.' : 'DRY RUN: no database changes.');
        $failed = false;
        foreach (array_unique($ids) as $id) {
            try {
                $stock = TblInveStock::where('stock_id', $id)->where('stock_code_type', 'sa')
                    ->where('business_id', $this->option('business'))->where('company_id', $this->option('company'))->firstOrFail();
                $report = (new StockAdjustmentVoucherRepair())->run($stock, (bool) $this->option('apply'));
                $this->line(json_encode($report, JSON_UNESCAPED_SLASHES));
                if ($report['status'] === 'applied') Log::info('Explicit SA voucher repair', $report);
                if ($report['status'] === 'blocked') $failed = true;
            } catch (\Exception $e) {
                $failed = true;
                $this->error('Stock '.$id.': '.$e->getMessage());
            }
        }
        return $failed ? 1 : 0;
    }
}
