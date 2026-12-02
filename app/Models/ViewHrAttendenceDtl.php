<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ViewHrAttendenceDtl extends Model
{
    protected $table = 'vw_hr_attendence_dtl';
    protected $primaryKey = 'id';

    protected static function primaryKeyName() {
        return (new static)->getKeyName();
    }
}

