<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TblHrEmployeeAttendanceDTL extends Model
{
    protected $table = 'tbl_hr_attendence_dtl';
    protected $primaryKey = 'id';



    protected static function primaryKeyName() {
        return (new static)->getKeyName();
    }
}
