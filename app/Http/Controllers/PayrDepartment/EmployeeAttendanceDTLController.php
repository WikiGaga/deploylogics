<?php

namespace App\Http\Controllers\PayrDepartment;

use App\Http\Controllers\Controller;
use App\Library\AttendancePersistence;
use App\Library\Utilities;
use App\Models\TblHrEmployeeAttendanceDTL;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class EmployeeAttendanceDTLController extends Controller
{
    public static $page_title = 'Employee Attendance DTL';
    public static $redirect_url = 'Employee-Attendance-DTL';
    public static $menu_dtl_id = '366';

    /**
     * Delete an attendance detail row.
     */
    public function destroy($id)
    {
        $data = [];
        DB::beginTransaction();
        try {
            $user = auth()->user();
            $query = TblHrEmployeeAttendanceDTL::where('id', $id);
            if ($user && $user->business_id) {
                $query->where('business_id', $user->business_id);
            }
            if ($user && $user->branch_id) {
                $query->where('branch_id', $user->branch_id);
            }
            $record = $query->firstOrFail();
            $record->delete();

            DB::commit();
            return $this->jsonSuccessResponse($data, trans('message.delete'), 200);
        } catch (ModelNotFoundException $e) {
            DB::rollback();
            return $this->jsonErrorResponse($data, 'Record not found or access denied.', 200);
        } catch (QueryException $e) {
            DB::rollback();
            return $this->jsonErrorResponse($data, $e->getMessage(), 200);
        } catch (Exception $e) {
            DB::rollback();
            return $this->jsonErrorResponse($data, $e->getMessage(), 200);
        }
    }

    /**
     * Get attendance detail row data for editing in modal.
     */
    public function editModal($id)
    {
        try {
            $user = auth()->user();
            $query = DB::table('tbl_hr_attendence_dtl as dtl')
                ->leftJoin('tbl_payr_employee as emp', 'emp.employee_id', '=', 'dtl.emp_id')
                ->select(
                    'dtl.id',
                    'dtl.emp_id',
                    'dtl.attendance_date',
                    'dtl.attendance_time',
                    'dtl.attendance_type',
                    'dtl.type',
                    'emp.employee_name'
                )
                ->where('dtl.id', $id);

            if ($user && $user->business_id) {
                $query->where('dtl.business_id', $user->business_id);
            }
            if ($user && $user->branch_id) {
                $query->where('dtl.branch_id', $user->branch_id);
            }

            $record = $query->first();
            if (!$record) {
                return response()->json(['status' => 'error', 'message' => 'Record not found.'], 404);
            }

            return response()->json([
                'status' => 'success',
                'data' => $record
            ]);
        } catch (Exception $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Update attendance detail row via Ajax.
     */
    public function updateRecord(Request $request, $id)
    {
        $data = [];
        $request->validate([
            'attendance_time' => 'required',
            'type'            => 'required|string|max:50',
        ]);

        DB::beginTransaction();
        try {
            $user = auth()->user();
            $query = TblHrEmployeeAttendanceDTL::where('id', $id);
            if ($user && $user->business_id) {
                $query->where('business_id', $user->business_id);
            }
            if ($user && $user->branch_id) {
                $query->where('branch_id', $user->branch_id);
            }
            $record = $query->firstOrFail();

            $rawTime = trim((string) $request->input('attendance_time'));
            $parsedTimestamp = strtotime($rawTime);
            if (!$parsedTimestamp) {
                return $this->jsonErrorResponse($data, 'Invalid attendance time format.', 200);
            }

            $formattedTime = date('Y-m-d H:i:s', $parsedTimestamp);
            $formattedDate = date('Y-m-d', $parsedTimestamp);

            $record->attendance_time = $formattedTime;
            $record->attendance_date = $formattedDate;
            $record->type = trim((string) $request->input('type'));

            if ($request->has('attendance_type') && $request->filled('attendance_type')) {
                $record->attendance_type = trim((string) $request->input('attendance_type'));
            }

            $record->updated_at = now();
            $record->save();

            DB::commit();
            return $this->jsonSuccessResponse($data, trans('message.update'), 200);
        } catch (ModelNotFoundException $e) {
            DB::rollback();
            return $this->jsonErrorResponse($data, 'Record not found or access denied.', 200);
        } catch (QueryException $e) {
            DB::rollback();
            return $this->jsonErrorResponse($data, $e->getMessage(), 200);
        } catch (Exception $e) {
            DB::rollback();
            return $this->jsonErrorResponse($data, $e->getMessage(), 200);
        }
    }
}

