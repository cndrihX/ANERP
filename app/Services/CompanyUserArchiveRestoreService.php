<?php

namespace App\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class CompanyUserArchiveRestoreService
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
        'users', 'company_user', 'company_user_permissions', 'company_user_account_archives',
        'password_reset_tokens', 'migrations', 'cache', 'cache_locks', 'jobs',
        'job_batches', 'failed_jobs', 'sessions', 'audit_events', 'approval_requests',
    ];

    private function archivePath(object $archive): string
    {
        $filename = (string) $archive->archive_filename;
        if (basename($filename) !== $filename
            || preg_match('/^anerp-user-[0-9]+-[0-9]{8}-[0-9]{6}-[a-z0-9]{6}\.json\.gz\.enc$/', $filename) !== 1) {
            throw new RuntimeException('The archive filename is invalid.');
        }

        $directory = $archive->destination === 'external'
            ? (string) config('anerp.account_archive_external_path', '')
            : storage_path('app/private/account-archives');
        if ($directory === '' || !is_dir($directory) || is_link($directory)) {
            throw new RuntimeException('The account archive destination is not mounted or is not a safe directory.');
        }

        $realDirectory = realpath($directory);
        if ($realDirectory === false) throw new RuntimeException('The account archive directory could not be resolved.');
        $path = $realDirectory . DIRECTORY_SEPARATOR . $filename;
        if (!is_file($path) || is_link($path) || !is_readable($path)) {
            throw new RuntimeException('The encrypted account archive file is missing or unreadable.');
        }
        $realFile = realpath($path);
        if ($realFile === false || dirname($realFile) !== $realDirectory) {
            throw new RuntimeException('The encrypted account archive resolved outside its configured directory.');
        }
        $actualHash = hash_file('sha256', $realFile);
        if (!is_string($actualHash) || !hash_equals((string) $archive->sha256, $actualHash)) {
            throw new RuntimeException('The archive checksum does not match its database manifest. Restore was blocked.');
        }
        return $realFile;
    }

    private function readSnapshot(object $archive): array
    {
        $encrypted = file_get_contents($this->archivePath($archive));
        if (!is_string($encrypted) || $encrypted === '') {
            throw new RuntimeException('The encrypted account archive could not be read.');
        }

        $compressed = Crypt::decryptString($encrypted);
        $json = gzdecode($compressed, 536870912);
        if (!is_string($json) || $json === '') {
            throw new RuntimeException('The archive cannot be decompressed or exceeds the 512 MiB restore limit.');
        }
        $snapshot = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($snapshot)
            || (int) ($snapshot['archive_version'] ?? 0) !== 1
            || (int) ($snapshot['company_id'] ?? 0) !== (int) $archive->company_id
            || !is_array($snapshot['target_user'] ?? null)
            || !is_array($snapshot['former_company_membership'] ?? null)
            || !is_array($snapshot['records'] ?? null)) {
            throw new RuntimeException('The archive manifest is invalid or belongs to a different company.');
        }

        $oldUserId = (int) ($snapshot['target_user']['id'] ?? 0);
        $email = strtolower(trim((string) ($snapshot['target_user']['email'] ?? '')));
        if ($oldUserId < 1 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('The archived account identity is incomplete.');
        }

        $actualCounts = [];
        foreach ($snapshot['records'] as $table => $records) {
            if (!is_string($table) || preg_match('/^[a-z][a-z0-9_]*$/', $table) !== 1 || !is_array($records)) {
                throw new RuntimeException('The archive contains an invalid table entry.');
            }
            $actualCounts[$table] = count($records);
        }
        $manifestCounts = $snapshot['record_counts'] ?? [];
        foreach ($actualCounts as $table => $count) {
            if ((int) ($manifestCounts[$table] ?? -1) !== $count) {
                throw new RuntimeException('Archive record counts do not match the stored manifest.');
            }
        }

        return $snapshot;
    }

    /** @return list<string> */
    private function primaryKeyColumns(string $table): array
    {
        $rows = DB::select(
            "SELECT kcu.column_name
             FROM information_schema.table_constraints tc
             JOIN information_schema.key_column_usage kcu
               ON tc.constraint_name = kcu.constraint_name
              AND tc.table_schema = kcu.table_schema
              AND tc.table_name = kcu.table_name
             WHERE tc.table_schema = 'public'
               AND tc.table_name = ?
               AND tc.constraint_type = 'PRIMARY KEY'
             ORDER BY kcu.ordinal_position",
            [$table]
        );
        return array_map(static fn ($row): string => (string) $row->column_name, $rows);
    }

    private function isRedactionMarker(mixed $value): bool
    {
        return is_string($value) && in_array($value, [
            '[REDACTED]', '[MAX_DEPTH]', '[OBJECT]', '[UNSUPPORTED]',
        ], true);
    }

    private function restoreRelatedRecords(array $snapshot, int $companyId, int $oldUserId, int $newUserId): array
    {
        $summary = ['relinked' => 0, 'reinserted' => 0, 'left_unchanged' => 0, 'tables' => []];

        foreach ($snapshot['records'] as $table => $records) {
            if (in_array($table, self::EXCLUDED_TABLES, true)) {
                $summary['left_unchanged'] += count($records);
                continue;
            }
            if (!Schema::hasTable($table)) {
                throw new RuntimeException("The archive references table '{$table}', which is not present in this ANERP release.");
            }

            $columns = Schema::getColumnListing($table);
            $manifestUserColumns = $snapshot['relationship_coverage']['user_reference_columns'][$table]
                ?? $snapshot['relationship_coverage']['user_foreign_key_columns'][$table]
                ?? [];
            if (!is_array($manifestUserColumns)) $manifestUserColumns = [];
            $manifestUserColumns = array_values(array_filter(
                $manifestUserColumns,
                static fn ($column): bool => is_string($column) && in_array($column, $columns, true)
            ));
            $referenceColumns = array_values(array_unique(array_merge(
                array_intersect($columns, self::USER_REFERENCE_COLUMNS),
                $manifestUserColumns
            )));
            $primaryKeys = $this->primaryKeyColumns($table);
            if ($primaryKeys === []) {
                throw new RuntimeException("The archive references '{$table}', which has no primary key and cannot be restored idempotently.");
            }

            $tableCounts = ['relinked' => 0, 'reinserted' => 0, 'unchanged' => 0];
            foreach ($records as $archivedRow) {
                if (!is_array($archivedRow)) {
                    throw new RuntimeException("An archived row in '{$table}' is malformed.");
                }
                $values = array_intersect_key($archivedRow, array_flip($columns));
                if (in_array('company_id', $columns, true)
                    && (int) ($values['company_id'] ?? 0) !== $companyId) {
                    throw new RuntimeException("A row in '{$table}' does not belong to the archive's company.");
                }

                foreach ($referenceColumns as $column) {
                    if (array_key_exists($column, $values) && (int) $values[$column] === $oldUserId) {
                        $values[$column] = $newUserId;
                    }
                }

                $key = [];
                foreach ($primaryKeys as $column) {
                    if (!array_key_exists($column, $values) || $this->isRedactionMarker($values[$column])) {
                        throw new RuntimeException("A primary key value is missing from an archived '{$table}' row.");
                    }
                    $key[$column] = $values[$column];
                }

                $query = DB::table($table);
                foreach ($key as $column => $value) $query->where($column, $value);
                $existing = $query->first();

                if ($existing) {
                    if (in_array('company_id', $columns, true)
                        && (int) ($existing->company_id ?? 0) !== $companyId) {
                        throw new RuntimeException("A key collision in '{$table}' points to a different company.");
                    }

                    $updates = [];
                    foreach ($referenceColumns as $column) {
                        $originalValue = $archivedRow[$column] ?? null;
                        if ((int) $originalValue !== $oldUserId) continue;
                        $currentValue = $existing->{$column} ?? null;
                        if ($currentValue === null || (int) $currentValue === $oldUserId) {
                            $updates[$column] = $newUserId;
                        } elseif ((int) $currentValue !== $newUserId) {
                            // Never take ownership of a record that has since been
                            // deliberately assigned to a different user.
                            $tableCounts['unchanged']++;
                        }
                    }
                    if ($updates !== []) {
                        $query->update($updates);
                        $tableCounts['relinked']++;
                    } else {
                        $tableCounts['unchanged']++;
                    }
                    continue;
                }

                $insert = [];
                foreach ($values as $column => $value) {
                    if ($this->isRedactionMarker($value)) continue;
                    $insert[$column] = $value;
                }
                DB::table($table)->insert($insert);
                $tableCounts['reinserted']++;
            }

            $summary['relinked'] += $tableCounts['relinked'];
            $summary['reinserted'] += $tableCounts['reinserted'];
            $summary['left_unchanged'] += $tableCounts['unchanged'];
            $summary['tables'][$table] = $tableCounts;
        }

        return $summary;
    }

    private function applyCompanySmtp(int $companyId): void
    {
        $raw = DB::table('company_system_settings')->where('company_id', $companyId)->value('settings');
        $settings = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $smtp = $settings['smtp'] ?? [];
        if (empty($smtp['host']) || empty($smtp['from_address'])) {
            throw new RuntimeException('The company SMTP profile is not configured.');
        }
        $password = '';
        if (!empty($smtp['password_encrypted'])) {
            $password = Crypt::decryptString((string) $smtp['password_encrypted']);
        }
        Config::set('mail.default', 'smtp');
        Config::set('mail.mailers.smtp', array_merge(config('mail.mailers.smtp', []), [
            'transport' => 'smtp',
            'host' => (string) $smtp['host'],
            'port' => (int) ($smtp['port'] ?? 587),
            'encryption' => ($smtp['encryption'] ?? 'tls') === 'none' ? null : ($smtp['encryption'] ?? 'tls'),
            'username' => !empty($smtp['username']) ? (string) $smtp['username'] : null,
            'password' => $password,
            'timeout' => 15,
        ]));
        Config::set('mail.from', [
            'address' => (string) $smtp['from_address'],
            'name' => (string) ($smtp['from_name'] ?? 'ANERP'),
        ]);
        Mail::purge('smtp');
    }

    public function restore(int $companyId, int $archiveId, int $actorId): array
    {
        $archive = DB::table('company_user_account_archives')
            ->where('company_id', $companyId)
            ->where('id', $archiveId)
            ->first();
        if (!$archive) throw new RuntimeException('The selected account archive was not found for this company.');
        if ($archive->restored_at ?? null) throw new RuntimeException('This account archive has already been restored.');

        $snapshot = $this->readSnapshot($archive);
        $identity = $snapshot['target_user'];
        $oldUserId = (int) $identity['id'];
        $email = strtolower(trim((string) $identity['email']));
        $membershipSnapshot = $snapshot['former_company_membership'];

        $result = DB::transaction(function () use (
            $companyId, $archiveId, $actorId, $archive, $snapshot, $identity,
            $oldUserId, $email, $membershipSnapshot
        ): array {
            $lockedArchive = DB::table('company_user_account_archives')
                ->where('company_id', $companyId)->where('id', $archiveId)->lockForUpdate()->first();
            if (!$lockedArchive || $lockedArchive->restored_at) {
                throw new RuntimeException('This account archive was restored by another administrator or is no longer available.');
            }
            if (DB::table('users')->where('email', $email)->exists()) {
                throw new RuntimeException('An account with the archived email address already exists. Restore was blocked to prevent taking over another login.');
            }

            \App\Support\CompanyRoleService::ensureDefaults($companyId);
            if (!in_array('former_employee', \App\Support\CompanyRoleService::roleCodes($companyId), true)) {
                throw new RuntimeException('The restricted Former Employee role is not configured in this company.');
            }

            $now = now();
            $userData = [
                'name' => (string) ($identity['name'] ?? 'Restored ANERP User'),
                'email' => $email,
                'password' => Hash::make(Str::random(64)),
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (Schema::hasColumn('users', 'email_verified_at')) $userData['email_verified_at'] = null;
            if (Schema::hasColumn('users', 'remember_token')) $userData['remember_token'] = Str::random(60);
            $newUserId = (int) DB::table('users')->insertGetId($userData);

            $branchId = isset($membershipSnapshot['branch_id']) ? (int) $membershipSnapshot['branch_id'] : 0;
            if ($branchId < 1 || !DB::table('branches')->where('company_id', $companyId)->where('id', $branchId)->where('is_active', true)->exists()) {
                $branchId = null;
            }
            $membership = [
                'company_id' => $companyId,
                'user_id' => $newUserId,
                'role_code' => 'former_employee',
                'branch_id' => $branchId,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (Schema::hasColumn('company_user', 'resigned_from_role_code')) {
                $membership['resigned_from_role_code'] = (string) (
                    $membershipSnapshot['resigned_from_role_code']
                    ?? $membershipSnapshot['role_code']
                    ?? 'former_employee'
                );
            }
            DB::table('company_user')->insert($membership);

            $summary = $this->restoreRelatedRecords($snapshot, $companyId, $oldUserId, $newUserId);
            $summary['restored_user_id'] = $newUserId;
            $summary['restricted_role'] = 'former_employee';

            DB::table('company_user_account_archives')->where('id', $archiveId)->update([
                'restored_at' => $now,
                'restored_by' => $actorId,
                'restored_user_id' => $newUserId,
                'restore_summary' => json_encode($summary, JSON_THROW_ON_ERROR),
            ]);
            DB::table('audit_events')->insert([
                'company_id' => $companyId,
                'user_id' => $actorId,
                'event' => 'FORMER EMPLOYEE ACCOUNT ARCHIVE RESTORED',
                'auditable_type' => 'company_user_account_archives',
                'auditable_id' => $archiveId,
                'before_data' => null,
                'after_data' => json_encode([
                    'restored_user_id' => $newUserId,
                    'restored_email' => $email,
                    'old_user_id' => $oldUserId,
                    'restore_summary' => $summary,
                ], JSON_THROW_ON_ERROR),
                'ip_address' => request()->ip(),
                'created_at' => now(),
            ]);

            return [
                'user_id' => $newUserId,
                'email' => $email,
                'record_summary' => $summary,
            ];
        }, 1);

        // The account is recreated with a random, unknown password and a
        // zero-permission Former Employee role. A time-limited reset link is
        // sent through this company's SMTP profile; the Owner/Admin must assign
        // an operational role explicitly before the user can access ERP data.
        try {
            $this->applyCompanySmtp($companyId);
            $result['password_reset_status'] = Password::sendResetLink(['email' => $email]);
        } catch (Throwable $exception) {
            report($exception);
            $result['password_reset_status'] = 'mail_failed';
        }

        return $result;
    }
}
