<?php

namespace Tests\Feature;

use App\Support\CompanyModuleCatalog;
use App\Support\CompanyPermissionMap;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class MerchandisingCatalogRegistrationTest extends TestCase
{
    public function test_merchandising_is_registered_as_an_executable_module_and_route(): void
    {
        $module = collect(CompanyModuleCatalog::all())->firstWhere('key', 'merchandising');

        $this->assertNotNull($module);
        $this->assertSame('Merchandising', $module['name']);
        $campaigns = collect($module['submodules'])->firstWhere('key', 'campaigns');
        $this->assertNotNull($campaigns);
        $this->assertSame('merchandising.campaigns.index', $campaigns['route']);
        $this->assertTrue(Route::has('merchandising.campaigns.index'));
        $this->assertContains('crud.merchandising.campaigns.read', $campaigns['view']);
        $this->assertContains('merchandising.view', $campaigns['legacyView']);
        $this->assertContains('merchandising.approve', $campaigns['permissions']);
        $this->assertContains('approval.manage.merchandising', $campaigns['permissions']);
    }

    public function test_merchandising_permissions_and_crud_defaults_are_discoverable_by_role_admin(): void
    {
        $group = collect(CompanyModuleCatalog::permissionGroups())->firstWhere('key', 'merchandising');
        $this->assertNotNull($group);
        foreach (['merchandising.view', 'merchandising.create', 'merchandising.manage', 'merchandising.approve', 'approval.manage.merchandising'] as $permission) {
            $this->assertContains($permission, $group['permissions']);
            $this->assertContains($permission, CompanyPermissionMap::permissionCodes());
        }

        $this->assertContains('crud.merchandising.campaigns.read', CompanyModuleCatalog::crudPermissionCodes());
        $this->assertContains('crud.merchandising.campaigns.create', CompanyModuleCatalog::crudPermissionCodes());
        $this->assertContains('crud.merchandising.campaigns.update', CompanyModuleCatalog::crudPermissionCodes());
        $this->assertContains('crud.merchandising.campaigns.delete', CompanyModuleCatalog::crudPermissionCodes());

        $staff = CompanyModuleCatalog::defaultCrudPermissions(['merchandising.view', 'merchandising.create']);
        $manager = CompanyModuleCatalog::defaultCrudPermissions(['merchandising.view', 'merchandising.create', 'merchandising.manage']);
        $this->assertContains('crud.merchandising.campaigns.read', $staff);
        $this->assertContains('crud.merchandising.campaigns.create', $staff);
        $this->assertNotContains('crud.merchandising.campaigns.update', $staff);
        $this->assertNotContains('crud.merchandising.campaigns.delete', $staff);
        $this->assertContains('crud.merchandising.campaigns.update', $manager);
        $this->assertNotContains('crud.merchandising.campaigns.delete', $manager);

        $hod = CompanyModuleCatalog::defaultCrudPermissions([
            'merchandising.view', 'merchandising.create', 'merchandising.manage',
            'merchandising.approve', 'approval.manage.merchandising',
        ]);
        $this->assertContains('crud.merchandising.campaigns.read', $hod);
        $this->assertContains('crud.merchandising.campaigns.create', $hod);
        $this->assertContains('crud.merchandising.campaigns.update', $hod);
        $this->assertNotContains('crud.merchandising.campaigns.delete', $hod);
    }

    public function test_merchandising_campaign_routes_resolve_to_department_and_audit_scopes(): void
    {
        $this->assertSame(
            ['module' => 'merchandising', 'submodule' => 'campaigns'],
            CompanyModuleCatalog::moduleScopeForPath('/merchandising/campaigns/42/approve')
        );
        $this->assertContains('merchandising', CompanyModuleCatalog::auditScopes());
        $audit = collect(CompanyModuleCatalog::all())->firstWhere('key', 'audit');
        $auditMerchandising = collect($audit['submodules'])->firstWhere('key', 'merchandising');
        $this->assertNotNull($auditMerchandising);
        $this->assertSame('audit.merchandising', $auditMerchandising['route']);
        $this->assertContains('audit.view.merchandising', $auditMerchandising['view']);
        $this->assertTrue(Route::has('audit.merchandising'));
    }
}
