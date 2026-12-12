<?php

namespace App\Http\Middleware;

use App\Services\CompanyApprovalPolicyService;
use App\Services\CompanyNotificationService;
use App\Support\CompanyAuthorizer;
use App\Support\CompanyModuleCatalog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ApprovalWorkflowMiddleware
{
    public function __construct(
        private readonly CompanyApprovalPolicyService $policies,
        private readonly CompanyNotificationService $notifications
    ) {}

    /**
     * Store approval-bound uploads encrypted in private persistent storage.
     * The metadata keeps the original multipart field structure for replay.
     *
     * @return array{0:array,1:list<string>}
     */
    private function stageUploadedFiles(array $files): array
    {
        $root = storage_path('app/private/approval-staging');
        if (is_link($root)) {
            throw new \RuntimeException('The private approval staging directory cannot be a symbolic link.');
        }
        if (!is_dir($root) && !mkdir($root, 0700, true) && !is_dir($root)) {
            throw new \RuntimeException('Unable to create private approval staging storage.');
        }
        @chmod($root, 0700);

        $stagedPaths = [];
        $fileCount = 0;
        $totalBytes = 0;

        $walk = function (mixed $value) use (&$walk, &$stagedPaths, &$fileCount, &$totalBytes, $root): mixed {
            if ($value instanceof UploadedFile) {
                if (!$value->isValid()) {
                    throw new \RuntimeException('An uploaded file is invalid and cannot be staged for approval.');
                }

                $fileCount++;
                $size = (int) ($value->getSize() ?? 0);
                $totalBytes += $size;
                if ($fileCount > 10 || $size > 25 * 1024 * 1024 || $totalBytes > 50 * 1024 * 1024) {
                    throw new \RuntimeException('An approval request can contain at most 10 files, 25 MiB per file and 50 MiB total.');
                }

                $temporaryPath = $value->getRealPath();
                $contents = $temporaryPath ? file_get_contents($temporaryPath) : false;
                if (!is_string($contents)) {
                    throw new \RuntimeException('Unable to read an uploaded file for secure approval staging.');
                }

                $filename = Str::uuid()->toString() . '.enc';
                $path = $root . DIRECTORY_SEPARATOR . $filename;
                $encrypted = Crypt::encryptString($contents);
                if (file_put_contents($path, $encrypted, LOCK_EX) === false) {
                    throw new \RuntimeException('Unable to write an encrypted approval attachment.');
                }
                @chmod($path, 0600);
                $stagedPaths[] = $path;

                $originalName = basename(str_replace('\\', '/', (string) $value->getClientOriginalName()));
                $originalName = mb_substr($originalName !== '' ? $originalName : 'attachment', 0, 180);

                return [
                    '__anerp_staged_file' => $filename,
                    'original_name' => $originalName,
                    'mime_type' => $value->getMimeType() ?: 'application/octet-stream',
                    'size' => $size,
                ];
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

        try {
            $metadata = [];
            foreach ($files as $key => $file) {
                $metadata[$key] = $walk($file);
            }

            return [$metadata, $stagedPaths];
        } catch (Throwable $exception) {
            $this->deleteStagedPaths($stagedPaths);
            throw $exception;
        }
    }

    private function deleteStagedPaths(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_string($path) && is_file($path) && !is_link($path)) {
                @unlink($path);
            }
        }
    }

    public function handle(Request $request, Closure $next): Response {
        if ($request->attributes->get('approval_replay') === true) return $next($request);
        if (in_array(strtoupper($request->method()), ['GET', 'HEAD', 'OPTIONS'], true)) return $next($request);

        $scope = CompanyModuleCatalog::moduleScopeForPath('/' . ltrim($request->path(), '/'));
        if (!$scope || !in_array($scope['module'], ['finance', 'hr', 'payroll', 'sales', 'inventory', 'procurement'], true)) {
            return $next($request);
        }

        // These endpoints already have native business-state authorization and
        // approval paths (for example journal posting, payroll approval,
        // stock-count approval, PO approval, receiving and dispatch). The
        // generic CRUD queue must not intercept them or create a second queue.
        $path = '/' . ltrim($request->path(), '/');

        // Enforce the caller's branch boundary before an operation can be
        // staged for approval. Otherwise an out-of-branch payload could be
        // queued and only rejected later during replay.
        $assignedBranchId = CompanyAuthorizer::activeBranchId($request);
        $requestedBranchId = $request->input('branch_id');
        if ($scope['module'] === 'finance'
            && $assignedBranchId !== null
            && $requestedBranchId !== null
            && $requestedBranchId !== ''
            && (int) $requestedBranchId !== $assignedBranchId) {
            abort(403, 'You cannot submit an operation for another branch.');
        }

        $nativeWorkflowAction = preg_match(
            '~/(approve|approval|post|finalise|finalize|authorise|authorize|decision|reject|reverse|void|cancel|reconcile|refund|verify|activate|revoke|dispatch|fulfill|fulfil|receive|submit|match|run|putaway|scan|pod|arrive|fail|close|allocate-advance)(/|$)~i',
            $path
        ) === 1;
        if ($nativeWorkflowAction) return $next($request);

        $permission = CompanyModuleCatalog::crudPermissionForRequest($request);
        if (!$permission) return $next($request);
        $parts = explode('.', $permission);
        $action = (string) end($parts);
        if (!in_array($action, ['create', 'update', 'delete'], true)) return $next($request);

        $companyId = CompanyAuthorizer::activeCompanyId($request);
        $membership = $request->user()->companies()
            ->where('companies.id', $companyId)
            ->wherePivot('is_active', true)
            ->first();
        $actorRole = (string) ($membership?->pivot?->role_code ?? '');
        if ($actorRole === '') abort(403, 'Active company membership is required.');

        if (!$this->policies->shouldQueue($companyId, $actorRole, $scope['module'], $scope['submodule'], $action)) {
            return $next($request);
        }

        $approverRoles = $this->policies->approverRoles($companyId, $scope['module'], $scope['submodule'], $action);
        $stageRoles = $this->policies->approvalStageRoles($companyId, $scope['module'], $scope['submodule'], $action);
        $approverUserIds = $this->policies->approverUserIds($companyId, $scope['module'], $scope['submodule'], $action);
        $stageUserIds = $this->policies->approvalStageUserIds($companyId, $scope['module'], $scope['submodule'], $action);
        $firstStageUsers = $stageUserIds[0] ?? [];
        if ($approverRoles === [] && $stageRoles === [] && $approverUserIds === [] && $stageUserIds === []) {
            abort(409, 'This operation requires approval, but no eligible department role or named approver is configured. Ask a Company Owner or Administrator to repair the approval policy.');
        }
        $notificationRoles = $stageRoles !== [] ? array_values(array_filter([(string) ($stageRoles[0] ?? '')])) : $approverRoles;
        $notificationUserIds = $stageRoles !== [] || $stageUserIds !== []
            ? (is_array($firstStageUsers) ? $firstStageUsers : [])
            : $approverUserIds;

        [$attachments, $stagedPaths] = $this->stageUploadedFiles($request->allFiles());

        $payload = $request->except(array_merge([
            '_token', '_method', 'password', 'password_confirmation',
            'current_password', 'new_password', 'new_password_confirmation',
        ], array_keys($request->allFiles())));
        $routeParameters = $request->route()?->parameters() ?? [];
        $targetId = null;
        foreach ($routeParameters as $value) {
            if (is_object($value) && isset($value->id)) {
                $targetId = (string) $value->id;
                break;
            }
            if (is_scalar($value) && ctype_digit((string) $value)) {
                $targetId = (string) $value;
                break;
            }
        }

        try {
            $requestId = DB::transaction(function () use ($companyId, $request, $membership, $actorRole, $scope, $action, $approverRoles, $stageRoles, $approverUserIds, $stageUserIds, $attachments, $targetId, $payload): int {
                $requestId = DB::table('approval_requests')->insertGetId([
                'company_id' => $companyId,
                'initiator_user_id' => $request->user()->id,
                'initiator_name' => (string) $request->user()->name,
                'initiator_email' => (string) $request->user()->email,
                'initiator_role_code' => $actorRole,
                'initiator_mfa_verified_at' => (int) $request->session()->get('mfa_verified_user_id') === (int) $request->user()->id ? now() : null,
                'module_key' => $scope['module'],
                'submodule_key' => $scope['submodule'],
                'action_key' => $action,
                'route_name' => $request->route()?->getName(),
                'request_method' => strtoupper($request->method()),
                'request_uri' => $request->getRequestUri(),
                'payload_encrypted' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
                'approver_role_codes' => json_encode($approverRoles, JSON_THROW_ON_ERROR),
                'approval_stage_role_codes' => $stageRoles === [] ? null : json_encode($stageRoles, JSON_THROW_ON_ERROR),
                'approver_user_ids' => $approverUserIds === [] ? null : json_encode($approverUserIds, JSON_THROW_ON_ERROR),
                'approval_stage_user_ids' => $stageUserIds === [] ? null : json_encode($stageUserIds, JSON_THROW_ON_ERROR),
                'approval_stage_index' => 0,
                'approval_history' => null,
                'attachments' => $attachments === [] ? null : json_encode($attachments, JSON_THROW_ON_ERROR),
                'target_id' => $targetId,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

                DB::table('audit_events')->insert([
                    'company_id' => $companyId,
                    'user_id' => $request->user()->id,
                    'event' => 'APPROVAL REQUEST SUBMITTED',
                    'auditable_type' => 'approval_requests',
                    'auditable_id' => $requestId,
                    'module_key' => $scope['module'],
                    'submodule_key' => $scope['submodule'],
                    'action_key' => $action,
                    'outcome' => 'pending_approval',
                    'http_method' => strtoupper($request->method()),
                    'route_name' => $request->route()?->getName(),
                    'actor_role_code' => $actorRole,
                    'actor_branch_id' => $membership->pivot->branch_id,
                    'ip_address' => $request->ip(),
                    'user_agent' => substr((string) $request->userAgent(), 0, 500),
                    'after_data' => json_encode(['approval_request_id' => $requestId, 'status' => 'pending']),
                    'created_at' => now(),
                ]);

                return (int) $requestId;
            }, 1);

        } catch (Throwable $exception) {
            $this->deleteStagedPaths($stagedPaths);
            throw $exception;
        }

        $companyName = (string) ($request->attributes->get('activeCompany')?->name ?? 'ANERP company');
        $hasStages = $stageRoles !== [] || $stageUserIds !== [];
        $title = ($hasStages ? 'Approval stage 1 required: ' : 'Approval required: ')
            . ucfirst($scope['module']) . ' ' . ucfirst($action);
        $message = $companyName . ': ' . ($request->user()->name ?? 'A staff member')
            . ' submitted a ' . $action . ' request for ' . $scope['module'] . ' / ' . $scope['submodule']
            . '. It will not be saved until an assigned department approver approves it.';
        $notificationData = ['approval_request_id' => $requestId, 'url' => route('approvals.show', $requestId)];
        if ($notificationUserIds !== []) {
            $recipients = DB::table('company_user')->join('users', 'users.id', '=', 'company_user.user_id')
                ->where('company_user.company_id', $companyId)->where('company_user.is_active', true)
                ->where('users.is_active', true)->whereIn('company_user.user_id', $notificationUserIds)
                ->get(['users.id', 'users.email']);
            foreach ($recipients as $recipient) {
                $this->notifications->notifyUser($companyId, (int) $recipient->id, (string) $recipient->email,
                    'approval_required', $title, $message, $notificationData);
            }
        } elseif ($notificationRoles !== []) {
            $this->notifications->notifyRole($companyId, $notificationRoles, 'approval_required', $title, $message, $notificationData);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'This change was submitted for approval and has not been applied.',
                'approval_request_id' => $requestId,
                'status' => 'pending',
            ], 202);
        }

        return redirect()->route('approvals.index')
            ->with('status', 'Your ' . $action . ' request was submitted for approval. No business data has been changed yet.');
    }
}
