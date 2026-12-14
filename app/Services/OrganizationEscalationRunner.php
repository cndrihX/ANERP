<?php

namespace App\Services;

use App\Http\Middleware\CompanyRlsContext;
use Illuminate\Support\Facades\DB;
use Throwable;

final class OrganizationEscalationRunner
{
    public function __construct(
        private readonly CompanyRlsContext $rls,
        private readonly CompanyNotificationService $notifications
    ) {
    }

    public function run(int $limit = 100): int
    {
        $remaining = max(1, min(500, $limit));
        // companies is an intentional bootstrap/global directory table and is
        // excluded from RLS. All tenant data reads happen inside runForCompany.
        $companyIds = DB::table('companies')->where('is_active', true)->orderBy('id')->pluck('id');
        $sent = 0;

        foreach ($companyIds as $companyId) {
            if ($sent >= $remaining) break;
            $sent += $this->rls->runForCompany(
                (int) $companyId,
                null,
                fn (): int => $this->runForTenant((int) $companyId, $remaining - $sent)
            );
        }

        return $sent;
    }

    private function runForTenant(int $companyId, int $limit): int
    {
        $routes = DB::table('company_org_escalation_routes')
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->whereNotNull('after_minutes')
            ->orderBy('id')
            ->get();

        $sent = 0;
        foreach ($routes as $route) {
            if ($sent >= $limit) break;
            $threshold = now()->subMinutes(max(0, (int) $route->after_minutes));
            $query = DB::table('approval_requests')
                ->where('company_id', $companyId)
                ->where('status', 'pending')
                ->where('updated_at', '<=', $threshold)
                ->when($route->module_key, fn ($q) => $q->where('module_key', $route->module_key))
                ->when($route->submodule_key, fn ($q) => $q->where('submodule_key', $route->submodule_key))
                ->when($route->action_key, fn ($q) => $q->where('action_key', $route->action_key))
                ->orderBy('id')
                ->limit($limit);
            foreach ($query->get() as $approval) {
                if (!$this->sourceMatches($companyId, $route, $approval)) continue;
                foreach ($this->recipients($companyId, $route) as $recipient) {
                    if ($sent >= $limit) break 2;
                    if ($this->notifyOnce($companyId, $route, $approval, $recipient)) $sent++;
                }
            }
        }

        return $sent;
    }

    private function sourceMatches(int $companyId, object $route, object $approval): bool
    {
        $sourceType = (string) $route->source_type;
        $sourceId = (int) $route->source_id;
        $initiatorId = (int) ($approval->initiator_user_id ?? 0);

        if ($sourceType === 'user') return $initiatorId === $sourceId;
        if ($sourceType === 'employee') {
            return (int) DB::table('employees')->where('company_id', $companyId)
                ->where('id', $sourceId)->value('user_id') === $initiatorId;
        }
        if (in_array($sourceType, ['department', 'sub_department'], true)) {
            $employeeId = (int) DB::table('employees')->where('company_id', $companyId)
                ->where('user_id', $initiatorId)->value('id');
            if ($employeeId <= 0) return false;
            return DB::table('employee_org_assignments')
                ->where('company_id', $companyId)
                ->where('employee_id', $employeeId)
                ->where('department_id', $sourceId)
                ->whereNull('effective_until')
                ->exists();
        }
        if ($sourceType === 'role') {
            $roleCode = (string) DB::table('company_roles')
                ->where('company_id', $companyId)->where('id', $sourceId)
                ->where('is_active', true)->value('role_code');
            if ($roleCode === '') return false;
            $stageRoles = $this->jsonArray($approval->approval_stage_role_codes ?? null);
            $stageIndex = max(0, (int) ($approval->approval_stage_index ?? 0));
            $required = $stageRoles !== [] ? ($stageRoles[$stageIndex] ?? null) : null;
            $approverRoles = $this->jsonArray($approval->approver_role_codes ?? null);
            return $required === $roleCode || ($required === null && in_array($roleCode, $approverRoles, true));
        }

        return false;
    }

    /** @return list<array{user_id:int,email:string}> */
    private function recipients(int $companyId, object $route): array
    {
        $ids = [];
        $targetType = (string) $route->target_type;
        $targetId = (int) $route->target_id;

        if ($targetType === 'role') {
            $roleCode = (string) DB::table('company_roles')->where('company_id', $companyId)
                ->where('id', $targetId)->where('is_active', true)->value('role_code');
            if ($roleCode === '') return [];
            $ids = DB::table('company_user')->where('company_id', $companyId)
                ->where('is_active', true)->where('role_code', $roleCode)->pluck('user_id')->all();
            if (DB::getSchemaBuilder()->hasTable('company_user_roles')) {
                $extra = DB::table('company_user_roles')
                    ->join('company_user', function ($join): void {
                        $join->on('company_user.company_id', '=', 'company_user_roles.company_id')
                            ->on('company_user.user_id', '=', 'company_user_roles.user_id');
                    })
                    ->where('company_user_roles.company_id', $companyId)
                    ->where('company_user_roles.role_code', $roleCode)
                    ->where('company_user_roles.is_active', true)
                    ->where('company_user.is_active', true)
                    ->pluck('company_user_roles.user_id')->all();
                $ids = array_merge($ids, $extra);
            }
        } elseif (in_array($targetType, ['department', 'sub_department'], true)) {
            $ids = DB::table('employee_org_assignments')
                ->join('employees', 'employees.id', '=', 'employee_org_assignments.employee_id')
                ->join('company_user', function ($join): void {
                    $join->on('company_user.company_id', '=', 'employees.company_id')
                        ->on('company_user.user_id', '=', 'employees.user_id');
                })
                ->where('employee_org_assignments.company_id', $companyId)
                ->where('employee_org_assignments.department_id', $targetId)
                ->whereNull('employee_org_assignments.effective_until')
                ->where('company_user.is_active', true)
                ->whereNotNull('employees.user_id')
                ->pluck('employees.user_id')->all();
        } elseif ($targetType === 'employee') {
            $userId = (int) DB::table('employees')->where('company_id', $companyId)
                ->where('id', $targetId)->value('user_id');
            if ($userId > 0 && DB::table('company_user')->where('company_id', $companyId)
                ->where('user_id', $userId)->where('is_active', true)->exists()) $ids[] = $userId;
        } elseif ($targetType === 'user') {
            if (DB::table('company_user')->where('company_id', $companyId)
                ->where('user_id', $targetId)->where('is_active', true)->exists()) $ids[] = $targetId;
        }

        $ids = array_values(array_unique(array_map('intval', $ids)));
        $recipients = [];
        foreach ($ids as $userId) {
            $user = DB::table('users')->where('id', $userId)->first(['id', 'email']);
            if (!$user) continue;
            $employeeEmail = DB::table('employees')->where('company_id', $companyId)
                ->where('user_id', $userId)->whereNotNull('email')->where('email', '!=', '')
                ->value('email');
            $email = trim((string) ($employeeEmail ?: $user->email));
            if ($email !== '') $recipients[] = ['user_id' => $userId, 'email' => $email];
        }

        return $recipients;
    }

    private function notifyOnce(int $companyId, object $route, object $approval, array $recipient): bool
    {
        $eventId = DB::transaction(function () use ($companyId, $route, $approval, $recipient): ?int {
            DB::table('company_org_escalation_events')->insertOrIgnore([
                'company_id' => $companyId,
                'route_id' => $route->id,
                'approval_request_id' => $approval->id,
                'recipient_user_id' => $recipient['user_id'],
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $event = DB::table('company_org_escalation_events')
                ->where('company_id', $companyId)
                ->where('route_id', $route->id)
                ->where('approval_request_id', $approval->id)
                ->where('recipient_user_id', $recipient['user_id'])
                ->lockForUpdate()->first();
            if (!$event || $event->status === 'sent') return null;
            if ($event->status === 'sending' && $event->updated_at
                && \Illuminate\Support\Carbon::parse($event->updated_at)->gt(now()->subMinutes(15))) return null;

            DB::table('company_org_escalation_events')->where('id', $event->id)->update([
                'status' => 'sending', 'failure_reason' => null, 'updated_at' => now(),
            ]);
            return (int) $event->id;
        }, 1);

        if ($eventId === null) return false;
        try {
            $notificationId = $this->notifications->notifyUser(
                $companyId,
                (int) $recipient['user_id'],
                (string) $recipient['email'],
                'approval_escalation',
                'Approval escalation: ' . strtoupper((string) $approval->module_key),
                'Approval request #' . $approval->id . ' remains pending beyond its configured escalation interval.',
                [
                    'approval_request_id' => (int) $approval->id,
                    'route_id' => (int) $route->id,
                    'module_key' => (string) $approval->module_key,
                    'submodule_key' => (string) $approval->submodule_key,
                    'action_key' => (string) $approval->action_key,
                ]
            );
            DB::table('company_org_escalation_events')->where('id', $eventId)->update([
                'status' => 'sent',
                'notification_id' => $notificationId,
                'sent_at' => now(),
                'updated_at' => now(),
            ]);
            return true;
        } catch (Throwable $exception) {
            report($exception);
            DB::table('company_org_escalation_events')->where('id', $eventId)->update([
                'status' => 'failed',
                'failure_reason' => mb_substr($exception->getMessage(), 0, 1000),
                'updated_at' => now(),
            ]);
            return false;
        }
    }

    private function jsonArray(mixed $value): array
    {
        if (is_array($value)) return $value;
        $decoded = json_decode((string) $value, true);
        return is_array($decoded) ? $decoded : [];
    }
}
