<?php

namespace App\Services;

/** Backwards-compatible entry point for Stock Adjustment callers. */
class StockAdjustmentVoucherService extends InventoryVoucherService
{
    public function sync($stock): void
    {
        if ($stock->stock_code_type === 'sa') {
            parent::sync($stock);
        }
    }
}
