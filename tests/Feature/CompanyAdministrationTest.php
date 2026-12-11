<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class CompanyAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_assign_branch_scoped_role_to_member(): void
    {
        [$owner, $company, $branch] = $this->workspace();
        $member = $this->member($company, 'viewer');

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->patch(route('company.users.update', $member->id), [
                'role_code' => 'inventory_manager',
                'branch_id' => $branch->id,
                'is_active' => 1,
            ])->assertRedirect();

        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $member->id,
            'role_code' => 'inventory_manager',
            'branch_id' => $branch->id,
            'is_active' => true,
        ]);
    }

    public function test_admin_cannot_promote_member_to_owner(): void
    {
        [$owner, $company] = $this->workspace();
        $admin = $this->member($company, 'admin');
        $target = $this->member($company, 'viewer');

        $this->actingAs($admin)
            ->withSession($this->companySession($admin, $company))
            ->patch(route('company.users.update', $target->id), [
                'role_code' => 'owner',
                'branch_id' => '',
                'is_active' => 1,
            ])->assertForbidden();

        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $target->id,
            'role_code' => 'viewer',
        ]);
    }

    public function test_admin_cannot_change_membership_in_another_tenant(): void
    {
        [$owner, $company] = $this->workspace();
        $other = Company::create(['name' => 'Other tenant', 'is_active' => true]);
        $foreign = $this->member($other, 'viewer');

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->patch(route('company.users.update', $foreign->id), [
                'role_code' => 'viewer',
                'branch_id' => '',
                'is_active' => 0,
            ])->assertNotFound();
    }

    public function test_company_must_retain_one_active_owner(): void
    {
        [$owner, $company] = $this->workspace();

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->patch(route('company.users.update', $owner->id), [
                'role_code' => 'admin',
                'branch_id' => '',
                'is_active' => 1,
            ])->assertStatus(409);

        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $owner->id,
            'role_code' => 'owner',
            'is_active' => true,
        ]);
    }

    public function test_owner_creates_company_account_and_sends_time_limited_password_setup_notification(): void
    {
        [$owner, $company, $branch] = $this->workspace();
        Notification::fake();

        $email = 'new-hire-' . uniqid() . '@example.test';
        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->post(route('company.users.create'), [
                'name' => 'New Hire',
                'email' => $email,
                'role_code' => 'hr_staff',
                'branch_id' => $branch->id,
            ])->assertRedirect(route('company.users.index'));

        $user = User::where('email', $email)->firstOrFail();
        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $user->id,
            'branch_id' => $branch->id,
            'role_code' => 'hr_staff',
            'is_active' => true,
        ]);
        Notification::assertSentTo($user, ResetPassword::class);
        $this->assertDatabaseHas('audit_events', [
            'company_id' => $company->id,
            'user_id' => $owner->id,
            'event' => 'COMPANY USER ACCOUNT CREATED BY ADMIN',
        ]);
    }

    public function test_public_registration_and_invitation_acceptance_are_not_available(): void
    {
        self::assertFalse(Route::has('register'));
        self::assertFalse(Route::has('invitations.accept'));
        self::assertFalse(Route::has('invitations.accept.store'));
        self::assertFalse(Route::has('company.users.invite'));

        $this->get('/register')->assertNotFound();
        $this->get('/invitations/old-public-token')->assertNotFound();
        $this->post('/invitations/old-public-token', [
            'name' => 'Self Registered',
            'password' => 'password-that-should-never-be-used',
        ])->assertNotFound();
    }

    public function test_role_must_be_resigned_before_account_deletion(): void
    {
        [$owner, $company] = $this->workspace();
        $member = $this->member($company, 'hr_manager');

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->delete(route('company.users.destroy', $member->id))
            ->assertStatus(409);

        $this->assertDatabaseHas('users', ['id' => $member->id]);
        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $member->id,
            'role_code' => 'hr_manager',
            'is_active' => true,
        ]);

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->post(route('company.users.resign-role', $member->id))
            ->assertRedirect();

        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $member->id,
            'role_code' => 'former_employee',
            'resigned_from_role_code' => 'hr_manager',
            'is_active' => false,
        ]);
    }

    public function test_account_is_encrypted_and_archived_before_global_login_is_deleted(): void
    {
        [$owner, $company] = $this->workspace();
        $member = $this->member($company, 'hr_staff');
        Config::set('app.key', 'base64:' . base64_encode(random_bytes(32)));
        $archivePath = storage_path('app/private/account-archives');
        File::deleteDirectory($archivePath);

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->post(route('company.users.resign-role', $member->id))
            ->assertRedirect();

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->delete(route('company.users.destroy', $member->id))
            ->assertRedirect(route('company.users.index'));

        $this->assertDatabaseMissing('users', ['id' => $member->id]);
        $this->assertDatabaseMissing('company_user', [
            'company_id' => $company->id,
            'user_id' => $member->id,
        ]);

        $archive = DB::table('company_user_account_archives')
            ->where('company_id', $company->id)
            ->where('target_user_id', $member->id)
            ->first();

        $this->assertNotNull($archive);
        $this->assertSame('internal', $archive->destination);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $archive->sha256);
        $this->assertFileExists($archivePath . DIRECTORY_SEPARATOR . $archive->archive_filename);
        $this->assertDatabaseHas('audit_events', [
            'company_id' => $company->id,
            'event' => 'USER ACCOUNT ARCHIVED AND DELETED',
        ]);

        File::deleteDirectory($archivePath);
    }

    private function workspace(): array
    {
        $owner = User::create([
            'name' => 'Owner',
            'email' => 'owner-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $owner->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'test-encrypted-secret'])->save();
        $company = Company::create(['name' => 'Admin test', 'is_active' => true]);
        $branch = Branch::create([
            'company_id' => $company->id,
            'code' => 'HQ',
            'name' => 'Head Office',
            'is_active' => true,
        ]);
        $owner->companies()->attach($company->id, ['role_code' => 'owner', 'is_active' => true]);

        return [$owner, $company, $branch];
    }

    private function member(Company $company, string $role): User
    {
        $user = User::create([
            'name' => 'Member',
            'email' => 'member-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $user->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'test-encrypted-secret'])->save();
        $user->companies()->attach($company->id, ['role_code' => $role, 'is_active' => true]);

        return $user;
    }

    private function companySession(User $user, Company $company): array
    {
        return ['active_company_id' => $company->id, 'mfa_verified_user_id' => $user->id];
    }
}
