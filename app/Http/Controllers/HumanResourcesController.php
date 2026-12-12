<?php
namespace App\Http\Controllers;

use App\Models\AttendanceEntry;
use App\Models\Company;
use App\Models\Employee;
use App\Models\LeaveApplication;
use App\Models\LeaveType;
use App\Support\CompanyAuthorizer;
use App\Support\CompanyDepartmentCatalog;
use App\Support\CompanyRoleService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HumanResourcesController extends Controller
{
    public function index(Request $request, string $section = 'people')
    {
        CompanyAuthorizer::requirePermission($request, 'hr.view');
        $section = in_array($section, ['people', 'leave', 'attendance'], true) ? $section : 'people';
        $showPeople = $section === 'people';
        $showLeave = $section === 'leave';
        $showAttendance = $section === 'attendance';
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $branchId = CompanyAuthorizer::activeBranchId($request);
        $departments = CompanyDepartmentCatalog::all();
        $roles = CompanyRoleService::definitions((int) $companyId);

        // Employee records and login memberships are separate. Resolve the
        // current company role for every selectable login so HR can link an
        // employee profile without accidentally granting system permissions.
        $roleNames = collect(CompanyRoleService::definitions((int) $companyId))
            ->pluck('name', 'code')
            ->all();

        $companyUsers = $showPeople ? DB::table('company_user')
            ->join('users', 'users.id', '=', 'company_user.user_id')
            ->where('company_user.company_id', $companyId)
            ->where('company_user.is_active', true)
            ->when($branchId !== null, fn ($q) => $q->where('company_user.branch_id', $branchId))
            ->select('users.id', 'users.name', 'users.email', 'company_user.role_code')
            ->orderBy('users.name')
            ->get()
            ->map(function ($user) use ($roleNames) {
                $user->role_name = $roleNames[$user->role_code] ?? ucwords(str_replace('_', ' ', $user->role_code));
                return $user;
            }) : collect();

        $employeeQuery = Employee::where('company_id', $companyId)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->orderBy('last_name');
        $employees = $showPeople ? $employeeQuery->paginate(20) : $employeeQuery
            ->select(['id', 'employee_number', 'first_name', 'last_name', 'branch_id', 'user_id', 'status'])->get();

        $activeMembershipRoles = $showPeople ? DB::table('company_user')
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->pluck('role_code', 'user_id') : collect();

        $employeeAccessRoleNames = $activeMembershipRoles
            ->mapWithKeys(fn ($roleCode, $userId) => [
                $userId => $roleNames[$roleCode] ?? ucwords(str_replace('_', ' ', $roleCode)),
            ])
            ->all();

        $canManageUserAccess = CompanyAuthorizer::hasPermission($request, 'users.manage')
            && CompanyAuthorizer::hasPermission($request, 'roles.manage');

        return view('hr.index', [
            'employees' => $employees,
            'employeeAccessRoleNames' => $employeeAccessRoleNames,
            'canManageUserAccess' => $canManageUserAccess,
            'leaveTypes' => $showLeave ? LeaveType::where('company_id', $companyId)->where('is_active', true)->orderBy('name')->get() : collect(),
            'leaveApplications' => $showLeave ? LeaveApplication::with(['employee', 'leaveType'])
                ->where('company_id', $companyId)
                ->when($branchId !== null, fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('branch_id', $branchId)))
                ->latest()->limit(30)->get() : collect(),
            'attendance' => $showAttendance ? AttendanceEntry::with('employee')->where('company_id', $companyId)
                ->when($branchId !== null, fn ($q) => $q->whereHas('employee', fn ($e) => $e->where('branch_id', $branchId)))
                ->whereDate('work_date', today())->latest()->get() : collect(),
            'company' => Company::findOrFail($companyId),
            'companyUsers' => $companyUsers,
            'departments' => $departments,
            'departmentRoles' => $roles,
            'section' => $section,
            'showPeople' => $showPeople,
            'showLeave' => $showLeave,
            'showAttendance' => $showAttendance,
            'canViewPeople' => CompanyAuthorizer::hasPermission($request, 'hr.people.view'),
            'canViewLeave' => CompanyAuthorizer::hasPermission($request, 'hr.leave.view'),
            'canViewAttendance' => CompanyAuthorizer::hasPermission($request, 'hr.attendance.view'),
            'canCreateEmployee' => CompanyAuthorizer::hasPermission($request, 'crud.hr.people.create'),
            'canUpdateEmployee' => CompanyAuthorizer::hasPermission($request, 'crud.hr.people.update'),
            'canDeleteEmployee' => CompanyAuthorizer::hasPermission($request, 'crud.hr.people.delete'),
            'canCreateLeave' => CompanyAuthorizer::hasPermission($request, 'crud.hr.leave.create'),
            'canManageLeaveTypes' => CompanyAuthorizer::hasPermission($request, 'crud.hr.leave.create'),
            'canDecideLeave' => CompanyAuthorizer::hasPermission($request, 'hr.leave.approve') && CompanyAuthorizer::hasPermission($request, 'crud.hr.leave.update'),
            'canRecordAttendance' => CompanyAuthorizer::hasPermission($request, 'crud.hr.attendance.create'),
            'canManageCompanySuper' => CompanyAuthorizer::hasPermission($request, 'company.settings.manage'),
        ]);
    }

    public function storeEmployee(Request $request)
    {
        CompanyAuthorizer::requirePermission($request, 'hr.manage');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $branchId = CompanyAuthorizer::activeBranchId($request);

        $data = $request->validate([
            'employee_number' => ['required', 'string', 'max:50', Rule::unique('employees')->where(fn ($q) => $q->where('company_id', $companyId))],
            'first_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:50',
            'user_id' => [
                'nullable', 'integer',
                Rule::exists('company_user', 'user_id')->where(fn ($q) => $q->where('company_id', $companyId)
                    ->where('is_active', true)->when($branchId !== null, fn ($b) => $b->where('branch_id', $branchId))),
                Rule::unique('employees', 'user_id')->where(fn ($q) => $q->where('company_id', $companyId)),
            ],
            'branch_id' => $branchId !== null
                ? ['nullable']
                : ['nullable', 'integer', Rule::exists('branches', 'id')->where(fn ($q) => $q->where('company_id', $companyId)->where('is_active', true))],
            'department_code' => ['required', 'string', Rule::in(array_keys(CompanyDepartmentCatalog::all()))],
            'company_role_code' => ['required', 'string', Rule::in(CompanyRoleService::roleCodes((int) $companyId))],
            'job_title' => 'nullable|string|max:120',
            'employment_type' => 'nullable|string|max:40',
            'hire_date' => 'nullable|date',
            'base_salary' => 'required|numeric|min:0',
            'pay_frequency' => 'required|in:weekly,fortnightly,monthly',
            'tax_residency' => 'required|in:resident,non_resident',
            'employment_declaration_received' => 'sometimes|boolean',
            'annual_dependant_tax_credit' => 'nullable|numeric|min:0|max:1050',
            'superannuation_opt_in' => 'sometimes|boolean',
            'superannuation_exempt' => 'sometimes|boolean',
            'superannuation_exempt_reason' => 'nullable|string|max:255',
            'superannuation_fund' => 'nullable|string|max:120',
            'superannuation_member_number' => 'nullable|string|max:100',
        ]);

        $departmentCode = (string) $data['department_code'];
        $roleCode = (string) $data['company_role_code'];
        if (!CompanyDepartmentCatalog::roleBelongsToDepartment((int) $companyId, $roleCode, $departmentCode)) {
            throw ValidationException::withMessages(['company_role_code' => 'Choose a role that belongs to the selected department.']);
        }

        $actorMembership = $request->user()->companies()->where('companies.id', $companyId)->wherePivot('is_active', true)->first();
        $actorRoleCode = (string) ($actorMembership?->pivot?->role_code ?? '');
        if ($actorRoleCode === '' || !CompanyRoleService::canDelegateRole((int) $companyId, $actorRoleCode, $roleCode)) {
            abort(403, 'Your company role cannot assign the selected employee role. Ask a Company Owner or Administrator to delegate it.');
        }

        if ($branchId !== null) {
            $data['branch_id'] = $branchId;
        }
        $data['company_id'] = $companyId;
        $data['department'] = CompanyDepartmentCatalog::label($departmentCode);
        $data['department_code'] = $departmentCode;
        $data['company_role_code'] = $roleCode;
        $data['currency'] = 'PGK';
        $data['status'] = 'active';
        $data['user_id'] = $data['user_id'] ?? null;
        $data['employment_declaration_received'] = $request->boolean('employment_declaration_received');
        $data['annual_dependant_tax_credit'] = $data['annual_dependant_tax_credit'] ?? 0;
        $data['superannuation_opt_in'] = $request->boolean('superannuation_opt_in');
        $data['superannuation_exempt'] = $request->boolean('superannuation_exempt');

        DB::transaction(function () use ($data, $companyId, $roleCode): void {
            if (!empty($data['user_id'])) {
                $membership = DB::table('company_user')
                    ->where('company_id', $companyId)
                    ->where('user_id', $data['user_id'])
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();
                abort_unless($membership, 422, 'The selected login is no longer an active member of this company.');
                DB::table('company_user')->where('company_id', $companyId)->where('user_id', $data['user_id'])
                    ->update(['role_code' => $roleCode, 'updated_at' => now()]);
            }
            Employee::create($data);
        }, 3);

        return back()->with('status', 'Employee record created.');
    }

    public function updateEmployee(Request $request, int $employee)
    {
        CompanyAuthorizer::requirePermission($request, 'hr.manage');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $branchId = CompanyAuthorizer::activeBranchId($request);

        $record = Employee::where('company_id', $companyId)
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->findOrFail($employee);

        $data = $request->validate([
            'employee_number' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('employees')->where(fn ($q) => $q->where('company_id', $companyId))->ignore($record->id)],
            'first_name' => 'sometimes|required|string|max:100',
            'last_name' => 'sometimes|required|string|max:100',
            'email' => 'sometimes|nullable|email|max:255',
            'phone' => 'sometimes|nullable|string|max:50',
            'department_code' => ['sometimes', 'required', 'string', Rule::in(array_keys(CompanyDepartmentCatalog::all()))],
            'company_role_code' => ['sometimes', 'required', 'string', Rule::in(CompanyRoleService::roleCodes((int) $companyId))],
            'job_title' => 'sometimes|nullable|string|max:120',
            'employment_type' => 'sometimes|nullable|string|max:40',
            'hire_date' => 'sometimes|nullable|date',
            'base_salary' => 'sometimes|required|numeric|min:0',
            'pay_frequency' => 'sometimes|required|in:weekly,fortnightly,monthly',
            'tax_residency' => 'sometimes|required|in:resident,non_resident',
            'employment_declaration_received' => 'sometimes|boolean',
            'annual_dependant_tax_credit' => 'sometimes|nullable|numeric|min:0|max:1050',
            'superannuation_opt_in' => 'sometimes|boolean',
            'superannuation_exempt' => 'sometimes|boolean',
            'superannuation_exempt_reason' => 'sometimes|nullable|string|max:255',
            'superannuation_fund' => 'sometimes|nullable|string|max:120',
            'superannuation_member_number' => 'sometimes|nullable|string|max:100',
        ]);

        foreach (['employment_declaration_received', 'superannuation_opt_in', 'superannuation_exempt'] as $booleanField) {
            if ($request->has($booleanField)) $data[$booleanField] = $request->boolean($booleanField);
        }

        $departmentCode = (string) ($data['department_code'] ?? $record->department_code ?? CompanyDepartmentCatalog::normaliseLegacy($record->department));
        $roleCode = (string) ($data['company_role_code'] ?? $record->company_role_code ?? '');
        if ($departmentCode === '' || $roleCode === '' || !CompanyDepartmentCatalog::roleBelongsToDepartment((int) $companyId, $roleCode, $departmentCode)) {
            throw ValidationException::withMessages(['company_role_code' => 'Choose an employee role that belongs to the selected department.']);
        }
        $actorMembership = $request->user()->companies()->where('companies.id', $companyId)->wherePivot('is_active', true)->first();
        $actorRoleCode = (string) ($actorMembership?->pivot?->role_code ?? '');
        if ($actorRoleCode === '' || !CompanyRoleService::canDelegateRole((int) $companyId, $actorRoleCode, $roleCode)) {
            abort(403, 'Your company role cannot assign the selected employee role.');
        }
        $data['department_code'] = $departmentCode;
        $data['company_role_code'] = $roleCode;
        $data['department'] = CompanyDepartmentCatalog::label($departmentCode);

        DB::transaction(function () use ($companyId, $branchId, $employee, $data, $record, $roleCode): void {
            $locked = Employee::where('company_id', $companyId)
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->lockForUpdate()
                ->findOrFail($employee);
            if ($locked->user_id) {
                $membership = DB::table('company_user')->where('company_id', $companyId)
                    ->where('user_id', $locked->user_id)->where('is_active', true)->lockForUpdate()->first();
                abort_unless($membership, 409, 'The linked company login is no longer active.');
                DB::table('company_user')->where('company_id', $companyId)->where('user_id', $locked->user_id)
                    ->update(['role_code' => $roleCode, 'updated_at' => now()]);
            }
            $locked->fill($data);
            $locked->save();
        }, 3);

        return back()->with('status', 'Employee record updated.');
    }

    /**
     * Employee records are deactivated, not physically deleted, so payroll,
     * audit and historical references remain intact.
     */
    public function deactivateEmployee(Request $request, int $employee)
    {
        CompanyAuthorizer::requirePermission($request, 'hr.manage');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $branchId = CompanyAuthorizer::activeBranchId($request);

        DB::transaction(function () use ($companyId, $branchId, $employee): void {
            $record = Employee::where('company_id', $companyId)
                ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
                ->lockForUpdate()
                ->findOrFail($employee);
            abort_unless($record->status === 'active', 409, 'Only active employee records can be deactivated.');
            $record->status = 'inactive';
            $record->termination_date = now()->toDateString();
            $record->save();
        }, 3);

        return back()->with('status', 'Employee record deactivated. Historical payroll and audit references were retained.');
    }

    public function setVoluntarySuperParticipation(Request $request)
    {
        CompanyAuthorizer::requirePermission($request, 'company.settings.manage');
        CompanyAuthorizer::requireCompanyWideAccess($request);
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        Company::whereKey($companyId)->update([
            'superannuation_voluntary_participant' => $request->boolean('superannuation_voluntary_participant'),
        ]);

        return back()->with('status', 'Company voluntary superannuation participation setting updated.');
    }

    public function storeLeaveType(Request $request)
    {
        CompanyAuthorizer::requirePermission($request, 'hr.manage');
        CompanyAuthorizer::requireCompanyWideAccess($request);
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('leave_types')->where(fn ($q) => $q->where('company_id', $companyId))],
            'name' => 'required|string|max:100',
            'annual_entitlement' => 'required|numeric|min:0|max:366',
            'is_paid' => 'sometimes|boolean',
        ]);
        $data['company_id'] = $companyId;
        $data['is_paid'] = $request->boolean('is_paid');
        LeaveType::create($data);

        return back()->with('status', 'Leave type created.');
    }

    public function storeLeave(Request $request)
    {
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $membership = $request->user()->companies()
            ->where('companies.id', $companyId)->wherePivot('is_active', true)->first();
        abort_unless($membership, 403, 'Active company membership is required.');
        $isEmployee = $membership->pivot->role_code === 'employee';

        CompanyAuthorizer::requirePermission($request, $isEmployee ? 'hr.leave.submit' : 'hr.manage');
        $branchId = CompanyAuthorizer::activeBranchId($request);

        $data = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')
                ->where(fn ($q) => $q->where('company_id', $companyId)
                    ->when($branchId !== null, fn ($b) => $b->where('branch_id', $branchId)))],
            'leave_type_id' => ['required', 'integer', Rule::exists('leave_types', 'id')
                ->where(fn ($q) => $q->where('company_id', $companyId)->where('is_active', true))],
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'days' => 'required|numeric|min:0.5|max:366',
            'reason' => 'nullable|string|max:2000',
        ]);

        DB::transaction(function () use ($request, $companyId, $branchId, $data, $isEmployee) {
            $employee = Employee::where('company_id', $companyId)->lockForUpdate()->findOrFail($data['employee_id']);
            abort_unless($employee->status === 'active', 422, 'Leave can only be submitted for an active employee.');

            if ($isEmployee) {
                abort_unless((int) $employee->user_id === (int) $request->user()->id, 403,
                    'Employees may only submit leave for their own linked employee record.');
            }
            if ($branchId !== null) {
                abort_unless((int) $employee->branch_id === $branchId, 404);
            }
            if ($employee->hire_date && $data['start_date'] < $employee->hire_date->toDateString()) {
                throw ValidationException::withMessages(['start_date' => 'Leave cannot begin before the employee hire date.']);
            }
            if ($employee->termination_date && $data['end_date'] > $employee->termination_date->toDateString()) {
                throw ValidationException::withMessages(['end_date' => 'Leave cannot extend beyond the employee termination date.']);
            }

            $calendarDays = Carbon::parse($data['start_date'])->diffInDays(Carbon::parse($data['end_date'])) + 1;
            if ((float) $data['days'] > $calendarDays) {
                throw ValidationException::withMessages(['days' => 'Leave days cannot exceed the selected calendar date range.']);
            }

            $overlap = LeaveApplication::where('company_id', $companyId)
                ->where('employee_id', $employee->id)
                ->whereIn('status', ['pending', 'approved'])
                ->whereDate('start_date', '<=', $data['end_date'])
                ->whereDate('end_date', '>=', $data['start_date'])
                ->exists();
            if ($overlap) {
                throw ValidationException::withMessages(['start_date' => 'This employee already has pending or approved leave overlapping the selected dates.']);
            }

            LeaveApplication::create($data + [
                'company_id' => $companyId,
                'created_by' => $request->user()->id,
            ]);
        }, 3);

        return back()->with('status', 'Leave application submitted for review.');
    }

    public function decideLeave(Request $request, LeaveApplication $leave)
    {
        CompanyAuthorizer::requirePermission($request, 'hr.manage');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $branchId = CompanyAuthorizer::activeBranchId($request);
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'decision_note' => 'nullable|string|max:1000',
        ]);

        DB::transaction(function () use ($request, $companyId, $branchId, $leave, $data) {
            $record = LeaveApplication::where('company_id', $companyId)->lockForUpdate()->findOrFail($leave->id);
            $employee = Employee::where('company_id', $companyId)->lockForUpdate()->findOrFail($record->employee_id);
            if ($branchId !== null) {
                abort_unless((int) $employee->branch_id === $branchId, 404);
            }

            abort_unless($record->status === 'pending', 422, 'Only pending leave applications can be decided.');
            abort_if((int) $record->created_by === (int) $request->user()->id, 403, 'The applicant cannot approve their own leave.');

            if ($data['decision'] === 'approved') {
                $overlap = LeaveApplication::where('company_id', $companyId)
                    ->where('employee_id', $record->employee_id)
                    ->where('id', '!=', $record->id)
                    ->where('status', 'approved')
                    ->whereDate('start_date', '<=', $record->end_date)
                    ->whereDate('end_date', '>=', $record->start_date)
                    ->exists();
                abort_if($overlap, 422, 'Another approved leave application overlaps these dates.');
            }

            $record->update([
                'status' => $data['decision'],
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'decision_note' => $data['decision_note'] ?? null,
            ]);
        }, 3);

        return back()->with('status', 'Leave application ' . $data['decision'] . '.');
    }

    public function storeAttendance(Request $request)
    {
        CompanyAuthorizer::requirePermission($request, 'hr.manage');
        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $branchId = CompanyAuthorizer::activeBranchId($request);
        $data = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')
                ->where(fn ($q) => $q->where('company_id', $companyId)
                    ->when($branchId !== null, fn ($b) => $b->where('branch_id', $branchId)))],
            'work_date' => 'required|date',
            'clock_in' => 'nullable|date_format:H:i',
            'clock_out' => 'nullable|date_format:H:i',
            'hours' => 'required|numeric|min:0|max:24',
            'notes' => 'nullable|string|max:1000',
        ]);

        DB::transaction(function () use ($data, $companyId, $branchId, $request) {
            $employee = Employee::where('company_id', $companyId)->lockForUpdate()->findOrFail($data['employee_id']);
            abort_unless($employee->status === 'active', 422, 'Attendance can only be recorded for an active employee.');
            if ($branchId !== null) {
                abort_unless((int) $employee->branch_id === $branchId, 404);
            }
            if ($employee->hire_date && $data['work_date'] < $employee->hire_date->toDateString()) {
                throw ValidationException::withMessages(['work_date' => 'Attendance cannot be recorded before the employee hire date.']);
            }
            if ($employee->termination_date && $data['work_date'] > $employee->termination_date->toDateString()) {
                throw ValidationException::withMessages(['work_date' => 'Attendance cannot be recorded after the employee termination date.']);
            }

            AttendanceEntry::updateOrCreate(
                ['employee_id' => $employee->id, 'work_date' => $data['work_date']],
                $data + ['company_id' => $companyId, 'recorded_by' => $request->user()->id]
            );
        }, 3);

        return back()->with('status', 'Attendance entry saved.');
    }
}
