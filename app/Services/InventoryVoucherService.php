<?php

namespace App\Services;

use App\Library\Utilities;
use App\Models\TblAccCoa;
use App\Models\TblDefiConfigBranches;
use App\Models\TblInveStockDtl;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryVoucherService
{
    public const STOCK_TYPES = [
        'sa' => ['stk_adjust_debit_ac', 'stk_adjust_credit_ac', 'Stock Adjustment'],
        'os' => ['stk_opening_debit_ac', 'stk_opening_credit_ac', 'Opening Stock'],
        'di' => ['damage_item_debit_ac', 'damage_item_credit_ac', 'Damaged Items'],
    ];
    /** Called inside the stock save transaction; workflow actions only sync status. */
    public function sync($stock): void
    {
        if (!isset(self::STOCK_TYPES[$stock->stock_code_type])) {
            return;
        }
        list($debitField, $creditField, $label) = self::STOCK_TYPES[$stock->stock_code_type];
        $scope = [
            ['business_id', $stock->business_id],
            ['company_id', $stock->company_id],
        ];
        $amount = round((float) TblInveStockDtl::where($scope)
            ->where('branch_id', $stock->branch_id)->where('stock_id', $stock->stock_id)
            ->sum('stock_dtl_amount'), 3);

        $stock->voucher_id = $this->syncDocument($stock, $amount, [
            'debit_field' => $debitField, 'credit_field' => $creditField, 'label' => $label,
            'id' => $stock->stock_id, 'code' => $stock->stock_code, 'date' => $stock->stock_date,
            'type' => strtoupper($stock->stock_code_type), 'user_id' => $stock->stock_user_id,
            'voucher_id' => $stock->voucher_id,
        ]);
        $stock->save();
    }

    /** The caller owns the transaction and any master-record voucher link. */
    public function syncDocument($stock, float $amount, array $context): ?string
    {
        $amount = round($amount, 3);
        $debitField = $context['debit_field'];
        $creditField = $context['credit_field'];
        $label = $context['label'];
        $scope = [['business_id', $stock->business_id], ['company_id', $stock->company_id]];

        $debitAccount = $creditAccount = null;
        if ($amount != 0.0) {
            $rows = TblDefiConfigBranches::where($scope)->where('acc_branch_id', $stock->branch_id)->get();
            // Prefer settings maintained by the document branch itself. Central
            // settings are usable only when all complete mappings agree.
            $ownRows = $rows->filter(function ($row) use ($stock) {
                return (string) $row->branch_id === (string) $stock->branch_id;
            });
            $candidates = $ownRows->isNotEmpty() ? $ownRows : $rows->filter(function ($row) use ($debitField, $creditField) {
                return !empty($row->{$debitField}) && !empty($row->{$creditField});
            });
            $pairs = $candidates->map(function ($row) use ($debitField, $creditField) {
                return [(string) $row->{$debitField}, (string) $row->{$creditField}];
            })->unique(function ($pair) { return implode(':', $pair); })->values();
            if ($pairs->count() !== 1 || empty($pairs[0][0]) || empty($pairs[0][1])) {
                throw ValidationException::withMessages(['stock_accounts' =>
                    'Configure one unambiguous '.$label.' Debit/Credit account pair for branch '.$stock->branch_id.'.']);
            }
            list($debitAccount, $creditAccount) = $pairs[0];
            if ($debitAccount === $creditAccount || TblAccCoa::where($scope)->where('chart_level', 4)
                ->whereIn('chart_account_id', [$debitAccount, $creditAccount])->count() !== 2) {
                throw ValidationException::withMessages(['stock_accounts' =>
                    $label.' requires two different valid Level-4 accounts for this company.']);
            }
            if ($amount < 0) {
                list($debitAccount, $creditAccount) = [$creditAccount, $debitAccount];
            }
        }

        // Replace only this document and voucher type, preserving unrelated rows.
        DB::table('tbl_acco_voucher')->where($scope)->where('branch_id', $stock->branch_id)
            ->where('voucher_document_id', $context['id'])->where('voucher_type', $context['type'])->delete();
        if ($amount == 0.0) {
            return null;
        }
        $voucherId = !empty($context['voucher_id']) ? $context['voucher_id'] : Utilities::uuid();
        $base = [
            'voucher_id' => $voucherId,
            'voucher_document_id' => $context['id'],
            'voucher_no' => $context['code'],
            'voucher_date' => $context['date'],
            'voucher_type' => $context['type'],
            'voucher_descrip' => $label.' against '.$context['code'],
            'business_id' => $stock->business_id,
            'company_id' => $stock->company_id,
            'branch_id' => $stock->branch_id,
            'voucher_user_id' => $context['user_id'],
            'posted' => (int) ($stock->posted ?? 0),
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
        foreach (['staging_apply', 'current_stg_id'] as $field) {
            if (array_key_exists($field, $stock->getAttributes())) {
                $base[$field] = $stock->{$field};
            }
        }
        DB::table('tbl_acco_voucher')->insert([
            array_merge($base, ['voucher_sr_no' => 1, 'chart_account_id' => $debitAccount,
                'voucher_debit' => abs($amount), 'voucher_credit' => 0]),
            array_merge($base, ['voucher_sr_no' => 2, 'chart_account_id' => $creditAccount,
                'voucher_debit' => 0, 'voucher_credit' => abs($amount)]),
        ]);
        return (string) $voucherId;
    }
}
