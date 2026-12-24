<?php

namespace App\Services;

use App\Models\TblDefiConfigBranches;
use App\Models\TblInveStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Explicit operator tool only; never invoked by normal save/post workflows. */
class StockAdjustmentVoucherRepair
{
    public function inspect($stock): array
    {
        $service = new InventoryVoucherService();
        $amount = $service->amount($stock);
        $config = TblDefiConfigBranches::where('business_id', $stock->business_id)
            ->where('company_id', $stock->company_id)->where('branch_id', $stock->branch_id)
            ->where('acc_branch_id', $stock->branch_id)->first();
        $report = ['stock_id' => $stock->stock_id, 'code' => $stock->stock_code,
            'branch_id' => $stock->branch_id, 'posted' => $stock->posted, 'amount' => $amount,
            'stock_created_at' => (string) $stock->created_at, 'stock_updated_at' => (string) $stock->updated_at,
            'configuration_id' => $config ? $config->configuration_branches_id : null,
            'configuration_created_at' => $config ? (string) $config->created_at : null,
            'configuration_updated_at' => $config ? (string) $config->updated_at : null,
            'status' => 'blocked'];
        if ($stock->stock_code_type !== 'sa' || (int) $stock->posted === 2) {
            $report['reason'] = 'Only non-cancelled Stock Adjustments are supported.';
        } elseif ($service->voucherRows($stock)->exists() || !empty($stock->voucher_id)) {
            $report['reason'] = 'Voucher rows or master link already exist; no replacement permitted.';
        } elseif ($amount == 0) {
            $report['status'] = 'zero';
            $report['reason'] = 'Zero net adjustment needs no voucher.';
        } elseif (isset($stock->stock_total_amount) && round((float) $stock->stock_total_amount, 3) !== $amount) {
            $report['reason'] = 'Header/detail amounts disagree; review the document first.';
        } else {
            try {
                list($dr, $cr) = $service->resolveAccounts($stock, 'stk_adjust_debit_ac', 'stk_adjust_credit_ac', 'Stock Adjustment');
                if ($amount < 0) list($dr, $cr) = [$cr, $dr];
                $report['debit_account'] = $dr;
                $report['credit_account'] = $cr;
                $report['entry_amount'] = abs($amount);
                $report['status'] = 'ready';
            } catch (ValidationException $e) {
                $report['reason'] = implode(' ', collect($e->errors())->flatten()->all());
            }
        }
        return $report;
    }

    public function run($stock, bool $apply = false): array
    {
        if (!$apply) return $this->inspect($stock); // No INSERT, UPDATE, DELETE or sequence calls.
        return DB::transaction(function () use ($stock) {
            $locked = TblInveStock::where('stock_id', $stock->stock_id)
                ->where('business_id', $stock->business_id)->where('company_id', $stock->company_id)
                ->where('branch_id', $stock->branch_id)->lockForUpdate()->firstOrFail();
            $report = $this->inspect($locked);
            if ($report['status'] !== 'ready') return $report;
            (new InventoryVoucherService())->sync($locked);
            (new InventoryVoucherService())->assertAdjustmentVoucherComplete($locked);
            $report['status'] = 'applied';
            $report['voucher_id'] = $locked->voucher_id;
            return $report;
        });
    }
}
