<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\User;
use App\Services\CompanyNotificationService;
use App\Support\CompanyAuthorizer;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

        // Reassigned approvals are visible to the role but actionable only
        // by the named replacement. Staged workflows can carry a separate
        // assignee for each stage; this check also applies to Owner/Admin.
        $stageRoles = $this->jsonArray($row->approval_stage_role_codes ?? null);
        $stageIndex = max(0, (int) ($row->approval_stage_index ?? 0));
        if ($stageRoles !== []) {
            $stageAssignees = $this->jsonArray($row->approval_stage_assignee_user_ids ?? null);
            $assignedReviewerId = (int) ($stageAssignees[(string) $stageIndex] ?? $stageAssignees[$stageIndex] ?? 0);
        } else {
            $assignedReviewerId = (int) ($row->assigned_reviewer_user_id ?? 0);
        }
        if ($assignedReviewerId > 0 && $assignedReviewerId !== (int) $request->user()->id) return false;

        // Every configured stage requires a different person, even when the
        // same role is deliberately repeated in the stage list.
        $approvalHistory = $this->jsonArray($row->approval_history ?? null);
        foreach ($approvalHistory as $entry) {
            if ((int) ($entry['reviewer_user_id'] ?? 0) === (int) $request->user()->id) return false;
        }

        // Ordered-stage policies are strict: even Owner/Admin cannot bypass a
        // configured approver in the queue. Add an administrator as a stage
        // explicitly when that is the intended control design.
        if ($stageRoles !== []) {
            $requiredRole = $stageRoles[$stageIndex] ?? null;
            return is_string($requiredRole)
                && CompanyAuthorizer::hasRole($request, $requiredRole)
                && CompanyAuthorizer::hasPermission($request, 'approval.manage.' . $row->module_key);
        }

        if (in_array($role, ['owner', 'admin'], true)) return true;

        $allowedRoles = $this->jsonArray($row->approver_role_codes);
        return CompanyAuthorizer::hasAnyRole($request, $allowedRoles)
            && CompanyAuthorizer::hasPermission($request, 'approval.manage.' . $row->module_key);
    }

    private function canView(Request $request, object $row): bool
    {
        if ((int) $row->initiator_user_id === (int) $request->user()->id) return true;

        $role = $this->currentRole($request);
        if (in_array($role, ['owner', 'admin'], true)) return true;

        $stageRoles = $this->jsonArray($row->approval_stage_role_codes ?? null);
        return ($stageRoles !== [] && CompanyAuthorizer::hasAnyRole($request, $stageRoles)
                && CompanyAuthorizer::hasPermission($request, 'approval.manage.' . $row->module_key))
            || $this->canReview($request, $row);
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

    /**
     * Rehydrate encrypted attachment metadata into temporary UploadedFile
     * objects for the original controller's validation and storage logic.
     *
     * @param list<string> $temporaryPaths
     */
    private function restoreStagedFiles(array $metadata, array &$temporaryPaths): array
    {
        $walk = function (mixed $value) use (&$walk, &$temporaryPaths): mixed {
            if (is_array($value) && isset($value['__anerp_staged_file'])) {
                $filename = (string) $value['__anerp_staged_file'];
                abort_unless(preg_match('/^[a-f0-9-]{36}\\.enc$/', $filename) === 1, 422,
                    'An approval attachment reference is invalid.');

                $root = storage_path('app/private/approval-staging');
                $path = $root . DIRECTORY_SEPARATOR . $filename;
                abort_unless(!is_link($root) && is_file($path) && !is_link($path) && is_readable($path), 422,
                    'An approval attachment is no longer available. Ask the submitter to create a new request.');

                $encrypted = file_get_contents($path);
                abort_unless(is_string($encrypted), 422, 'An approval attachment could not be read.');
                $contents = Crypt::decryptString($encrypted);

                $temporaryPath = tempnam(sys_get_temp_dir(), 'anerp-approval-');
                if ($temporaryPath === false || file_put_contents($temporaryPath, $contents, LOCK_EX) === false) {
                    if (is_string($temporaryPath) && is_file($temporaryPath)) @unlink($temporaryPath);
                    throw new \RuntimeException('Unable to prepare an approval attachment for execution.');
                }
                @chmod($temporaryPath, 0600);
                $temporaryPaths[] = $temporaryPath;

                $originalName = basename(str_replace('\\', '/', (string) ($value['original_name'] ?? 'attachment')));
                $mimeType = (string) ($value['mime_type'] ?? 'application/octet-stream');

                return new UploadedFile($temporaryPath, $originalName, $mimeType, UPLOAD_ERR_OK, true);
            }

            if (is_array($value)) {
                $result = [];
                foreach ($value as $key => $child) {
                    $result[$key] = $walk($child);
                }
                return $result;
            }

            return null;
        };

        return $walk($metadata) ?? [];
    }

    private function deleteTemporaryFiles(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_string($path) && is_file($path) && !is_link($path)) {
                @unlink($path);
            }
        }
    }

    private function deleteStagedAttachments(array $metadata): void
    {
        $walk = function (mixed $value) use (&$walk): void {
            if (!is_array($value)) return;

            if (isset($value['__anerp_staged_file'])) {
                $filename = (string) $value['__anerp_staged_file'];
                if (preg_match('/^[a-f0-9-]{36}\\.enc$/', $filename) !== 1) return;
                $root = storage_path('app/private/approval-staging');
                $path = $root . DIRECTORY_SEPARATOR . $filename;
                if (!is_link($root) && is_file($path) && !is_link($path)) @unlink($path);
                return;
            }

            foreach ($value as $child) $walk($child);
        };

        $walk($metadata);
    }

    private function attachmentList(array $metadata): array
    {
        $items = [];
        $walk = function (mixed $value) use (&$walk, &$items): void {
            if (!is_array($value)) return;
            if (isset($value['__anerp_staged_file'])) {
                $items[] = [
                    'staged_file' => (string) $value['__anerp_staged_file'],
                    'name' => (string) ($value['original_name'] ?? 'attachment'),
                    'mime_type' => (string) ($value['mime_type'] ?? 'application/octet-stream'),
                    'size' => (int) ($value['size'] ?? 0),
                ];
                return;
            }
            foreach ($value as $child) $walk($child);
        };

        $walk($metadata);
        return $items;
    }

    private function findStagedAttachment(array $metadata, string $filename): ?array
    {
        foreach ($metadata as $value) {
            if (!is_array($value)) continue;
            if (($value['__anerp_staged_file'] ?? null) === $filename) return $value;
            $nested = $this->findStagedAttachment($value, $filename);
            if ($nested !== null) return $nested;
        }
        return null;
    }

    public function downloadAttachment(Request $request, int $approval, string $filename)
    {
        $row = $this->row($request, $approval);
        abort_unless(
            $this->canView($request, $row),
            403
        );
        abort_unless(in_array($row->status, ['pending', 'execution_failed'], true), 404);
        abort_unless(preg_match('/^[a-f0-9-]{36}\\.enc$/', $filename) === 1, 404);

        $metadata = $this->findStagedAttachment($this->jsonArray($row->attachments ?? null), $filename);
        abort_unless($metadata !== null, 404);

        $root = storage_path('app/private/approval-staging');
        $path = $root . DIRECTORY_SEPARATOR . $filename;
        abort_unless(!is_link($root) && is_file($path) && !is_link($path) && is_readable($path), 404);

        $encrypted = file_get_contents($path);
        abort_unless(is_string($encrypted), 404);
        $contents = Crypt::decryptString($encrypted);
        $downloadName = basename((string) ($metadata['original_name'] ?? 'attachment'));
        $mimeType = (string) ($metadata['mime_type'] ?? 'application/octet-stream');

        return response()->streamDownload(
            static function () use ($contents): void { echo $contents; },
            $downloadName,
            [
                'Content-Type' => $mimeType,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]
        );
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
            return $this->canView($request, $row);
        })->values();

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'module' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', 'in:pending,approved,rejected,cancelled,execution_failed,reversed'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        if (!empty($filters['q'])) {
            $term = mb_strtolower(trim($filters['q']));
            $visible = $visible->filter(function (object $row) use ($term): bool {
                return str_contains(mb_strtolower(implode(' ', [
                    (string) ($row->initiator_display_name ?? ''),
                    (string) ($row->initiator_display_email ?? ''),
                    (string) ($row->initiator_role_code ?? ''),
                    (string) ($row->module_key ?? ''),
                    (string) ($row->submodule_key ?? ''),
                    (string) ($row->action_key ?? ''),
                    (string) ($row->decision_note ?? ''),
                ])), $term);
            });
        }
        if (!empty($filters['module'])) $visible = $visible->where('module_key', $filters['module']);
        if (!empty($filters['status'])) $visible = $visible->where('status', $filters['status']);
        if (!empty($filters['from'])) $visible = $visible->filter(fn (object $row): bool => substr((string) $row->created_at, 0, 10) >= $filters['from']);
        if (!empty($filters['to'])) $visible = $visible->filter(fn (object $row): bool => substr((string) $row->created_at, 0, 10) <= $filters['to']);

        return view('approvals.index', [
            'requests' => $visible->values(),
            'company' => $request->attributes->get('activeCompany'),
            'filters' => $filters,
        ]);
    }

    public function show(Request $request, int $approval)
    {
        $row = $this->row($request, $approval);
        abort_unless($this->canView($request, $row), 403);
        $payload = [];
        try {
            $payload = json_decode(Crypt::decryptString((string) $row->payload_encrypted), true, 64, JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            report($exception);
        }

        return view('approvals.show', [
            'approval' => $row,
            'payload' => is_array($payload) ? $payload : [],
            'attachments' => $this->attachmentList($this->jsonArray($row->attachments ?? null)),
            'canReview' => $this->canReview($request, $row) && in_array($row->status, ['pending', 'execution_failed'], true),
            'canReverse' => (bool) $row->reversal_available && $row->status === 'approved' && ($this->canReview($request, $row) || in_array($this->currentRole($request), ['owner', 'admin'], true)),
            'approvalStages' => $this->jsonArray($row->approval_stage_role_codes ?? null),
            'approvalStageIndex' => (int) ($row->approval_stage_index ?? 0),
            'approvalHistory' => $this->jsonArray($row->approval_history ?? null),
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

    /**
     * Only inventory master-data updates are eligible for generic automatic
     * reversal. Financial postings, stock movements, payroll and document
     * workflows must use their domain-specific compensating transactions.
     */
    private function guardedInventoryUpdateSnapshot(object $row, int $actorId, $startedAt): ?array
    {
        if ($row->module_key !== 'inventory'
            || $row->action_key !== 'update'
            || !in_array($row->submodule_key, ['products', 'warehouses'], true)) {
            return null;
        }

        $query = DB::table('audit_events')
            ->where('company_id', $row->company_id)
            ->where('user_id', $actorId)
            ->where('module_key', 'inventory')
            ->where('submodule_key', $row->submodule_key)
            ->where('action_key', 'update')
            ->where('outcome', 'completed')
            ->where('created_at', '>=', $startedAt);
        if (!empty($row->route_name)) $query->where('route_name', $row->route_name);

        $event = $query->orderByDesc('id')->first(['id', 'before_data', 'after_data']);
        if (!$event) return null;

        $beforeData = $this->jsonArray($event->before_data ?? null);
        $afterData = $this->jsonArray($event->after_data ?? null);
        $metadata = $afterData['record_snapshot_metadata'] ?? [];
        $afterRecords = $afterData['record_snapshots'] ?? [];
        if (!is_array($metadata) || !is_array($afterRecords) || count($metadata) !== 1) return null;

        $key = (string) array_key_first($metadata);
        $meta = $metadata[$key] ?? null;
        $before = $beforeData[$key] ?? null;
        $after = $afterRecords[$key] ?? null;
        if (!is_array($meta) || !is_array($before) || !is_array($after)) return null;

        $allowedTable = $row->submodule_key === 'products' ? 'products' : 'warehouses';
        if (($meta['table'] ?? null) !== $allowedTable
            || (int) ($meta['company_id'] ?? 0) !== (int) $row->company_id
            || empty($meta['id'])
            || empty($before['updated_at'])
            || empty($after['updated_at'])) {
            return null;
        }

        foreach ([$before, $after] as $snapshot) {
            foreach ($snapshot as $value) {
                if (is_string($value) && in_array($value, ['[REDACTED]', '[MAX_DEPTH]', '[OBJECT]', '[UNSUPPORTED]', '[UNAVAILABLE]'], true)) {
                    return null;
                }
            }
        }

        return [
            'target_id' => (string) $meta['id'],
            'before' => [
                'strategy' => 'guarded_inventory_update',
                'table' => $allowedTable,
                'company_id' => (int) $row->company_id,
                'id' => (int) $meta['id'],
                'attributes' => $before,
            ],
            'after' => [
                'strategy' => 'guarded_inventory_update',
                'table' => $allowedTable,
                'company_id' => (int) $row->company_id,
                'id' => (int) $meta['id'],
                'attributes' => $after,
            ],
        ];
    }

    private function reverseGuardedInventoryUpdate(Request $request, object $row, array $before, array $after): void
    {
        $table = (string) ($after['table'] ?? '');
        abort_unless(in_array($table, ['products', 'warehouses'], true)
            && $table === (string) ($before['table'] ?? '')
            && (int) ($after['company_id'] ?? 0) === (int) $row->company_id
            && (int) ($before['company_id'] ?? 0) === (int) $row->company_id
            && (int) ($after['id'] ?? 0) > 0
            && (int) ($after['id'] ?? 0) === (int) ($before['id'] ?? 0), 409,
            'The stored inventory reversal snapshot is invalid.');

        $beforeAttributes = $before['attributes'] ?? null;
        $afterAttributes = $after['attributes'] ?? null;
        abort_unless(is_array($beforeAttributes) && is_array($afterAttributes), 409,
            'The inventory reversal snapshots are incomplete.');

        DB::transaction(function () use ($request, $row, $table, $beforeAttributes, $afterAttributes, $after): void {
            $current = DB::table($table)
                ->where('company_id', $row->company_id)
                ->where('id', $after['id'])
                ->lockForUpdate()
                ->first();
            abort_unless($current, 404, 'The inventory master record no longer exists.');

            $currentAttributes = (array) $current;
            foreach ($afterAttributes as $column => $expected) {
                if (!array_key_exists($column, $currentAttributes)) continue;
                $actual = $currentAttributes[$column];
                abort_unless($actual === $expected || (string) $actual === (string) $expected, 409,
                    'This inventory master record changed after approval. A safe automatic reversal is no longer possible.');
            }

            $restore = array_diff_key($beforeAttributes, array_flip(['id', 'company_id', 'created_at', 'updated_at']));
            abort_unless($restore !== [], 409, 'The original field values required for reversal are unavailable.');
            foreach ($restore as $column => $value) {
                abort_unless(Schema::hasColumn($table, $column), 409, 'The inventory reversal references a column that no longer exists.');
                abort_unless(!(is_string($value) && in_array($value, ['[REDACTED]', '[MAX_DEPTH]', '[OBJECT]', '[UNSUPPORTED]'], true)), 409,
                    'A redacted field prevents a complete and safe reversal.');
            }
            $restore['updated_at'] = now();
            DB::table($table)
                ->where('company_id', $row->company_id)
                ->where('id', $after['id'])
                ->update($restore);

            DB::table('approval_requests')->where('id', $row->id)->update([
                'status' => 'reversed',
                'reversed_by' => $request->user()->id,
                'reversed_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('audit_events')->insert([
                'company_id' => $row->company_id,
                'user_id' => $request->user()->id,
                'event' => 'APPROVED INVENTORY MASTER UPDATE REVERSED',
                'auditable_type' => 'approval_requests',
                'auditable_id' => $row->id,
                'module_key' => 'inventory',
                'submodule_key' => $row->submodule_key,
                'action_key' => 'reverse',
                'outcome' => 'completed',
                'http_method' => 'POST',
                'route_name' => 'approvals.reverse',
                'actor_role_code' => $this->currentRole($request),
                'ip_address' => $request->ip(),
                'created_at' => now(),
            ]);
        }, 1);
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

                $stageRoles = $this->jsonArray($row->approval_stage_role_codes ?? null);
                $stageIndex = max(0, (int) ($row->approval_stage_index ?? 0));
                if ($stageRoles !== [] && $stageIndex < count($stageRoles) - 1) {
                    $history = $this->jsonArray($row->approval_history ?? null);
                    $history[] = [
                        'stage' => $stageIndex + 1,
                        'total_stages' => count($stageRoles),
                        'required_role_code' => $stageRoles[$stageIndex],
                        'reviewer_role_code' => $this->currentRole($request),
                        'reviewer_user_id' => (int) $reviewer->id,
                        'decision' => 'approved',
                        'decision_note' => $note['decision_note'] ?? null,
                        'decided_at' => now()->toIso8601String(),
                    ];
                    $nextIndex = $stageIndex + 1;
                    DB::table('approval_requests')->where('id', $row->id)->update([
                        'approval_history' => json_encode($history, JSON_THROW_ON_ERROR),
                        'approval_stage_index' => $nextIndex,
                        // Assignment applies only to the stage being handed off.
                        'assigned_reviewer_user_id' => null,
                        'reviewed_by' => $reviewer->id,
                        'decision_note' => $note['decision_note'] ?? null,
                        'updated_at' => now(),
                    ]);
                    DB::table('audit_events')->insert([
                        'company_id' => $row->company_id,
                        'user_id' => $reviewer->id,
                        'event' => 'APPROVAL STAGE APPROVED - NEXT STAGE PENDING',
                        'auditable_type' => 'approval_requests',
                        'auditable_id' => $row->id,
                        'module_key' => $row->module_key,
                        'submodule_key' => $row->submodule_key,
                        'action_key' => 'approve_stage',
                        'outcome' => 'stage_approved',
                        'http_method' => 'POST',
                        'route_name' => 'approvals.approve',
                        'actor_role_code' => $this->currentRole($request),
                        'ip_address' => $request->ip(),
                        'after_data' => json_encode([
                            'approval_stage_index' => $nextIndex,
                            'total_stages' => count($stageRoles),
                            'next_required_role' => $stageRoles[$nextIndex],
                        ], JSON_THROW_ON_ERROR),
                        'created_at' => now(),
                    ]);
                    $approvalResult = [
                        'id' => (int) $row->id,
                        'stage_advanced' => true,
                        'stage_number' => $nextIndex + 1,
                        'total_stages' => count($stageRoles),
                        'next_role' => $stageRoles[$nextIndex],
                    ];
                    return;
                }

                $payload = json_decode(Crypt::decryptString((string) $row->payload_encrypted), true, 64, JSON_THROW_ON_ERROR);
                abort_unless(is_array($payload), 422, 'The stored approval request payload is invalid.');

                if ($this->enforceApprovalLimitInsideTransaction($request, $row, $payload, $reviewer, $stageRoles, $stageIndex, $note, $approvalResult)) {
                    return;
                }
                $targetId = $row->target_id ? (string) $row->target_id : null;
                $before = $this->captureEmployeeBefore($row, $targetId);
                $actor = User::query()->findOrFail($row->initiator_user_id);
                if ($actor->mfa_enabled_at && empty($row->initiator_mfa_verified_at)) {
                    throw new \RuntimeException(
                        'The initiator had not completed MFA when this request was submitted. The change cannot be replayed; ask the employee to submit it again after verifying MFA.'
                    );
                }
                $fields = $payload;
                $fields['_token'] = $request->session()->token();

                $uri = (string) $row->request_uri;
                $method = strtoupper((string) $row->request_method);
                $temporaryPaths = [];
                $executionStartedAt = now()->subSeconds(2);

                try {
                    $files = $this->restoreStagedFiles($this->jsonArray($row->attachments ?? null), $temporaryPaths);
                    // Replay in a separate in-memory session. Cloning Laravel's
                    // live session store still shares its backing session ID and
                    // can overwrite the reviewing HOD's MFA/company state when
                    // the nested kernel saves the session.
                    $sessionManager = app('session');
                    $originalSessionDriver = $sessionManager->getDefaultDriver();
                    $replaySessionDriver = 'anerp_replay_' . Str::random(12);

                    // SessionManager::extend() expects a SessionHandlerInterface.
                    // It wraps that handler in its own Store; returning a Store
                    // here causes Store(Store) and a TypeError in Laravel 13.
                    // Keep driver selection, guard impersonation and nested
                    // dispatch inside one finally block so even setup failures
                    // cannot leak the replay driver or impersonated user.
                    $guard = Auth::guard();
                    $originalUser = $guard->user();
                    $originalRequest = $request;
                    try {
                        $sessionManager->extend(
                            $replaySessionDriver,
                            static fn () => new ArraySessionHandler((int) config('session.lifetime', 120))
                        );
                        $sessionManager->setDefaultDriver($replaySessionDriver);
                        $replaySession = $sessionManager->driver($replaySessionDriver);
                        $replaySession->setId(Str::random(40));
                        $replaySession->start();
                        $replaySession->put($request->session()->all());

                        $replayCookies = $request->cookies->all();
                        $replayCookies[$replaySession->getName()] = $replaySession->getId();
                        $replay = Request::create($uri, $method, $fields, $replayCookies, $files, $request->server->all());
                        $replay->setLaravelSession($replaySession);
                        $replay->attributes->set('approval_replay', true);
                        if (!empty($row->initiator_mfa_verified_at)) {
                            // Server-only attribute; never accepted from form/query input.
                            $replay->attributes->set('approval_replay_mfa_verified_user_id', (int) $actor->id);
                        }
                        $replay->setUserResolver(static fn () => $actor);
                        $replay->headers->set('Accept', 'application/json');
                        $replay->headers->set('X-Requested-With', 'XMLHttpRequest');

                        $guard->setUser($actor);
                        if (method_exists($guard, 'setRequest')) $guard->setRequest($replay);

                        // StartSession resolves its store from the session manager,
                        // so attaching a session to the Request alone is not enough.
                        // The reviewer session remains untouched in the outer request.
                        $kernel = app(HttpKernel::class);
                        $response = $kernel->handle($replay);
                    } finally {
                        $sessionManager->setDefaultDriver($originalSessionDriver);
                        $guard->setUser($originalUser);
                        if (method_exists($guard, 'setRequest')) $guard->setRequest($originalRequest);
                        app()->instance('request', $originalRequest);
                    }
                } finally {
                    $this->deleteTemporaryFiles($temporaryPaths);
                }

                $statusCode = $response->getStatusCode();
                $redirectPath = '';
                if ($statusCode >= 300 && $statusCode < 400) {
                    $location = (string) $response->headers->get('Location', '');
                    $redirectPath = (string) (parse_url($location, PHP_URL_PATH) ?: '');
                }
                $authenticationRedirect = in_array($redirectPath, [
                    '/login', '/mfa/challenge', '/mfa/settings', '/license/renewal', '/help',
                ], true);

                // Browser controllers may redirect after a valid write. A
                // redirect to login/MFA/licence renewal is never a success.
                if ($statusCode >= 400 || $authenticationRedirect) {
                    throw new \RuntimeException(
                        'Approved action did not execute successfully. HTTP ' . $statusCode
                        . ($redirectPath !== '' ? ' redirect=' . $redirectPath : '')
                        . ': ' . substr((string) $response->getContent(), 0, 1500)
                    );
                }

                [$targetId, $after] = $this->captureEmployeeAfter($row, $payload, $targetId);
                $beforeToStore = $before;
                $afterToStore = $after;
                $reversible = $row->module_key === 'hr' && $row->submodule_key === 'people' && $after !== null;

                $genericReversal = $this->guardedInventoryUpdateSnapshot(
                    $row,
                    (int) $actor->id,
                    $executionStartedAt
                );
                if ($genericReversal !== null) {
                    $targetId = $genericReversal['target_id'];
                    $beforeToStore = $genericReversal['before'];
                    $afterToStore = $genericReversal['after'];
                    $reversible = true;
                }

                $approvalHistory = $this->jsonArray($row->approval_history ?? null);
                if ($stageRoles !== []) {
                    $approvalHistory[] = [
                        'stage' => $stageIndex + 1,
                        'total_stages' => count($stageRoles),
                        'required_role_code' => $stageRoles[$stageIndex] ?? null,
                        'reviewer_role_code' => $this->currentRole($request),
                        'reviewer_user_id' => (int) $reviewer->id,
                        'decision' => 'approved',
                        'decision_note' => $note['decision_note'] ?? null,
                        'decided_at' => now()->toIso8601String(),
                    ];
                }

                DB::table('approval_requests')->where('id', $row->id)->update([
                    'status' => 'approved',
                    'reviewed_by' => $reviewer->id,
                    'decision_note' => $note['decision_note'] ?? null,
                    'target_id' => $targetId,
                    'before_snapshot_encrypted' => $beforeToStore === null ? null : Crypt::encryptString(json_encode($beforeToStore, JSON_THROW_ON_ERROR)),
                    'after_snapshot_encrypted' => $afterToStore === null ? null : Crypt::encryptString(json_encode($afterToStore, JSON_THROW_ON_ERROR)),
                    'reversal_available' => $reversible,
                    'approved_at' => now(),
                    'executed_at' => now(),
                    'execution_error' => null,
                    'approval_history' => $stageRoles === [] ? ($row->approval_history ?? null) : json_encode($approvalHistory, JSON_THROW_ON_ERROR),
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
            // Authorization and stale-state HTTP failures must not turn a
            // perfectly good pending/approved request into execution_failed.
            // In particular, a concurrent replay may have committed approval
            // while this request was waiting for the row lock.
            if ($exception instanceof HttpExceptionInterface) {
                throw $exception;
            }

            report($exception);
            DB::table('approval_requests')
                ->where('company_id', $this->companyId($request))
                ->where('id', $approval)
                ->whereIn('status', ['pending', 'execution_failed'])
                ->update([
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

        if (!empty($approvalResult['stage_advanced'])) {
            $nextRole = (string) $approvalResult['next_role'];
            $nextRoleName = ucwords(str_replace('_', ' ', $nextRole));
            $notifications->notifyRole(
                $this->companyId($request),
                [$nextRole],
                'approval_required',
                'Approval stage ' . $approvalResult['stage_number'] . ' required',
                'The previous stage approved this ' . $row->module_key . ' / ' . $row->submodule_key
                    . ' ' . $row->action_key . ' request. It is now awaiting ' . $nextRoleName . '. The business change has not yet been executed.',
                ['approval_request_id' => $approval, 'url' => route('approvals.show', $approval)]
            );

            return redirect()->route('approvals.show', $approval)->with(
                'status',
                'Stage ' . ($approvalResult['stage_number'] - 1) . ' of ' . $approvalResult['total_stages']
                    . ' approved. Sent to ' . $nextRoleName . ' for the next stage. No business data has been changed yet.'
            );
        }

        $this->deleteStagedAttachments($this->jsonArray($row->attachments ?? null));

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
            $locked = $this->row($request, (int) $row->id, true);
            abort_unless(in_array($locked->status, ['pending', 'execution_failed'], true), 409);
            abort_unless($this->canReview($request, $locked), 403);

            $stageRoles = $this->jsonArray($locked->approval_stage_role_codes ?? null);
            $history = $this->jsonArray($locked->approval_history ?? null);
            if ($stageRoles !== []) {
                $stageIndex = max(0, (int) ($locked->approval_stage_index ?? 0));
                $history[] = [
                    'stage' => $stageIndex + 1,
                    'total_stages' => count($stageRoles),
                    'required_role_code' => $stageRoles[$stageIndex] ?? null,
                    'reviewer_role_code' => $this->currentRole($request),
                    'reviewer_user_id' => (int) $request->user()->id,
                    'decision' => 'rejected',
                    'decision_note' => $note['decision_note'] ?? null,
                    'decided_at' => now()->toIso8601String(),
                ];
            }

            DB::table('approval_requests')->where('id', $locked->id)->update([
                'status' => 'rejected',
                'reviewed_by' => $request->user()->id,
                'decision_note' => $note['decision_note'] ?? null,
                'approval_history' => $stageRoles === [] ? ($locked->approval_history ?? null) : json_encode($history, JSON_THROW_ON_ERROR),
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

        $this->deleteStagedAttachments($this->jsonArray($row->attachments ?? null));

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
        $this->deleteStagedAttachments($this->jsonArray($row->attachments ?? null));
        return redirect()->route('approvals.show', $approval)->with('status', 'Pending request cancelled.');
    }

    public function reverse(Request $request, int $approval)
    {
        $row = $this->row($request, $approval);
        abort_unless($row->status === 'approved' && $row->reversal_available, 409,
            'This operation does not have a supported automatic reversal. Use the relevant compensating workflow for that module.');
        abort_unless($this->canReview($request, $row) || in_array($this->currentRole($request), ['owner', 'admin'], true), 403);
        $before = $row->before_snapshot_encrypted
            ? json_decode(Crypt::decryptString($row->before_snapshot_encrypted), true, 64, JSON_THROW_ON_ERROR)
            : null;
        $after = $row->after_snapshot_encrypted
            ? json_decode(Crypt::decryptString($row->after_snapshot_encrypted), true, 64, JSON_THROW_ON_ERROR)
            : null;
        abort_unless(is_array($after) && !empty($row->target_id), 409,
            'The approved transaction after-snapshot required for reversal is unavailable.');

        if (($after['strategy'] ?? null) === 'guarded_inventory_update') {
            abort_unless(is_array($before), 409, 'The original inventory values required for reversal are unavailable.');
            abort_unless($row->module_key === 'inventory' && in_array($row->submodule_key, ['products', 'warehouses'], true), 409);
            $this->reverseGuardedInventoryUpdate($request, $row, $before, $after);
            return back()->with('status', 'Inventory master-data update safely reversed. The approval and reversal remain visible in Audit history.');
        }

        abort_unless($row->module_key === 'hr' && $row->submodule_key === 'people', 409,
            'This module requires its own native compensating workflow.');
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

    private function extractMonetaryAmountAndCurrency(array $payload): ?array
    {
        $currency = strtoupper(trim((string) ($payload['currency'] ?? $payload['currency_code'] ?? 'PGK')));
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            $currency = 'PGK';
        }

        foreach (['amount', 'total_amount', 'total', 'gross_amount', 'net_amount', 'base_salary'] as $key) {
            if (array_key_exists($key, $payload) && $payload[$key] !== null && $payload[$key] !== '' && is_numeric($payload[$key])) {
                return ['amount' => (float) $payload[$key], 'currency' => $currency];
            }
        }

        foreach (['lines', 'items'] as $listKey) {
            if (!empty($payload[$listKey]) && is_array($payload[$listKey])) {
                $sum = 0.0;
                $found = false;
                foreach ($payload[$listKey] as $line) {
                    if (!is_array($line)) continue;
                    if (isset($line['amount']) && is_numeric($line['amount'])) {
                        $sum += (float) $line['amount'];
                        $found = true;
                    } elseif (isset($line['quantity'], $line['unit_price']) && is_numeric($line['quantity']) && is_numeric($line['unit_price'])) {
                        $sum += (float) $line['quantity'] * (float) $line['unit_price'];
                        $found = true;
                    }
                }
                if ($found) {
                    return ['amount' => $sum, 'currency' => $currency];
                }
            }
        }

        return null;
    }

    private function resolveApplicableApprovalLimit(
        int $companyId,
        string $moduleKey,
        string $submoduleKey,
        string $actionKey,
        string $currency,
        ?string $reviewerRole,
        ?int $reviewerEmployeeId,
        ?int $departmentId,
        ?int $branchId
    ): ?object {
        if (!Schema::hasTable('company_org_approval_limits')) {
            return null;
        }

        $rows = DB::table('company_org_approval_limits')
            ->where('company_id', $companyId)
            ->where('module_key', $moduleKey)
            ->where('submodule_key', $submoduleKey)
            ->where('action_key', $actionKey)
            ->where('currency', $currency)
            ->where('is_active', true)
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $best = null;
        $bestScore = -1;

        foreach ($rows as $limit) {
            if ($limit->employee_id !== null && (int) $limit->employee_id !== (int) ($reviewerEmployeeId ?? 0)) continue;
            if ($limit->department_id !== null && (int) $limit->department_id !== (int) ($departmentId ?? 0)) continue;
            if ($limit->branch_id !== null && (int) $limit->branch_id !== (int) ($branchId ?? 0)) continue;
            if ($limit->role_code !== null && $limit->role_code !== '' && (string) $limit->role_code !== (string) ($reviewerRole ?? '')) continue;

            $score = 0;
            if ($limit->employee_id !== null) $score += 8;
            if ($limit->department_id !== null) $score += 4;
            if ($limit->branch_id !== null) $score += 2;
            if ($limit->role_code !== null && $limit->role_code !== '') $score += 1;

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $limit;
            }
        }

        return $best;
    }

    private function enforceApprovalLimitInsideTransaction(
        Request $request,
        object $row,
        array $payload,
        object $reviewer,
        array $stageRoles,
        int $stageIndex,
        array $note,
        ?array &$approvalResult
    ): bool {
        $extracted = $this->extractMonetaryAmountAndCurrency($payload);
        if ($extracted === null) {
            return false;
        }

        $amount = (float) $extracted['amount'];
        $currency = (string) $extracted['currency'];
        $reviewerRole = $this->currentRole($request);
        $reviewerEmployeeId = Schema::hasTable('employees')
            ? DB::table('employees')
                ->where('company_id', $row->company_id)
                ->where('user_id', $reviewer->id)
                ->value('id')
            : null;
        $departmentId = isset($payload['department_id']) && is_numeric($payload['department_id'])
            ? (int) $payload['department_id']
            : null;
        $branchId = isset($payload['branch_id']) && is_numeric($payload['branch_id'])
            ? (int) $payload['branch_id']
            : null;

        $limit = $this->resolveApplicableApprovalLimit(
            (int) $row->company_id,
            (string) $row->module_key,
            (string) $row->submodule_key,
            (string) $row->action_key,
            $currency,
            $reviewerRole,
            $reviewerEmployeeId !== null ? (int) $reviewerEmployeeId : null,
            $departmentId,
            $branchId
        );

        $hasConfiguredLimitsForContext = Schema::hasTable('company_org_approval_limits')
            && DB::table('company_org_approval_limits')
                ->where('company_id', (int) $row->company_id)
                ->where('module_key', (string) $row->module_key)
                ->where('submodule_key', (string) $row->submodule_key)
                ->where('action_key', (string) $row->action_key)
                ->where('currency', $currency)
                ->where('is_active', true)
                ->exists();

        if ($limit === null) {
            if (!$hasConfiguredLimitsForContext) {
                return false;
            }
            throw new \RuntimeException(
                'No matching approval limit configured for ' . $currency . ' ' . number_format($amount, 2, '.', '')
                . '; request remains unexecuted.'
            );
        }

        if ($amount <= (float) $limit->amount_limit) {
            return false;
        }

        if ($stageRoles !== [] && $stageIndex < count($stageRoles) - 1) {
            $nextIndex = $stageIndex + 1;
            $nextRole = (string) $stageRoles[$nextIndex];
            $nextLimit = $this->resolveApplicableApprovalLimit(
                (int) $row->company_id,
                (string) $row->module_key,
                (string) $row->submodule_key,
                (string) $row->action_key,
                $currency,
                $nextRole,
                null,
                $departmentId,
                $branchId
            );

            if ($nextLimit !== null && $amount <= (float) $nextLimit->amount_limit) {
                $history = $this->jsonArray($row->approval_history ?? null);
                $history[] = [
                    'stage' => $stageIndex + 1,
                    'total_stages' => count($stageRoles),
                    'required_role_code' => $stageRoles[$stageIndex] ?? null,
                    'reviewer_role_code' => $reviewerRole,
                    'reviewer_user_id' => (int) $reviewer->id,
                    'decision' => 'escalated_for_limit',
                    'decision_note' => $note['decision_note'] ?? null,
                    'decided_at' => now()->toIso8601String(),
                ];
                DB::table('approval_requests')->where('id', $row->id)->update([
                    'approval_history' => json_encode($history, JSON_THROW_ON_ERROR),
                    'approval_stage_index' => $nextIndex,
                    'assigned_reviewer_user_id' => null,
                    'reviewed_by' => $reviewer->id,
                    'decision_note' => $note['decision_note'] ?? null,
                    'updated_at' => now(),
                ]);
                DB::table('audit_events')->insert([
                    'company_id' => $row->company_id,
                    'user_id' => $reviewer->id,
                    'event' => 'APPROVAL STAGE APPROVED - NEXT STAGE PENDING',
                    'auditable_type' => 'approval_requests',
                    'auditable_id' => $row->id,
                    'module_key' => $row->module_key,
                    'submodule_key' => $row->submodule_key,
                    'action_key' => 'approve_stage',
                    'outcome' => 'stage_approved',
                    'http_method' => 'POST',
                    'route_name' => 'approvals.approve',
                    'actor_role_code' => $reviewerRole,
                    'ip_address' => $request->ip(),
                    'after_data' => json_encode([
                        'approval_stage_index' => $nextIndex,
                        'total_stages' => count($stageRoles),
                        'next_required_role' => $nextRole,
                        'amount' => $amount,
                        'currency' => $currency,
                        'exceeded_limit' => (float) $limit->amount_limit,
                    ], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
                $approvalResult = [
                    'id' => (int) $row->id,
                    'stage_advanced' => true,
                    'stage_number' => $nextIndex + 1,
                    'total_stages' => count($stageRoles),
                    'next_role' => $nextRole,
                ];
                return true;
            }
        }

        throw new \RuntimeException(
            'Approval limit exceeded for ' . $currency . ' ' . number_format($amount, 2, '.', '')
            . ' against limit of ' . number_format((float) $limit->amount_limit, 2, '.', '')
            . '. No verified eligible stage can execute this amount; request remains unexecuted.'
        );
    }
}
