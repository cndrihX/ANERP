<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\User;
use App\Services\CompanyNotificationService;
use App\Support\CompanyAuthorizer;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ApprovalController extends Controller
{
    private function companyId(Request $request): int
    {
        return CompanyAuthorizer::activeCompanyId($request);
    }

    private function jsonArray(mixed $value): array
    {
        return is_array($value) ? $value : (json_decode((string) $value, true) ?: []);
    }

    private function canReview(Request $request, object $row): bool
    {
        $companyId = $this->companyId($request);
        $membership = $request->user()->companies()
            ->where('companies.id', $companyId)->wherePivot('is_active', true)->first();
        $role = (string) ($membership?->pivot?->role_code ?? '');
        if ($role === '' || (int) $row->initiator_user_id === (int) $request->user()->id) return false;

        $allowedRoles = $this->jsonArray($row->approver_role_codes);
        return (in_array($role, ['owner', 'admin'], true)
                || (in_array($role, $allowedRoles, true)
                    && CompanyAuthorizer::hasPermission($request, 'approval.manage.' . $row->module_key)));
    }

    private function row(Request $request, int $id, bool $lock = false): object
    {
        $query = DB::table('approval_requests')
            ->where('company_id', $this->companyId($request))
            ->where('id', $id);
        if ($lock) $query->lockForUpdate();
        $row = $query->first();
        abort_unless($row, 404);
        return $row;
    }

    public function index(Request $request)
    {
        $companyId = $this->companyId($request);
        $rows = DB::table('approval_requests')
            ->leftJoin('users as initiator', 'initiator.id', '=', 'approval_requests.initiator_user_id')
            ->leftJoin('users as reviewer', 'reviewer.id', '=', 'approval_requests.reviewed_by')
            ->where('approval_requests.company_id', $companyId)
            ->orderByDesc('approval_requests.created_at')
            ->limit(200)
            ->select([
                'approval_requests.*',
                DB::raw('COALESCE(initiator.name, approval_requests.initiator_name) AS initiator_display_name'),
                DB::raw('COALESCE(initiator.email, approval_requests.initiator_email) AS initiator_display_email'),
                'reviewer.name as reviewer_name',
            ])->get();

        $visible = $rows->filter(function (object $row) use ($request): bool {
            return (int) $row->initiator_user_id === (int) $request->user()->id || $this->canReview($request, $row);
        })->values();

        return view('approvals.index', [
            'requests' => $visible,
            'company' => $request->attributes->get('activeCompany'),
        ]);
    }

    public function show(Request $request, int $approval)
    {
        $row = $this->row($request, $approval);
        abort_unless((int) $row->initiator_user_id === (int) $request->user()->id || $this->canReview($request, $row), 403);
        $payload = [];
        try {
            $payload = json_decode(Crypt::decryptString((string) $row->payload_encrypted), true, 64, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            report($exception);
        }

        return view('approvals.show', [
            'approval' => $row,
            'payload' => is_array($payload) ? $payload : [],
            'canReview' => $this->canReview($request, $row) && in_array($row->status, ['pending', 'execution_failed'], true),
            'canReverse' => (bool) $row->reversal_available && $row->status === 'approved' && ($this->canReview($request, $row) || in_array($this->currentRole($request), ['owner', 'admin'], true)),
            'company' => $request->attributes->get('activeCompany'),
        ]);
    }

    private function employeeSnapshot(object $row, array $payload, ?string $targetId): array
    {
        if ($row->module_key !== 'hr' || $row->submodule_key !== 'people') return [$targetId, null, null];
        if (!$targetId && $row->action_key === 'create' && !empty($payload['employee_number'])) {
            $employee = Employee::where('company_id', $row->company_id)
                ->where('employee_number', $payload['employee_number'])->first();
            $targetId = $employee ? (string) $employee->id : null;
            return [$targetId, null, $employee?->getAttributes()];
        }
        if (!$targetId) return [null, null, null];

        $employee = Employee::where('company_id', $row->company_id)->whereKey($targetId)->first();
        return [$targetId, $employee?->getAttributes(), $employee?->getAttributes()];
    }

    private function captureEmployeeBefore(object $row, ?string $targetId): ?array
    {
        if ($row->module_key !== 'hr' || $row->submodule_key !== 'people' || !$targetId) return null;
        $employee = Employee::where('company_id', $row->company_id)->whereKey($targetId)->first();
        return $employee?->getAttributes();
    }

    private function captureEmployeeAfter(object $row, array $payload, ?string $targetId): array
    {
        if ($row->module_key !== 'hr' || $row->submodule_key !== 'people') return [$targetId, null];
        if (!$targetId && $row->action_key === 'create' && !empty($payload['employee_number'])) {
            $employee = Employee::where('company_id', $row->company_id)
                ->where('employee_number', $payload['employee_number'])->first();
            $targetId = $employee ? (string) $employee->id : null;
            return [$targetId, $employee?->getAttributes()];
        }
        $employee = $targetId
            ? Employee::where('company_id', $row->company_id)->whereKey($targetId)->first()
            : null;
        return [$targetId, $employee?->getAttributes()];
    }

    public function approve(Request $request, int $approval, CompanyNotificationService $notifications)
    {
        $note = $request->validate(['decision_note' => ['nullable', 'string', 'max:2000']]);
        $row = $this->row($request, $approval);
        abort_unless($this->canReview($request, $row), 403, 'Your role cannot approve this department or you cannot approve your own request.');
        $reviewer = $request->user();
        $approvalResult = null;

        try {
            DB::transaction(function () use ($request, $approval, $reviewer, $note, &$approvalResult): void {
                $row = $this->row($request, $approval, true);
                abort_unless(in_array($row->status, ['pending', 'execution_failed'], true), 409, 'This request is no longer awaiting approval.');
                abort_unless($this->canReview($request, $row), 403, 'Your role cannot approve this request.');

                $payload = json_decode(Crypt::decryptString((string) $row->payload_encrypted), true, 64, JSON_THROW_ON_ERROR);
                abort_unless(is_array($payload), 422, 'The stored approval request payload is invalid.');
                $targetId = $row->target_id ? (string) $row->target_id : null;
                $before = $this->captureEmployeeBefore($row, $targetId);
                $actor = User::query()->findOrFail($row->initiator_user_id);
                $fields = $payload;
                $fields['_token'] = $request->session()->token();

                $uri = (string) $row->request_uri;
                $method = strtoupper((string) $row->request_method);
                $replay = Request::create($uri, $method, $fields, $request->cookies->all(), [], $request->server->all());
                $replay->setLaravelSession($request->session());
                $replay->attributes->set('approval_replay', true);
                $replay->setUserResolver(static fn () => $actor);
                $replay->headers->set('Accept', 'application/json');
                $replay->headers->set('X-Requested-With', 'XMLHttpRequest');

                $guard = Auth::guard();
                $originalUser = $guard->user();
                $originalRequest = $request;
                $guard->setUser($actor);
                if (method_exists($guard, 'setRequest')) $guard->setRequest($replay);

                try {
                    $kernel = app(HttpKernel::class);
                    $response = $kernel->handle($replay);
                } finally {
                    $guard->setUser($originalUser);
                    if (method_exists($guard, 'setRequest')) $guard->setRequest($originalRequest);
                    app()->instance('request', $originalRequest);
                }

                if ($response->getStatusCode() >= 400) {
                    throw new \RuntimeException('Approved action did not execute successfully. HTTP ' . $response->getStatusCode() . ': ' . substr((string) $response->getContent(), 0, 1500));
                }

                [$targetId, $after] = $this->captureEmployeeAfter($row, $payload, $targetId);
                $reversible = $row->module_key === 'hr' && $row->submodule_key === 'people' && $after !== null;
                DB::table('approval_requests')->where('id', $row->id)->update([
                    'status' => 'approved',
                    'reviewed_by' => $reviewer->id,
                    'decision_note' => $note['decision_note'] ?? null,
                    'target_id' => $targetId,
                    'before_snapshot_encrypted' => $before === null ? null : Crypt::encryptString(json_encode($before, JSON_THROW_ON_ERROR)),
                    'after_snapshot_encrypted' => $after === null ? null : Crypt::encryptString(json_encode($after, JSON_THROW_ON_ERROR)),
                    'reversal_available' => $reversible,
                    'approved_at' => now(),
                    'executed_at' => now(),
                    'execution_error' => null,
                    'updated_at' => now(),
                ]);

                DB::table('audit_events')->insert([
                    'company_id' => $row->company_id,
                    'user_id' => $reviewer->id,
                    'event' => 'APPROVAL REQUEST APPROVED AND EXECUTED',
                    'auditable_type' => 'approval_requests',
                    'auditable_id' => $row->id,
                    'module_key' => $row->module_key,
                    'submodule_key' => $row->submodule_key,
                    'action_key' => 'approve',
                    'outcome' => 'completed',
                    'http_method' => 'POST',
                    'route_name' => 'approvals.approve',
                    'actor_role_code' => $this->currentRole($request),
                    'ip_address' => $request->ip(),
                    'created_at' => now(),
                ]);
                $approvalResult = ['id' => (int) $row->id, 'target_id' => $targetId];
            }, 1);
        } catch (Throwable $exception) {
            report($exception);
            DB::table('approval_requests')->where('company_id', $this->companyId($request))->where('id', $approval)->update([
                'status' => 'execution_failed',
                'reviewed_by' => null,
                'execution_error' => mb_substr($exception->getMessage(), 0, 4000),
                'updated_at' => now(),
            ]);
            DB::table('audit_events')->insert([
                'company_id' => $this->companyId($request),
                'user_id' => $reviewer->id,
                'event' => 'APPROVAL EXECUTION FAILED',
                'auditable_type' => 'approval_requests',
                'auditable_id' => $approval,
                'module_key' => $row->module_key,
                'submodule_key' => $row->submodule_key,
                'action_key' => 'approve',
                'outcome' => 'failed',
                'http_method' => 'POST',
                'route_name' => 'approvals.approve',
                'actor_role_code' => $this->currentRole($request),
                'ip_address' => $request->ip(),
                'after_data' => json_encode(['error' => mb_substr($exception->getMessage(), 0, 1500)]),
                'created_at' => now(),
            ]);
            return back()->withErrors(['approval' => 'The operation failed and was rolled back. Review the error and retry only after correcting the cause.']);
        }

        $notifications->notifyUser(
            $this->companyId($request),
            (int) $row->initiator_user_id,
            (string) User::whereKey($row->initiator_user_id)->value('email'),
            'approval_approved',
            'Your request was approved',
            'Your ' . $row->module_key . ' / ' . $row->submodule_key . ' ' . $row->action_key . ' request was approved and executed.',
            ['approval_request_id' => $approvalResult['id'], 'url' => route('approvals.show', $approvalResult['id'])]
        );

        return redirect()->route('approvals.show', $approval)->with('status', 'Approved and executed successfully.');
    }

    public function reject(Request $request, int $approval, CompanyNotificationService $notifications)
    {
        $note = $request->validate(['decision_note' => ['nullable', 'string', 'max:2000']]);
        $row = $this->row($request, $approval);
        abort_unless($this->canReview($request, $row), 403);
        abort_unless(in_array($row->status, ['pending', 'execution_failed'], true), 409);

        DB::transaction(function () use ($request, $row, $note): void {
            DB::table('approval_requests')->where('id', $row->id)->update([
                'status' => 'rejected',
                'reviewed_by' => $request->user()->id,
                'decision_note' => $note['decision_note'] ?? null,
                'updated_at' => now(),
            ]);
            DB::table('audit_events')->insert([
                'company_id' => $row->company_id,
                'user_id' => $request->user()->id,
                'event' => 'APPROVAL REQUEST REJECTED',
                'auditable_type' => 'approval_requests',
                'auditable_id' => $row->id,
                'module_key' => $row->module_key,
                'submodule_key' => $row->submodule_key,
                'action_key' => 'reject',
                'outcome' => 'rejected',
                'http_method' => 'POST',
                'route_name' => 'approvals.reject',
                'actor_role_code' => $this->currentRole($request),
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        });

        $user = User::find($row->initiator_user_id);
        if ($user) $notifications->notifyUser($row->company_id, $user->id, $user->email, 'approval_rejected',
            'Your request was rejected',
            'Your ' . $row->module_key . ' / ' . $row->submodule_key . ' ' . $row->action_key . ' request was rejected. ' . ($note['decision_note'] ?? ''),
            ['approval_request_id' => $approval, 'url' => route('approvals.show', $approval)]);

        return redirect()->route('approvals.show', $approval)->with('status', 'Request rejected. No business data was changed.');
    }

    public function cancel(Request $request, int $approval)
    {
        $row = $this->row($request, $approval);
        abort_unless((int) $row->initiator_user_id === (int) $request->user()->id, 403);
        abort_unless($row->status === 'pending', 409);
        DB::table('approval_requests')->where('id', $row->id)->update([
            'status' => 'cancelled', 'updated_at' => now(),
        ]);
        return redirect()->route('approvals.show', $approval)->with('status', 'Pending request cancelled.');
    }

    public function reverse(Request $request, int $approval)
    {
        $row = $this->row($request, $approval);
        abort_unless($row->status === 'approved' && $row->reversal_available, 409,
            'This operation does not have a supported automatic reversal. Use the relevant compensating workflow for that module.');
        abort_unless($row->module_key === 'hr' && $row->submodule_key === 'people', 409);
        abort_unless($this->canReview($request, $row) || in_array($this->currentRole($request), ['owner', 'admin'], true), 403);
        $before = $row->before_snapshot_encrypted
            ? json_decode(Crypt::decryptString($row->before_snapshot_encrypted), true, 64, JSON_THROW_ON_ERROR)
            : null;
        $after = $row->after_snapshot_encrypted
            ? json_decode(Crypt::decryptString($row->after_snapshot_encrypted), true, 64, JSON_THROW_ON_ERROR)
            : null;
        abort_unless(is_array($after) && !empty($row->target_id), 409, 'The employee snapshot required for reversal is unavailable.');

        DB::transaction(function () use ($request, $row, $before, $after): void {
            $current = DB::table('employees')->where('company_id', $row->company_id)->where('id', $row->target_id)->lockForUpdate()->first();
            abort_unless($current, 404, 'The employee record no longer exists.');
            abort_unless((string) $current->updated_at === (string) ($after['updated_at'] ?? ''), 409,
                'This employee record changed again after approval. A safe automatic reversal is no longer possible.');

            if ($before === null) {
                DB::table('employees')->where('company_id', $row->company_id)->where('id', $row->target_id)->update([
                    'status' => 'inactive',
                    'termination_date' => now()->toDateString(),
                    'updated_at' => now(),
                ]);
            } else {
                $restore = array_diff_key($before, array_flip(['id', 'company_id', 'created_at', 'updated_at']));
                $restore['updated_at'] = now();
                DB::table('employees')->where('company_id', $row->company_id)->where('id', $row->target_id)->update($restore);
            }

            DB::table('approval_requests')->where('id', $row->id)->update([
                'status' => 'reversed',
                'reversed_by' => $request->user()->id,
                'reversed_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('audit_events')->insert([
                'company_id' => $row->company_id,
                'user_id' => $request->user()->id,
                'event' => 'APPROVED EMPLOYEE CHANGE REVERSED',
                'auditable_type' => 'approval_requests',
                'auditable_id' => $row->id,
                'module_key' => 'hr',
                'submodule_key' => 'people',
                'action_key' => 'reverse',
                'outcome' => 'completed',
                'http_method' => 'POST',
                'route_name' => 'approvals.reverse',
                'actor_role_code' => $this->currentRole($request),
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Employee record change reversed. The original approved transaction remains visible in Audit history.');
    }

    private function currentRole(Request $request): string
    {
        $membership = $request->user()->companies()
            ->where('companies.id', $this->companyId($request))
            ->wherePivot('is_active', true)->first();
        return (string) ($membership?->pivot?->role_code ?? '');
    }
}
