<?php

namespace App\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class CompanyUserArchiveService
{
    private const USER_REFERENCE_COLUMNS = [
        'user_id', 'created_by', 'updated_by', 'reviewed_by', 'approved_by',
        'posted_by', 'invited_by', 'assigned_to', 'owner_id', 'requested_by',
        'reversed_by', 'received_by', 'reconciled_by', 'cancelled_by',
        'submitted_by', 'processed_by', 'issued_by', 'confirmed_by', 'fulfilled_by',
        'dispatched_by', 'voided_by', 'deleted_by', 'actor_id', 'initiator_user_id',
        'reviewer_id', 'approver_id', 'operator_id', 'cashier_id', 'prepared_by',
    ];

    private const EXCLUDED_TABLES = [
        'users', 'password_reset_tokens', 'migrations', 'cache', 'cache_locks',
        'jobs', 'job_batches', 'failed_jobs', 'sessions',
    ];

    private function destination(int $companyId): array
    {
        $raw = DB::table('company_system_settings')
            ->where('company_id', $companyId)
            ->value('settings');
        $settings = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $choice = $settings['backup']['account_archive_destination'] ?? 'internal';

        if ($choice === 'external') {
            $path = (string) config('anerp.account_archive_external_path', '');
            if ($path === '' || !is_dir($path) || !is_writable($path)) {
                throw new RuntimeException(
                    'The selected external account archive destination is not mounted and writable in the OVA. '
                    . 'Ask the server operator to mount ANERP_ARCHIVE_HOST_PATH and retry.'
                );
            }
            $real = realpath($path);
            if ($real === false || is_link($path)) {
                throw new RuntimeException('The external account archive destination is not a safe directory.');
            }
            return [$real, 'external'];
        }

        $path = storage_path('app/private/account-archives');
        if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) {
            throw new RuntimeException('Unable to create private account archive storage.');
        }
        if (is_link($path) || !is_writable($path)) {
            throw new RuntimeException('The internal account archive destination is not safe and writable.');
        }
        @chmod($path, 0700);
        return [realpath($path) ?: $path, 'internal'];
    }

    private function redact(mixed $value, ?string $key = null, int $depth = 0): mixed
    {
        if ($key !== null && preg_match('/password|token|secret|private.?key|credential|mfa|otp|pin|cvv|cvc|card.?number/i', $key)) {
            return '[REDACTED]';
        }
        if ($depth > 7) return '[MAX_DEPTH]';
        if (is_array($value)) {
            $safe = [];
            foreach (array_slice($value, 0, 200, true) as $childKey => $childValue) {
                $safe[(string) $childKey] = $this->redact($childValue, (string) $childKey, $depth + 1);
            }
            return $safe;
        }
        if (is_object($value)) return '[OBJECT]';
        if (is_string($value)) return mb_substr($value, 0, 5000);
        if (is_scalar($value) || $value === null) return $value;
        return '[UNSUPPORTED]';
    }

    private function collectCompanyRecords(int $companyId, int $userId): array
    {
        // Capture employee IDs first, so employee-owned leave, attendance,
        // payroll, payslip and other child records are archived even when
        // those child rows do not repeat the login user_id.
        $employeeIds = [];
        if (Schema::hasTable('employees')
            && Schema::hasColumn('employees', 'company_id')
            && Schema::hasColumn('employees', 'user_id')) {
            $employeeIds = DB::table('employees')
                ->where('company_id', $companyId)
                ->where('user_id', $userId)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
        }

        $tables = DB::table('information_schema.tables')
            ->where('table_schema', 'public')
            ->where('table_type', 'BASE TABLE')
            ->orderBy('table_name')
            ->pluck('table_name')
            ->all();

        $records = [];
        $counts = [];
        $totalRows = 0;

        foreach ($tables as $table) {
            if (in_array($table, self::EXCLUDED_TABLES, true)) continue;

            $columns = Schema::getColumnListing($table);
            $references = array_values(array_intersect($columns, self::USER_REFERENCE_COLUMNS));
            $hasEmployeeReference = $employeeIds !== [] && in_array('employee_id', $columns, true);
            if ($references === [] && !$hasEmployeeReference) continue;

            $query = DB::table($table)->where(function ($builder) use ($references, $userId, $hasEmployeeReference, $employeeIds): void {
                $hasCondition = false;
                foreach ($references as $column) {
                    if (!$hasCondition) {
                        $builder->where($column, $userId);
                        $hasCondition = true;
                    } else {
                        $builder->orWhere($column, $userId);
                    }
                }

                if ($hasEmployeeReference) {
                    if ($hasCondition) {
                        $builder->orWhereIn('employee_id', $employeeIds);
                    } else {
                        $builder->whereIn('employee_id', $employeeIds);
                    }
                }
            });

            // Keep the archive tenant-specific. Tables without company_id are
            // still safe to include when matched through tenant employee IDs.
            if (in_array('company_id', $columns, true)) {
                $query->where('company_id', $companyId);
            }

            $count = (clone $query)->count();
            if ($count === 0) continue;
            if ($count > 10000 || $totalRows + $count > 50000) {
                throw new RuntimeException(
                    'This account is associated with too many rows to archive safely in one request. '
                    . 'Run a verified full database backup and use the assisted offboarding procedure. '
                    . 'Table: ' . $table . '.'
                );
            }

            $rows = $query->get()->map(fn ($row) => $this->redact((array) $row))->all();
            $records[$table] = $rows;
            $counts[$table] = count($rows);
            $totalRows += count($rows);
        }

        return [$records, $counts, $totalRows, $employeeIds];
    }

    /**
     * Archive the user's tenant-scoped references before removing the global
     * login. The caller must already have moved the current membership to the
     * inactive former_employee state.
     */
    public function archiveAndDelete(int $companyId, int $userId, int $actorId): array
    {
        $createdPath = null;

        try {
            return DB::transaction(function () use ($companyId, $userId, $actorId, &$createdPath): array {
                $membership = DB::table('company_user')
                    ->where('company_id', $companyId)
                    ->where('user_id', $userId)
                    ->lockForUpdate()
                    ->first();

                if (!$membership || (bool) $membership->is_active || $membership->role_code !== 'former_employee') {
                    throw new RuntimeException('Resign the company role and deactivate this membership before deleting the account.');
                }

                $otherMemberships = DB::table('company_user')
                    ->where('user_id', $userId)
                    ->where('company_id', '!=', $companyId)
                    ->count();
                if ($otherMemberships > 0) {
                    throw new RuntimeException(
                        'This login still has membership records in another company. Each company administrator must offboard it first.'
                    );
                }

                $user = DB::table('users')->where('id', $userId)->lockForUpdate()->first();
                if (!$user) throw new RuntimeException('The user account no longer exists.');

                [$directory, $destination] = $this->destination($companyId);
                [$records, $recordCounts, $totalRows, $employeeIds] = $this->collectCompanyRecords($companyId, $userId);

                $snapshot = [
                    'archive_version' => 1,
                    'created_at' => now()->toIso8601String(),
                    'company_id' => $companyId,
                    'target_user' => $this->redact([
                        'id' => (int) $user->id,
                        'name' => (string) $user->name,
                        'email' => (string) $user->email,
                        'email_verified_at' => $user->email_verified_at,
                        'created_at' => $user->created_at,
                    ]),
                    'former_company_membership' => $this->redact((array) $membership),
                    'record_counts' => $recordCounts,
                    'total_related_rows' => $totalRows,
                    'employee_ids_included' => $employeeIds,
                    'records' => $records,
                ];

                $json = json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
                $compressed = gzencode($json, 9);
                if ($compressed === false) throw new RuntimeException('Unable to compress the account archive.');
                if (strlen($compressed) > 268435456) {
                    throw new RuntimeException('The encrypted account archive would exceed 256 MiB. Run a full database backup first.');
                }

                $encrypted = Crypt::encryptString($compressed);
                $filename = 'anerp-user-' . $userId . '-' . now()->format('Ymd-His') . '-' . Str::lower(Str::random(6)) . '.json.gz.enc';
                $createdPath = $directory . DIRECTORY_SEPARATOR . $filename;
                $temporary = $createdPath . '.tmp';

                if (file_put_contents($temporary, $encrypted, LOCK_EX) === false) {
                    throw new RuntimeException('Unable to write the encrypted account archive.');
                }
                @chmod($temporary, 0600);
                if (!rename($temporary, $createdPath)) {
                    @unlink($temporary);
                    throw new RuntimeException('Unable to finalize the encrypted account archive.');
                }
                @chmod($createdPath, 0600);
                $sha256 = hash_file('sha256', $createdPath);
                if (!is_string($sha256)) throw new RuntimeException('Unable to checksum the account archive.');

                $archiveId = DB::table('company_user_account_archives')->insertGetId([
                    'company_id' => $companyId,
                    'target_user_id' => $userId,
                    'target_name' => (string) $user->name,
                    'target_email' => (string) $user->email,
                    'archive_filename' => $filename,
                    'destination' => $destination,
                    'sha256' => $sha256,
                    'record_counts' => json_encode($recordCounts, JSON_THROW_ON_ERROR),
                    'created_by' => $actorId,
                    'created_at' => now(),
                ]);

                // Preserve the employee master record and its payroll history,
                // but remove the deleted login link.
                if (Schema::hasTable('employees') && Schema::hasColumn('employees', 'user_id')) {
                    DB::table('employees')
                        ->where('company_id', $companyId)
                        ->where('user_id', $userId)
                        ->update(['user_id' => null, 'updated_at' => now()]);
                }

                if (Schema::hasTable('approval_requests')) {
                    DB::table('approval_requests')
                        ->where('company_id', $companyId)
                        ->where('initiator_user_id', $userId)
                        ->whereIn('status', ['pending', 'execution_failed'])
                        ->update([
                            'status' => 'cancelled',
                            'decision_note' => 'Automatically cancelled because the initiating account was offboarded.',
                            'updated_at' => now(),
                        ]);
                }

                DB::table('company_user_permissions')
                    ->where('company_id', $companyId)
                    ->where('user_id', $userId)
                    ->delete();

                DB::table('company_user')
                    ->where('company_id', $companyId)
                    ->where('user_id', $userId)
                    ->delete();

                if (Schema::hasTable('password_reset_tokens')) {
                    DB::table('password_reset_tokens')->where('email', $user->email)->delete();
                }

                $remainingMemberships = DB::table('company_user')->where('user_id', $userId)->count();
                if ($remainingMemberships !== 0) {
                    throw new RuntimeException('The account still has company memberships and cannot be deleted.');
                }

                DB::table('audit_events')->insert([
                    'company_id' => $companyId,
                    'user_id' => $actorId,
                    'event' => 'USER ACCOUNT ARCHIVED AND DELETED',
                    'auditable_type' => 'users',
                    'auditable_id' => $userId,
                    'before_data' => null,
                    'after_data' => json_encode([
                        'target_user_name' => (string) $user->name,
                        'target_user_email' => (string) $user->email,
                        'archive_id' => $archiveId,
                        'archive_filename' => $filename,
                        'destination' => $destination,
                        'sha256' => $sha256,
                        'record_counts' => $recordCounts,
                        'total_related_rows' => $totalRows,
                        'employee_ids_included' => $employeeIds,
                    ], JSON_THROW_ON_ERROR),
                    'ip_address' => request()->ip(),
                    'created_at' => now(),
                ]);

                DB::table('users')->where('id', $userId)->delete();

                return [
                    'archive_id' => $archiveId,
                    'filename' => $filename,
                    'destination' => $destination,
                    'sha256' => $sha256,
                    'record_counts' => $recordCounts,
                    'total_related_rows' => $totalRows,
                ];
            }, 1);
        } catch (Throwable $exception) {
            if (is_string($createdPath) && is_file($createdPath)) @unlink($createdPath);
            throw $exception;
        }
    }
}
