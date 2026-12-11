<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\CompanyModuleCatalog;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class AuditCompanyActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $method = strtoupper($request->method());
        $route = $request->route();
        $routeName = $route?->getName() ?: $request->path();
        $shouldAudit = in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            || ($method === 'GET' && $routeName === 'reports.export');

        if (!$shouldAudit) {
            return $next($request);
        }

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            $status = $exception instanceof HttpExceptionInterface
                ? $exception->getStatusCode()
                : 500;

            $this->writeEvent($request, $routeName, $method, $status, 'denied', $exception::class);
            throw $exception;
        }

        $this->writeEvent(
            $request,
            $routeName,
            $method,
            $response->getStatusCode(),
            $response->getStatusCode() < 400 ? 'completed' : 'rejected'
        );

        return $response;
    }

    /**
     * Retain operational input while redacting credentials and limiting data.
     */
    private function redactPayload(mixed $value, ?string $key = null, int $depth = 0): mixed
    {
        if ($key !== null && preg_match('/password|token|secret|private.?key|credential|mfa|otp|pin|cvv|cvc|card.?number/i', $key)) {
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
        int $status,
        string $outcome,
        ?string $exceptionClass = null
    ): void {
        $company = $request->attributes->get('activeCompany');
        $routeParameters = $request->route()?->parameters() ?? [];
        $recordIds = [];
        $beforeSnapshots = [];

        foreach ($routeParameters as $key => $value) {
            if (is_scalar($value) && ctype_digit((string) $value)) {
                $recordIds[$key] = (int) $value;
            } elseif (is_object($value) && isset($value->id)) {
                $recordIds[$key] = (int) $value->id;
                if (method_exists($value, 'getOriginal')) {
                    $beforeSnapshots[$key] = $this->redactPayload($value->getOriginal());
                }
            }
        }

        $scope = CompanyModuleCatalog::auditModuleForPath('/' . ltrim($request->path(), '/'));
        $actor = null;
        if ($company && $request->user()) {
            $actor = DB::table('company_user')
                ->where('company_id', $company->id)
                ->where('user_id', $request->user()->id)
                ->first(['role_code', 'branch_id']);
        }

        $payload = $this->redactPayload($request->except([
            '_token', '_method', 'password', 'password_confirmation', 'current_password',
            'new_password', 'new_password_confirmation', 'token', 'api_token', 'access_token',
            'refresh_token', 'secret', 'client_secret', 'private_key', 'smtp_password',
            'sms_token', 'mfa_secret', 'mfa_recovery_codes', 'otp', 'pin', 'card_number',
            'cvv', 'cvc', 'remember_token',
        ]));

        DB::table('audit_events')->insert([
            'company_id' => $company?->id,
            'user_id' => $request->user()?->id,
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
            'before_data' => $beforeSnapshots === [] ? null : json_encode($beforeSnapshots, JSON_THROW_ON_ERROR),
            'after_data' => json_encode([
                'http_status' => $status,
                'route_parameters' => $recordIds,
                'request_payload' => $payload,
                'actor_name' => $request->user()?->name,
                'actor_email' => $request->user()?->email,
                'exception' => $exceptionClass,
            ], JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
