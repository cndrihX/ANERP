<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class WorkspaceFavoritesTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_user_can_pin_an_accessible_module_and_see_it_on_dashboard(): void
    {
        [$owner, $company] = $this->workspace();

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->post(route('workspace.favorites.store'), [
                'route_name' => 'inventory.products.index',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('workspace_favorites', [
            'company_id' => $company->id,
            'user_id' => $owner->id,
            'route_name' => 'inventory.products.index',
            'label' => 'Products & catalogue',
        ]);

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Quick find a module or task')
            ->assertSee('My pinned shortcuts')
            ->assertSee('Products &amp; catalogue');
    }

    public function test_user_cannot_pin_a_route_not_in_their_permission_filtered_workspace(): void
    {
        [$owner, $company] = $this->workspace();
        $member = User::create([
            'name' => 'Read only workspace member',
            'email' => 'workspace-member-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $member->companies()->attach($company->id, [
            'role_code' => 'viewer',
            'is_active' => true,
        ]);

        $this->actingAs($member)
            ->withSession($this->companySession($member, $company))
            ->post(route('workspace.favorites.store'), [
                'route_name' => 'company.approval-policies.index',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('workspace_favorites', [
            'company_id' => $company->id,
            'user_id' => $member->id,
            'route_name' => 'company.approval-policies.index',
        ]);
    }

    public function test_favorite_removal_is_scoped_to_the_active_user_and_company(): void
    {
        [$owner, $company] = $this->workspace();
        $favoriteId = DB::table('workspace_favorites')->insertGetId([
            'company_id' => $company->id,
            'user_id' => $owner->id,
            'route_name' => 'inventory.products.index',
            'label' => 'Products & catalogue',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $other = User::create([
            'name' => 'Different company user',
            'email' => 'workspace-other-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $other->companies()->attach($company->id, [
            'role_code' => 'viewer',
            'is_active' => true,
        ]);

        $this->actingAs($other)
            ->withSession($this->companySession($other, $company))
            ->delete(route('workspace.favorites.destroy', $favoriteId))
            ->assertNotFound();

        $this->assertDatabaseHas('workspace_favorites', ['id' => $favoriteId, 'user_id' => $owner->id]);

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->delete(route('workspace.favorites.destroy', $favoriteId))
            ->assertRedirect();

        $this->assertDatabaseMissing('workspace_favorites', ['id' => $favoriteId]);
    }

    private function workspace(): array
    {
        $owner = User::create([
            'name' => 'Workspace Owner',
            'email' => 'workspace-owner-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $owner->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'test-encrypted-secret'])->save();
        $company = Company::create(['name' => 'Workspace Test Company', 'is_active' => true]);
        $owner->companies()->attach($company->id, ['role_code' => 'owner', 'is_active' => true]);

        return [$owner, $company];
    }

    private function companySession(User $user, Company $company): array
    {
        return [
            'active_company_id' => $company->id,
            'mfa_verified_user_id' => $user->id,
        ];
    }
}
