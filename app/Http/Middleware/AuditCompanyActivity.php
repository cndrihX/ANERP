<?php

namespace App\Http\Middleware;

use App\Support\CompanyModuleCatalog;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class AuditCompanyActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        // Keep the container's current-request binding in sync for Eloquent
        // created listeners that capture request-scoped audit metadata.
        app()->instance('request', $request);

        $method = strtoupper($request->method());
        $routeName = $request->route()?->getName() ?: $request->path();
        $path = '/' . ltrim($request->path(), '/');
        $scope = CompanyModuleCatalog::moduleScopeForPath($path);

        // Record both mutations and protected business-data reads. Audit-page
        // reads are recorded in the System scope so access to audit evidence
        // itself is traceable without recursively writing into a department's
        // own audit result set.
        $isMutation = in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true);
        $isAuditRead = in_array($method, ['GET', 'HEAD'], true)
            && (str_starts_with($path, '/audit') || $path === '/company/audit');
        $isWorkflowRead = in_array($method, ['GET', 'HEAD'], true)
            && str_starts_with($path, '/approvals');
        $isMappedRead = in_array($method, ['GET', 'HEAD'], true)
            && $scope !== null
            && ($scope['module'] !== 'audit' || str_starts_with($path, '/security'));
        $shouldAudit = $isMutation || $isAuditRead || $isWorkflowRead || $isMappedRead;

        if (!$shouldAudit) {
            return $next($request);
        }

        // Capture the authenticated actor and their membership before the
        // controller runs. Account/role mutations must not erase the identity
        // or role that initiated the operation from the audit record.
        $company = $request->attributes->get('activeCompany');
        $authenticatedUser = $request->user() ?? auth()->user();
        $actorId = $authenticatedUser?->getAuthIdentifier();
        $actor = $company && $actorId
            ? DB::table('company_user')
                ->where('company_id', $company->id)
                ->where('user_id', $actorId)
                ->first(['role_code', 'branch_id'])
            : null;

        [$recordIds, $boundModels] = $this->captureBoundModels($request);
        $request->attributes->set('anerp.audit.created_models', []);
        $request->attributes->set('anerp.audit.database_write_attempts', []);
        $request->attributes->set('anerp.audit.domain_write_snapshots', []);
        $request->attributes->set('anerp.audit.capture_created_models', true);
        $request->attributes->set('anerp.audit.capture_database_writes', true);

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $request->attributes->set('anerp.audit.capture_created_models', false);
            $request->attributes->set('anerp.audit.capture_database_writes', false);
            $status = $exception instanceof HttpExceptionInterface
                ? $exception->getStatusCode()
                : 500;

            $this->writeEvent($request, $routeName, $method, $actorId, $actor, $status, 'denied', $exception::class, $recordIds, $boundModels);
            throw $exception;
        }

        $request->attributes->set('anerp.audit.capture_created_models', false);
        $request->attributes->set('anerp.audit.capture_database_writes', false);
        $status = $response->getStatusCode();
        $outcome = $status === 202
            ? 'pending_approval'
            : ($status >= 400 ? 'rejected' : 'completed');

        $this->writeEvent($request, $routeName, $method, $actorId, $actor, $status, $outcome, null, $recordIds, $boundModels);

        return $response;
    }

    /**
     * Redact account credentials and high-risk personal/financial attributes.
     * The audit log keeps operational context, not copies of secrets.
     */
    private function redactPayload(mixed $value, ?string $key = null, int $depth = 0): mixed
    {
        if ($key !== null && preg_match(
            '/password|token|secret|private.?key|credential|mfa|otp|pin|cvv|cvc|card.?number|salary|wage|remuneration|gross.?pay|net.?pay|superannuation|allowance|deduction|bank|account.?num|account.?no|acct.?num|swift|iban|routing.?num|sort.?code|tax|tin|tax.?file|tax.?id|passport|identity|national.?id|nric|ssn|social.?security|birth|dob|medical|health|diagnosis/i',
            $key
        )) {
            return '[REDACTED]';
        }

        if ($depth > 5) return '[MAX_DEPTH]';
        if (is_array($value)) {
            $result = [];
            foreach (array_slice($value, 0, 80, true) as $childKey => $childValue) {
                $result[(string) $childKey] = $this->redactPayload($childValue, (string) $childKey, $depth + 1);
            }
            return $result;
        }
        if (is_object($value)) return '[OBJECT]';
        if (is_string($value)) return mb_substr($value, 0, 1200);
        if (is_scalar($value) || $value === null) return $value;
        return '[UNSUPPORTED]';
    }

    /**
     * Capture bound Eloquent models before the controller mutates/deletes them.
     * Scalar route IDs are retained even when a route does not use model binding.
     *
     * @return array{0:array<string|int,mixed>,1:array<string,array{class:class-string<Model>,id:mixed,before:array}>}
     */
    private function captureBoundModels(Request $request): array
    {
        $recordIds = [];
        $boundModels = [];

        foreach ($request->route()?->parameters() ?? [] as $key => $value) {
            if ($value instanceof Model) {
                $id = $value->getKey();
                $recordIds[$key] = $id;
                $attributes = $value->getAttributes();
                $companyId = (int) ($request->attributes->get('activeCompany')?->id ?? 0);

                // Do not snapshot a bound record outside the active tenant.
                // The controller may still return a tenant-safe 404 later.
                if ($companyId > 0 && isset($attributes['company_id']) && (int) $attributes['company_id'] === $companyId) {
                    $boundModels[(string) $key] = [
                        'class' => $value::class,
                        'id' => $id,
                        'company_id' => $companyId,
                        'before' => $this->redactPayload($attributes),
                    ];
                }
            } elseif (is_scalar($value) && ctype_digit((string) $value)) {
                $recordIds[$key] = (int) $value;
            }
        }

        return [$recordIds, $boundModels];
    }

    /**
     * Re-read records after the request so updates and deletes have a genuine
     * after-state. A deleted record is represented as null.
     */
    private function afterBoundModels(array $boundModels): array
    {
        $after = [];

        foreach ($boundModels as $key => $metadata) {
            try {
                $class = $metadata['class'];
                if (!is_a($class, Model::class, true)) {
                    $after[$key] = null;
                    continue;
                }

                $model = new $class();
                $record = $model->newQuery()->find($metadata['id']);
                $recordCompanyId = $record && array_key_exists('company_id', $record->getAttributes())
                    ? (int) $record->getAttribute('company_id')
                    : 0;
                $after[$key] = $record && $recordCompanyId === (int) $metadata['company_id']
                    ? $this->redactPayload($record->getAttributes())
                    : null;
            } catch (Throwable $exception) {
                report($exception);
                $after[$key] = '[UNAVAILABLE]';
            }
        }

        return $after;
    }

    private function actionLabel(Request $request): string
    {
        $path = '/' . ltrim($request->path(), '/');
        if (preg_match('~/(approve|approval)$~i', $path)) return 'approve';
        if (preg_match('~/(reject|rejected)$~i', $path)) return 'reject';
        if (preg_match('~/(reverse|reversal|reversed)$~i', $path)) return 'reverse';
        if (preg_match('~/(post|posted|finalise|finalize)$~i', $path)) return 'post';
        if (preg_match('~/(reconcile|reconciliation)$~i', $path)) return 'reconcile';
        if (preg_match('~/(submit|submitted)$~i', $path)) return 'submit';
        return CompanyModuleCatalog::actionForRequest($request);
    }

    private function writeEvent(
        Request $request,
        string $routeName,
        string $method,
        ?int $actorId,
        ?object $actor,
        int $status,
        string $outcome,
        ?string $exceptionClass,
        array $recordIds,
        array $boundModels
    ): void {
        $company = $request->attributes->get('activeCompany');
        $path = '/' . ltrim($request->path(), '/');
        $scope = CompanyModuleCatalog::auditModuleForPath($path);
        $payload = $this->redactPayload($request->except([
            '_token', '_method', 'password', 'password_confirmation', 'current_password',
            'new_password', 'new_password_confirmation', 'token', 'api_token', 'access_token',
            'refresh_token', 'secret', 'client_secret', 'private_key', 'smtp_password',
            'sms_token', 'mfa_secret', 'mfa_recovery_codes', 'otp', 'pin', 'card_number',
            'cvv', 'cvc', 'remember_token',
        ]));

        $before = [];
        $snapshotMetadata = [];
        $createdModels = $request->attributes->get('anerp.audit.created_models', []);
        $databaseWrites = array_values($request->attributes->get('anerp.audit.database_write_attempts', []));
        $allSnapshotModels = $boundModels;
        foreach ($createdModels as $createdKey => $metadata) {
            $allSnapshotModels['created:' . $createdKey] = $metadata;
            $recordIds['created:' . $createdKey] = $metadata['id'];
        }
        foreach ($boundModels as $key => $metadata) {
            $before[$key] = $metadata['before'];
            try {
                $modelClass = $metadata['class'];
                $model = new $modelClass();
                $snapshotMetadata[$key] = [
                    'class' => $modelClass,
                    'table' => $model->getTable(),
                    'id' => $metadata['id'],
                    'company_id' => $metadata['company_id'],
                ];
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        foreach ($createdModels as $createdKey => $metadata) {
            try {
                $modelClass = $metadata['class'];
                $model = new $modelClass();
                $snapshotMetadata['created:' . $createdKey] = [
                    'class' => $modelClass,
                    'table' => $metadata['table'] ?? $model->getTable(),
                    'id' => $metadata['id'],
                    'company_id' => $metadata['company_id'],
                ];
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $afterSnapshots = $this->afterBoundModels($allSnapshotModels);
        $createdSnapshotKeys = array_fill_keys(
            array_map(static fn (string $key): string => 'created:' . $key, array_keys($createdModels)),
            true
        );
        $createdSnapshots = array_intersect_key($afterSnapshots, $createdSnapshotKeys);

        DB::table('audit_events')->insert([
            'company_id' => $company?->id,
            'user_id' => $actorId,
            'event' => $method . ' ' . $routeName . ' [' . $outcome . ']',
            'module_key' => $scope['module'] ?? 'system',
            'submodule_key' => $scope['submodule'] ?? 'unmapped',
            'action_key' => $this->actionLabel($request),
            'outcome' => $outcome,
            'http_method' => $method,
            'route_name' => $routeName,
            'actor_role_code' => $actor?->role_code,
            'actor_branch_id' => $actor?->branch_id,
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'auditable_type' => $routeName,
            'auditable_id' => count($recordIds) === 1 ? (int) reset($recordIds) : null,
            'before_data' => $before === [] ? null : json_encode($before, JSON_THROW_ON_ERROR),
            'after_data' => json_encode([
                'http_status' => $status,
                'route_parameters' => $recordIds,
                'request_payload' => $payload,
                'record_snapshots' => $afterSnapshots,
                'created_record_snapshots' => $createdSnapshots,
                'record_snapshot_metadata' => $snapshotMetadata,
                'database_write_attempt_count' => array_sum(array_column($databaseWrites, 'query_count')),
                'database_write_attempts' => $databaseWrites,
                'database_write_coverage_note' => 'Query-builder and raw SQL mutation attempts are listed by table and operation using value-free fingerprints. A query may later be rolled back; this is not proof of a committed row change. Row-level before/after snapshots still require Eloquent binding or an explicit audited domain hook.',
                'domain_write_snapshot_count' => count($request->attributes->get('anerp.audit.domain_write_snapshots', [])),
                'domain_write_snapshots' => $this->redactPayload($request->attributes->get('anerp.audit.domain_write_snapshots', [])),
                'actor_name' => $request->user()?->name,
                'actor_email' => $request->user()?->email,
                'exception' => $exceptionClass,
            ], JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
