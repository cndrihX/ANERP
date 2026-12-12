<?php

namespace App\Providers;

use App\Http\Controllers\CustomerCreditController;
use App\Http\Middleware\AuditCompanyActivity;
use App\Http\Middleware\EnsureCompanyAccess;
use App\Http\Middleware\EnsureMfaVerified;
use App\Models\CustomerInvoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use App\Models\SalesOrder;
use App\Services\CustomerCreditPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        DB::listen(static function (QueryExecuted $query): void {
            $request = app('request');
            if (!$request instanceof Request || !$request->attributes->get('anerp.audit.capture_database_writes', false)) {
                return;
            }

            $sql = ltrim($query->sql);
            $operation = null;
            $table = null;
            if (preg_match('/^insert\\s+into\\s+((?:"[^"]+"|[a-z_][a-z0-9_$]*)(?:\\s*\\.\\s*(?:"[^"]+"|[a-z_][a-z0-9_$]*))?)/i', $sql, $matches)) {
                $operation = 'insert';
                $table = $matches[1];
            } elseif (preg_match('/^update\\s+((?:"[^"]+"|[a-z_][a-z0-9_$]*)(?:\\s*\\.\\s*(?:"[^"]+"|[a-z_][a-z0-9_$]*))?)/i', $sql, $matches)) {
                $operation = 'update';
                $table = $matches[1];
            } elseif (preg_match('/^delete\\s+from\\s+((?:"[^"]+"|[a-z_][a-z0-9_$]*)(?:\\s*\\.\\s*(?:"[^"]+"|[a-z_][a-z0-9_$]*))?)/i', $sql, $matches)) {
                $operation = 'delete';
                $table = $matches[1];
            } elseif (preg_match('/^truncate\\s+table\\s+((?:"[^"]+"|[a-z_][a-z0-9_$]*)(?:\\s*\\.\\s*(?:"[^"]+"|[a-z_][a-z0-9_$]*))?)/i', $sql, $matches)) {
                $operation = 'truncate';
                $table = $matches[1];
            } elseif (preg_match('/^with\\b/i', $sql) && preg_match('/\\b(insert\\s+into|update|delete\\s+from)\\b/i', $sql)) {
                // CTE-wrapped writes are surfaced for review when the target
                // table cannot safely be parsed from the statement.
                $operation = 'unparsed_write';
            } else {
                return;
            }

            if ($table !== null) {
                $segments = explode('.', str_replace('"', '', $table));
                $table = strtolower(trim((string) end($segments)));
            }

            $ignoredTables = [
                'audit_events', 'migrations', 'cache', 'cache_locks', 'jobs',
                'job_batches', 'failed_jobs', 'sessions', 'personal_access_tokens',
                'password_reset_tokens', 'appliance_task_runs',
            ];
            if ($table !== null && in_array($table, $ignoredTables, true)) {
                return;
            }

            $writes = $request->attributes->get('anerp.audit.database_write_attempts', []);
            $key = $operation . ':' . ($table ?? 'unknown');
            if (!isset($writes[$key])) {
                $writes[$key] = [
                    'operation' => $operation,
                    'table' => $table,
                    'query_count' => 0,
                    'total_time_ms' => 0.0,
                    'fingerprints' => [],
                    'binding_fingerprints' => [],
                    'connection_names' => [],
                    'transaction_levels' => [],
                ];
            }
            $writes[$key]['query_count']++;
            $writes[$key]['total_time_ms'] = round(
                (float) $writes[$key]['total_time_ms'] + (float) $query->time,
                3
            );
            $fingerprint = hash('sha256', preg_replace('/\\s+/', ' ', trim($query->sql)) ?: $query->sql);
            if (count($writes[$key]['fingerprints']) < 5 && !in_array($fingerprint, $writes[$key]['fingerprints'], true)) {
                $writes[$key]['fingerprints'][] = $fingerprint;
            }

            // Bind values can contain payroll, personal or authentication data.
            // Store only a one-way fingerprint; never persist raw SQL bindings.
            $bindingFingerprint = hash('sha256', serialize($query->bindings));
            if (count($writes[$key]['binding_fingerprints']) < 5
                && !in_array($bindingFingerprint, $writes[$key]['binding_fingerprints'], true)) {
                $writes[$key]['binding_fingerprints'][] = $bindingFingerprint;
            }
            $connectionName = (string) ($query->connectionName ?? 'default');
            if (count($writes[$key]['connection_names']) < 5
                && !in_array($connectionName, $writes[$key]['connection_names'], true)) {
                $writes[$key]['connection_names'][] = $connectionName;
            }
            $transactionLevel = (int) $query->connection->transactionLevel();
            if (count($writes[$key]['transaction_levels']) < 5
                && !in_array($transactionLevel, $writes[$key]['transaction_levels'], true)) {
                $writes[$key]['transaction_levels'][] = $transactionLevel;
            }
            $request->attributes->set('anerp.audit.database_write_attempts', $writes);
        });

        Event::listen('eloquent.created: *', static function (string $eventName, array $models): void {
            $model = $models[0] ?? null;
            if (!$model instanceof Model) {
                return;
            }

            $request = app('request');
            if (!$request instanceof Request || !$request->attributes->get('anerp.audit.capture_created_models', false)) {
                return;
            }

            $companyId = (int) ($request->attributes->get('activeCompany')?->id ?? 0);
            $attributes = $model->getAttributes();
            if ($companyId <= 0
                || !array_key_exists('company_id', $attributes)
                || (int) $attributes['company_id'] !== $companyId) {
                return;
            }

            $excludedTables = [
                'audit_events', 'company_notifications', 'company_notification_attempts',
                'appliance_task_runs', 'failed_jobs', 'job_batches', 'sessions',
                'personal_access_tokens', 'password_reset_tokens',
            ];
            $table = $model->getTable();
            if (in_array($table, $excludedTables, true) || $model->getKey() === null) {
                return;
            }

            $created = $request->attributes->get('anerp.audit.created_models', []);
            $key = $table . ':' . (string) $model->getKey();
            $created[$key] = [
                'class' => $model::class,
                'table' => $table,
                'id' => $model->getKey(),
                'company_id' => $companyId,
            ];
            $request->attributes->set('anerp.audit.created_models', $created);
        });

        RateLimiter::for('login', function (Request $request) {
            $key = Str::transliterate(Str::lower((string) $request->input('email')).'|'.$request->ip());
            return Limit::perMinute(5)->by($key);
        });

        SalesOrder::updating(function (SalesOrder $order): void {
            if ($order->isDirty('status') && $order->status === 'approved') {
                app(CustomerCreditPolicy::class)->assertCanExtendCredit(
                    (int) $order->company_id,
                    (int) $order->customer_id,
                    (float) $order->total_amount,
                    (int) $order->id
                );
            }
        });

        CustomerInvoice::updating(function (CustomerInvoice $invoice): void {
            if ($invoice->isDirty('status') && $invoice->status === 'posted') {
                app(CustomerCreditPolicy::class)->assertCanExtendCredit(
                    (int) $invoice->company_id,
                    (int) $invoice->customer_id,
                    (float) $invoice->amount
                );
            }
        });

        Route::middleware([
            'web', 'auth', EnsureCompanyAccess::class,
            EnsureMfaVerified::class, AuditCompanyActivity::class,
        ])->group(function (): void {
            Route::get('/finance/customer-credit', [CustomerCreditController::class, 'index'])
                ->name('finance.customer-credit.index');
            Route::patch('/finance/customer-credit/{customer}', [CustomerCreditController::class, 'update'])
                ->name('finance.customer-credit.update');
        });
    }
}
