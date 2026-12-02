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

class EmployeeAttendanceDTLController extends Controller
{
    public static $page_title = 'Employee Attendance DTL';
    public static $redirect_url = 'Employee-Attendance-DTL';
    public static $menu_dtl_id = '366';

    /**
     * Find an attendance detail record and verify the authenticated user can access its business and branch.
     *
     * @return array{record: object|null, status: int, message: string|null}
     */
    private function findAuthorizedRecord($id, bool $withEmployee = false): array
    {
        $user = auth()->user();

        if ($withEmployee) {
            $record = DB::table('tbl_hr_attendence_dtl as dtl')
                ->leftJoin('tbl_payr_employee as emp', 'emp.employee_id', '=', 'dtl.emp_id')
                ->select(
                    'dtl.id',
                    'dtl.emp_id',
                    'dtl.attendance_date',
                    'dtl.attendance_time',
                    'dtl.attendance_type',
                    'dtl.type',
                    'dtl.business_id',
                    'dtl.branch_id',
                    'emp.employee_name'
                )
                ->where('dtl.id', $id)
                ->first();
        } else {
            $record = TblHrEmployeeAttendanceDTL::where('id', $id)->first();
        }

        if (!$record) {
            return ['record' => null, 'status' => 404, 'message' => 'Record not found.'];
        }

        if ($user && !empty($user->business_id) && !empty($record->business_id)
            && (string) $record->business_id !== (string) $user->business_id) {
            return ['record' => null, 'status' => 403, 'message' => 'Access denied for this business.'];
        }

        if ($user && !Utilities::documentBranchIsUserAccessible($record->branch_id, $user->id)) {
            return ['record' => null, 'status' => 403, 'message' => 'Access denied for this branch.'];
        }

        return ['record' => $record, 'status' => 200, 'message' => null];
    }

    /**
     * Delete an attendance detail row.
     */
    public function destroy($id)
    {
        $data = [];
        DB::beginTransaction();
        try {
            $lookup = $this->findAuthorizedRecord($id, false);
            if (!$lookup['record']) {
                DB::rollback();
                return $this->jsonErrorResponse($data, $lookup['message'] ?? 'Record not found or access denied.', 200);
            }
            $lookup['record']->delete();

            DB::commit();
            return $this->jsonSuccessResponse($data, trans('message.delete'), 200);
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
            $lookup = $this->findAuthorizedRecord($id, true);
            if (!$lookup['record']) {
                return response()->json([
                    'status' => 'error',
                    'message' => $lookup['message'] ?? 'Record not found.'
                ], $lookup['status']);
            }

            $record = $lookup['record'];
            if (!empty($record->attendance_time) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/', (string) $record->attendance_time, $m)) {
                $record->attendance_time = $m[0];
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
            $lookup = $this->findAuthorizedRecord($id, false);
            if (!$lookup['record']) {
                DB::rollback();
                return $this->jsonErrorResponse($data, $lookup['message'] ?? 'Record not found or access denied.', 200);
            }
            $record = $lookup['record'];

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
        } catch (QueryException $e) {
            DB::rollback();
            return $this->jsonErrorResponse($data, $e->getMessage(), 200);
        } catch (Exception $e) {
            DB::rollback();
            return $this->jsonErrorResponse($data, $e->getMessage(), 200);
        }
    }
}

