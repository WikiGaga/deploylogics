<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TblDefiConfigBranches extends Model
{
    protected $table = 'tbl_defi_configuration_branches';
    protected $primaryKey = 'configuration_branches_id';

    public const INVENTORY_ACCOUNT_FIELDS = [
        'stk_adjust_debit_ac' => 'Stock Adjustment Debit A/C',
        'stk_adjust_credit_ac' => 'Stock Adjustment Credit A/C',
        'stk_opening_debit_ac' => 'Stock Opening Debit A/C',
        'stk_opening_credit_ac' => 'Stock Opening Credit A/C',
        'damage_item_debit_ac' => 'Damage Item Debit A/C',
        'damage_item_credit_ac' => 'Damage Item Credit A/C',
        'prod_cons_debit_ac' => 'Production & Consumption Debit A/C',
        'prod_cons_credit_ac' => 'Production & Consumption Credit A/C',
        'recipe_debit_ac' => 'Recipe Debit A/C',
        'recipe_credit_ac' => 'Recipe Credit A/C',
    ];


    protected static function primaryKeyName() {
        return (new static)->getKeyName();
    }
}
