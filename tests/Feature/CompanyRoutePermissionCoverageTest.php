<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureCompanyPermission;
use App\Support\CompanyModuleCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class CompanyRoutePermissionCoverageTest extends TestCase
{
    public function test_every_company_protected_business_route_has_a_catalogued_crud_scope_or_a_dedicated_guard(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(static fn ($route): bool => in_array(
                EnsureCompanyPermission::class,
                $route->gatherMiddleware(),
                true
            ));

        self::assertGreaterThan(0, $routes->count(), 'No company-permission middleware routes were discovered.');

        $specialReadPrefixes = ['/audit', '/company/audit'];
        $specialMutatingPrefixes = ['/approvals', '/notifications', '/workspace'];
        $unmapped = [];

        foreach ($routes as $route) {
            $path = '/' . ltrim($route->uri(), '/');
            $scope = CompanyModuleCatalog::moduleScopeForPath($path);
            $methods = array_values(array_diff($route->methods(), ['HEAD', 'OPTIONS']));
            $isSpecialRead = in_array($path, $specialReadPrefixes, true);
            $isDedicatedGuard = CompanyModuleCatalog::usesDedicatedControllerGuard((string) $route->getName());
            $isSpecialWrite = false;

            foreach ($specialMutatingPrefixes as $prefix) {
                if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                    $isSpecialWrite = true;
                    break;
                }
            }

            if ($scope === null && !$isSpecialRead && !$isSpecialWrite && !$isDedicatedGuard && $path !== '/') {
                $unmapped[] = $path;
                continue;
            }

            foreach ($methods as $method) {
                if (in_array($method, ['GET', 'HEAD'], true)) {
                    continue;
                }

                if ($scope === null) {
                    self::assertTrue(
                        $isSpecialWrite || $isDedicatedGuard,
                        $method . ' ' . $path . ' has no CRUD permission scope or registered controller-level guard.'
                    );
                    continue;
                }

                $permission = CompanyModuleCatalog::crudPermissionForRequest(Request::create($path, $method));
                self::assertNotNull(
                    $permission,
                    $method . ' ' . $path . ' did not resolve to a CRUD permission.'
                );
            }
        }

        self::assertSame([], array_values(array_unique($unmapped)), 'Unmapped company-protected routes must be explicitly classified.');
    }
}
