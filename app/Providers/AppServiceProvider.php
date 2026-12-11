<?php

namespace App\Providers;

use App\Http\Controllers\CustomerCreditController;
use App\Http\Middleware\AuditCompanyActivity;
use App\Http\Middleware\EnsureCompanyAccess;
use App\Http\Middleware\EnsureMfaVerified;
use App\Models\CustomerInvoice;
use Illuminate\Database\Eloquent\Model;
use App\Models\SalesOrder;
use App\Services\CustomerCreditPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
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
