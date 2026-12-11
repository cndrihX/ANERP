<?php

namespace App\Http\Middleware;

use App\Services\CompanyApprovalPolicyService;
use App\Services\CompanyNotificationService;
use App\Support\CompanyAuthorizer;
use App\Support\CompanyModuleCatalog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ApprovalWorkflowMiddleware
{
    public function __construct(
        private readonly CompanyApprovalPolicyService $policies,
        private readonly CompanyNotificationService $notifications
    ) {}

    public function handle(Request $request, Closure $next): Response {
        if ($request->attributes->get('approval_replay') === true) return $next($request);
        if (in_array(strtoupper($request->method()), ['GET', 'HEAD', 'OPTIONS'], true)) return $next($request);

        $scope = CompanyModuleCatalog::moduleScopeForPath('/' . ltrim($request->path(), '/'));
        if (!$scope || !in_array($scope['module'], ['finance', 'hr', 'payroll', 'sales', 'inventory', 'procurement'], true)) {
            return $next($request);
        }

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
        if ($approverRoles === []) abort(409, 'This operation requires approval, but no approver role is configured. Ask a Company Owner or Administrator to repair the approval policy.');

        if ($request->allFiles() !== []) {
            abort(422, 'This action contains a file upload and cannot be staged for approval yet. Submit it directly or use a supported file-approval workflow.');
        }

        $payload = $request->except([
            '_token', '_method', 'password', 'password_confirmation',
            'current_password', 'new_password', 'new_password_confirmation',
        ]);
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

        $requestId = DB::table('approval_requests')->insertGetId([
            'company_id' => $companyId,
            'initiator_user_id' => $request->user()->id,
            'initiator_name' => (string) $request->user()->name,
            'initiator_email' => (string) $request->user()->email,
            'initiator_role_code' => $actorRole,
            'module_key' => $scope['module'],
            'submodule_key' => $scope['submodule'],
            'action_key' => $action,
            'route_name' => $request->route()?->getName(),
            'request_method' => strtoupper($request->method()),
            'request_uri' => $request->getRequestUri(),
            'payload_encrypted' => Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)),
            'approver_role_codes' => json_encode($approverRoles, JSON_THROW_ON_ERROR),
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

        $companyName = (string) ($request->attributes->get('activeCompany')?->name ?? 'ANERP company');
        $title = 'Approval required: ' . ucfirst($scope['module']) . ' ' . ucfirst($action);
        $message = $companyName . ': ' . ($request->user()->name ?? 'A staff member')
            . ' submitted a ' . $action . ' request for ' . $scope['module'] . ' / ' . $scope['submodule']
            . '. It will not be saved until an authorised HOD/approver approves it.';
        $this->notifications->notifyRole(
            $companyId,
            $approverRoles,
            'approval_required',
            $title,
            $message,
            ['approval_request_id' => $requestId, 'url' => route('approvals.show', $requestId)]
        );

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
