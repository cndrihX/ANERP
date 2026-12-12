<?php

namespace App\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
        if ($key !== null && preg_match('/password|token|secret|private.?key|credential|mfa|otp|pin|cvv|cvc|card.?number|remember.?token|api.?key|access.?token|refresh.?token/i', $key)) {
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

        // Discover single-column foreign keys to users/employees so tables with
        // non-standard user-reference column names are included in offboarding.
        $foreignKeyRows = DB::select(<<<'SQL'
            SELECT
                source_table.relname AS table_name,
                source_column.attname AS column_name,
                source_column.attnotnull AS is_not_null,
                referenced_table.relname AS referenced_table
            FROM pg_constraint AS foreign_key
            JOIN pg_class AS source_table ON source_table.oid = foreign_key.conrelid
            JOIN pg_namespace AS source_schema ON source_schema.oid = source_table.relnamespace
            JOIN pg_class AS referenced_table ON referenced_table.oid = foreign_key.confrelid
            JOIN pg_namespace AS referenced_schema ON referenced_schema.oid = referenced_table.relnamespace
            JOIN LATERAL unnest(foreign_key.conkey) WITH ORDINALITY AS source_key(attnum, position) ON TRUE
            JOIN pg_attribute AS source_column
              ON source_column.attrelid = source_table.oid
             AND source_column.attnum = source_key.attnum
            WHERE foreign_key.contype = 'f'
              AND source_schema.nspname = 'public'
              AND referenced_schema.nspname = 'public'
              AND referenced_table.relname IN ('users', 'employees')
              AND array_length(foreign_key.conkey, 1) = 1
              AND array_length(foreign_key.confkey, 1) = 1
        SQL);

        $userForeignColumnsByTable = [];
        $userForeignColumnNullableByTable = [];
        $employeeForeignColumnsByTable = [];
        foreach ($foreignKeyRows as $foreignKey) {
            $tableName = (string) $foreignKey->table_name;
            $columnName = (string) $foreignKey->column_name;
            if ($foreignKey->referenced_table === 'users') {
                $userForeignColumnsByTable[$tableName][] = $columnName;
                $userForeignColumnNullableByTable[$tableName][$columnName] = !(bool) $foreignKey->is_not_null;
            } elseif ($foreignKey->referenced_table === 'employees') {
                $employeeForeignColumnsByTable[$tableName][] = $columnName;
            }
        }

        // Discover likely user/employee references that have no SQL foreign key.
        // This covers common naming conventions such as approved_by_user_id,
        // actor_id and assigned_staff_id. These heuristic matches are recorded
        // in the archive manifest so restore can relink them explicitly.
        $columnRows = DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->whereIn('table_name', $tables)
            ->get(['table_name', 'column_name', 'data_type', 'is_nullable']);
        $userReferenceColumnsByTable = $userForeignColumnsByTable;
        $userReferenceNullableColumnsByTable = $userForeignColumnNullableByTable;
        $employeeReferenceColumnsByTable = $employeeForeignColumnsByTable;
        $userHeuristicColumnsByTable = [];
        $employeeHeuristicColumnsByTable = [];
        $integerTypes = ['smallint', 'integer', 'bigint'];

        foreach ($columnRows as $column) {
            $tableName = (string) $column->table_name;
            $columnName = (string) $column->column_name;
            $isNullable = (string) $column->is_nullable === 'YES';
            $isKnownUserColumn = in_array($columnName, self::USER_REFERENCE_COLUMNS, true);
            $isInteger = in_array((string) $column->data_type, $integerTypes, true);

            if ($isInteger && ($isKnownUserColumn || preg_match(
                '/(?:^|_)(?:user|actor|creator|approver|approved_by|created_by|updated_by|modified_by|reviewer|reviewed_by|poster|posted_by|processor|processed_by|operator|cashier|issuer|issued_by|receiver|received_by|dispatcher|dispatched_by|reconciler|reconciled_by|submitter|submitted_by|verifier|verified_by|confirmer|confirmed_by|author|inviter|invited_by|owner|requested_by|assigned_to|performer|performed_by|completer|completed_by|canceller|cancelled_by|reverser|reversed_by|signer|signed_by|checker|checked_by|counter|counted_by|executor|executed_by)(?:_user)?_id$/i',
                $columnName
            ) === 1)) {
                $userReferenceColumnsByTable[$tableName][] = $columnName;
                $userReferenceNullableColumnsByTable[$tableName][$columnName] = $isNullable;
                if (!$isKnownUserColumn && !in_array($columnName, $userForeignColumnsByTable[$tableName] ?? [], true)) {
                    $userHeuristicColumnsByTable[$tableName][] = $columnName;
                }
            }

            if ($isInteger && preg_match('/(?:^|_)(?:employee|staff|worker|personnel|team_member)_id$/i', $columnName) === 1) {
                $employeeReferenceColumnsByTable[$tableName][] = $columnName;
                if (!in_array($columnName, $employeeForeignColumnsByTable[$tableName] ?? [], true)) {
                    $employeeHeuristicColumnsByTable[$tableName][] = $columnName;
                }
            }
        }

        $userReferenceColumnsByTable = array_map(
            static fn (array $columns): array => array_values(array_unique($columns)),
            $userReferenceColumnsByTable
        );
        $employeeReferenceColumnsByTable = array_map(
            static fn (array $columns): array => array_values(array_unique($columns)),
            $employeeReferenceColumnsByTable
        );

        $records = [];
        $counts = [];
        $totalRows = 0;

        foreach ($tables as $table) {
            if (in_array($table, self::EXCLUDED_TABLES, true)) continue;

            $columns = Schema::getColumnListing($table);
            $references = array_values(array_intersect(
                $userReferenceColumnsByTable[$table] ?? [],
                $columns
            ));
            $employeeReferences = array_values(array_intersect(
                array_merge(['employee_id'], $employeeReferenceColumnsByTable[$table] ?? []),
                $columns
            ));
            $hasCompanyScope = in_array('company_id', $columns, true);
            $hasEmployeeReference = $employeeIds !== [] && $employeeReferences !== [];

            // A user ID alone is not enough to scope a table with no company_id:
            // the same login may belong to several companies. Unscoped child
            // tables are included only when their employee IDs prove company
            // ownership; otherwise their rows are left for a global-account
            // archive/review path rather than copied into one company's archive.
            $queryUserReferences = $hasCompanyScope ? $references : [];
            if ($queryUserReferences === [] && !$hasEmployeeReference) continue;

            $query = DB::table($table)->where(function ($builder) use ($queryUserReferences, $userId, $hasEmployeeReference, $employeeIds, $employeeReferences): void {
                $hasCondition = false;
                foreach ($queryUserReferences as $column) {
                    if (!$hasCondition) {
                        $builder->where($column, $userId);
                        $hasCondition = true;
                    } else {
                        $builder->orWhere($column, $userId);
                    }
                }

                if ($hasEmployeeReference) {
                    foreach ($employeeReferences as $employeeColumn) {
                        if ($hasCondition) {
                            $builder->orWhereIn($employeeColumn, $employeeIds);
                        } else {
                            $builder->whereIn($employeeColumn, $employeeIds);
                            $hasCondition = true;
                        }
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

        $relationshipCoverage = [
            'user_foreign_key_tables' => array_values(array_unique(array_keys($userForeignColumnsByTable))),
            'user_foreign_key_columns' => $userForeignColumnsByTable,
            'user_foreign_key_nullable_columns' => $userForeignColumnNullableByTable,
            'user_reference_columns' => $userReferenceColumnsByTable,
            'user_reference_nullable_columns' => $userReferenceNullableColumnsByTable,
            'user_heuristic_columns' => $userHeuristicColumnsByTable,
            'employee_foreign_key_tables' => array_values(array_unique(array_keys($employeeForeignColumnsByTable))),
            'employee_reference_columns' => $employeeReferenceColumnsByTable,
            'employee_heuristic_columns' => $employeeHeuristicColumnsByTable,
            'unscoped_user_reference_tables' => array_values(array_filter(
                array_keys($userReferenceColumnsByTable),
                static fn (string $tableName): bool => !Schema::hasColumn($tableName, 'company_id')
            )),
        ];

        return [$records, $counts, $totalRows, $employeeIds, $relationshipCoverage];
    }

    /**
     * Remove encrypted files for approval requests that were cancelled during
     * a committed account offboarding. This runs after the database transaction
     * so a rolled-back archive never destroys a still-pending request's files.
     */
    private function deleteCancelledApprovalAttachments(array $sets): void
    {
        $root = storage_path('app/private/approval-staging');
        if (is_link($root) || !is_dir($root)) return;

        $walk = function (mixed $value) use (&$walk, $root): void {
            if (!is_array($value)) return;

            if (isset($value['__anerp_staged_file'])) {
                $filename = (string) $value['__anerp_staged_file'];
                if (preg_match('/^[a-f0-9-]{36}\.enc$/', $filename) !== 1) return;
                $path = $root . DIRECTORY_SEPARATOR . $filename;
                if (is_file($path) && !is_link($path)) @unlink($path);
                return;
            }

            foreach ($value as $child) $walk($child);
        };

        foreach ($sets as $set) {
            $metadata = is_array($set) ? $set : (json_decode((string) $set, true) ?: []);
            if (is_array($metadata)) $walk($metadata);
        }
    }

    /**
     * Archive the user's tenant-scoped references before removing the global
     * login. The caller must already have moved the current membership to the
     * inactive former_employee state.
     */
    public function archiveAndDelete(int $companyId, int $userId, int $actorId): array
    {
        $createdPath = null;
        $cancelledApprovalAttachments = [];

        try {
            $result = DB::transaction(function () use ($companyId, $userId, $actorId, &$createdPath, &$cancelledApprovalAttachments): array {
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
                [$records, $recordCounts, $totalRows, $employeeIds, $relationshipCoverage] = $this->collectCompanyRecords($companyId, $userId);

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
                    'relationship_coverage' => $relationshipCoverage,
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
                    $pendingRequests = DB::table('approval_requests')
                        ->where('company_id', $companyId)
                        ->where('initiator_user_id', $userId)
                        ->whereIn('status', ['pending', 'execution_failed'])
                        ->lockForUpdate()
                        ->get(['id', 'attachments']);

                    foreach ($pendingRequests as $pendingRequest) {
                        if ($pendingRequest->attachments !== null) {
                            $cancelledApprovalAttachments[] = $pendingRequest->attachments;
                        }
                    }

                    DB::table('approval_requests')
                        ->whereIn('id', $pendingRequests->pluck('id'))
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

                // Remove ephemeral, user-specific state before FK discovery checks.
                // These are preferences/authentication/delivery records, not business
                // history; retaining them must not force a pseudonymised user tombstone.
                if (Schema::hasTable('workspace_favorites')
                    && Schema::hasColumn('workspace_favorites', 'company_id')
                    && Schema::hasColumn('workspace_favorites', 'user_id')) {
                    DB::table('workspace_favorites')
                        ->where('company_id', $companyId)
                        ->where('user_id', $userId)
                        ->delete();
                }
                if (Schema::hasTable('company_notifications')
                    && Schema::hasColumn('company_notifications', 'user_id')
                    && Schema::hasColumn('company_notifications', 'company_id')) {
                    DB::table('company_notifications')
                        ->where('company_id', $companyId)
                        ->where('user_id', $userId)
                        ->delete();
                }
                if (Schema::hasTable('personal_access_tokens')
                    && Schema::hasColumn('personal_access_tokens', 'tokenable_type')
                    && Schema::hasColumn('personal_access_tokens', 'tokenable_id')) {
                    DB::table('personal_access_tokens')
                        ->where('tokenable_type', 'App\\Models\\User')
                        ->where('tokenable_id', $userId)
                        ->delete();
                }
                if (Schema::hasTable('password_reset_tokens')) {
                    DB::table('password_reset_tokens')->where('email', $user->email)->delete();
                }
                if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
                    DB::table('sessions')->where('user_id', $userId)->delete();
                }

                // Detach nullable identity references but preserve non-nullable historical
                // attribution rows. Retain an anonymised identity tombstone only when a
                // required business-history FK still needs it.
                $identityTombstoneRequired = false;
                foreach (($relationshipCoverage['user_reference_columns'] ?? $relationshipCoverage['user_foreign_key_columns'] ?? []) as $tableName => $columns) {
                    if (!Schema::hasTable((string) $tableName) || $tableName === 'users') continue;
                    foreach ($columns as $columnName) {
                        if (!Schema::hasColumn((string) $tableName, (string) $columnName)) continue;
                        $references = DB::table((string) $tableName)->where((string) $columnName, $userId);
                        $hasCompanyScope = Schema::hasColumn((string) $tableName, 'company_id');
                        if ($hasCompanyScope) $references->where('company_id', $companyId);
                        $nullable = (bool) ($relationshipCoverage['user_reference_nullable_columns'][$tableName][$columnName]
                            ?? $relationshipCoverage['user_foreign_key_nullable_columns'][$tableName][$columnName]
                            ?? false);
                        $isHistoricalAttribution = (
                            $tableName === 'audit_events' && $columnName === 'user_id'
                        ) || preg_match(
                            '/(^|_)(created_by|updated_by|approved_by|posted_by|received_by|dispatched_by|reconciled_by|reviewed_by|processed_by|performed_by|submitted_by|verified_by|confirmed_by|completed_by|cancelled_by|reversed_by|prepared_by|checked_by|counted_by|actor_id|operator_id|cashier_id|reviewer_id|approver_id|initiator_user_id|requested_by|invited_by|issued_by|fulfilled_by|voided_by|deleted_by)(?:_user_id)?$/i',
                            (string) $columnName
                        ) === 1;
                        if ($nullable && $hasCompanyScope && !$isHistoricalAttribution) {
                            $changes = [(string) $columnName => null];
                            if (Schema::hasColumn((string) $tableName, 'updated_at')) $changes['updated_at'] = now();
                            $references->update($changes);
                        } elseif ($references->exists()) {
                            // A table without company_id cannot be safely detached
                            // for a single tenant. Preserve its attribution and keep
                            // the pseudonymised non-login identity instead.
                            $identityTombstoneRequired = true;
                        }
                    }
                }
                $remainingMemberships = DB::table('company_user')->where('user_id', $userId)->count();
                if ($remainingMemberships !== 0) {
                    throw new RuntimeException('The account still has company memberships and cannot be deleted.');
                }

                DB::table('audit_events')->insert([
                    'company_id' => $companyId,
                    'user_id' => $actorId,
                    'event' => $identityTombstoneRequired ? 'USER ACCOUNT ARCHIVED AND LOGIN DEACTIVATED' : 'USER ACCOUNT ARCHIVED AND DELETED',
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
                        'login_deleted' => !$identityTombstoneRequired,
                        'identity_tombstone_retained' => $identityTombstoneRequired,
                    ], JSON_THROW_ON_ERROR),
                    'ip_address' => request()->ip(),
                    'created_at' => now(),
                ]);

                if ($identityTombstoneRequired) {
                    $identity = [
                        'name' => 'Former employee #' . $userId,
                        'email' => 'former-user-' . $userId . '@invalid.anerp',
                        'password' => Hash::make(Str::random(96)),
                    ];
                    foreach (['email_verified_at', 'remember_token', 'mfa_secret', 'mfa_recovery_codes', 'mfa_enabled_at'] as $field) {
                        if (Schema::hasColumn('users', $field)) $identity[$field] = null;
                    }
                    if (Schema::hasColumn('users', 'is_active')) $identity['is_active'] = false;
                    if (Schema::hasColumn('users', 'disabled_at')) $identity['disabled_at'] = now();
                    if (Schema::hasColumn('users', 'deleted_at')) $identity['deleted_at'] = now();
                    if (Schema::hasColumn('users', 'updated_at')) $identity['updated_at'] = now();
                    DB::table('users')->where('id', $userId)->update($identity);
                } else {
                    DB::table('users')->where('id', $userId)->delete();
                }

                return [
                    'archive_id' => $archiveId,
                    'identity_tombstone_retained' => $identityTombstoneRequired,
                    'login_deleted' => !$identityTombstoneRequired,
                    'filename' => $filename,
                    'destination' => $destination,
                    'sha256' => $sha256,
                    'record_counts' => $recordCounts,
                    'total_related_rows' => $totalRows,
                ];
            }, 1);

            // The cancelled request rows and account archive are now committed.
            // Remove their encrypted staged files only after commit.
            $this->deleteCancelledApprovalAttachments($cancelledApprovalAttachments);

            return $result;
        } catch (Throwable $exception) {
            if (is_string($createdPath) && is_file($createdPath)) @unlink($createdPath);
            throw $exception;
        }
    }
}
