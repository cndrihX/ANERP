<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureCompanyPermission;
use App\Models\Company;
use App\Models\User;
use App\Support\CompanyModuleCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

final class CriticalOperationPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorised_roles_pass_and_unprivileged_roles_are_denied_for_real_transaction_routes(): void
    {
        self::assertSame(
            ['module' => 'finance', 'submodule' => 'journals'],
            CompanyModuleCatalog::moduleScopeForPath('/finance/journals/407/post')
        );
        self::assertSame(
            ['module' => 'finance', 'submodule' => 'bills'],
            CompanyModuleCatalog::moduleScopeForPath('/finance/bills/408/post')
        );
        self::assertSame(
            ['module' => 'finance', 'submodule' => 'invoices'],
            CompanyModuleCatalog::moduleScopeForPath('/finance/invoices/405/post')
        );

        $company = Company::create(['name' => 'Critical Permission Matrix', 'is_active' => true]);
        $permitted = $this->member($company, 'custom_qa_transaction_operator', [
            'procurement.receive', 'crud.procurement.orders.update',
            'procurement.approve', 'crud.procurement.matching.update',
            'inventory.transfer', 'crud.inventory.transfers.update',
            'inventory.adjust.approve', 'crud.inventory.counts.update', 'crud.inventory.bins.update',
            'sales.fulfill', 'sales.approve', 'crud.sales.delivery.update', 'crud.sales.orders.update',
            'finance.post', 'crud.finance.payments.update', 'crud.finance.invoices.update',
            'crud.finance.bills.update', 'crud.finance.journals.update', 'crud.finance.receipts.update',
        ]);
        $denied = $this->member($company, 'custom_qa_read_only', ['inventory.view']);

        $routes = [
            '/procurement/orders/101/lines/5/receive',
            '/procurement/orders/101/approve',
            '/procurement/matching/111/approve',
            '/inventory/transfers/202/dispatch',
            '/inventory/counts/505/approve',
            '/inventory/bins/cycle-counts/506/approve',
            '/sales/dispatches/303/dispatch',
            '/sales/orders/304/approve',
            '/finance/payments/404/post',
            '/finance/invoices/405/post',
            '/finance/journals/407/post',
            '/finance/bills/408/post',
            '/finance/receipts/406/reverse',
        ];

        foreach ($routes as $path) {
            $request = Request::create($path, 'POST');
            $request->attributes->set('activeCompany', $company);
            $request->setUserResolver(static fn () => $permitted);

            $response = app(EnsureCompanyPermission::class)->handle(
                $request,
                static fn (): Response => new Response('authorised', 200)
            );
            self::assertSame(200, $response->getStatusCode(), 'A role with the exact operation and submodule update rights should pass: '.$path);

            $deniedRequest = Request::create($path, 'POST');
            $deniedRequest->attributes->set('activeCompany', $company);
            $deniedRequest->setUserResolver(static fn () => $denied);

            try {
                app(EnsureCompanyPermission::class)->handle(
                    $deniedRequest,
                    static fn (): Response => new Response('should not execute', 200)
                );
                self::fail('A read-only role passed a consequential transaction route: '.$path);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                self::assertSame(403, $exception->getStatusCode(), $path);
            }
        }
    }

    private function member(Company $company, string $roleCode, array $permissions): User
    {
        DB::table('company_roles')->insert([
            'company_id' => $company->id,
            'role_code' => $roleCode,
            'name' => str($roleCode)->replace('_', ' ')->title()->toString(),
            'description' => 'Critical transaction test role.',
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            'is_system' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::create([
            'name' => $roleCode,
            'email' => $roleCode . '-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $user->companies()->attach($company->id, [
            'role_code' => $roleCode,
            'is_active' => true,
        ]);

        return $user;
    }
}
