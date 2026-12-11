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
use Illuminate\Support\Facades\Schema;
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

    public function test_account_is_encrypted_and_archived_before_login_identity_is_deactivated_when_history_requires_it(): void
    {
        [$owner, $company] = $this->workspace();
        $member = $this->member($company, 'hr_staff');
        $originalPasswordHash = $member->password;
        DB::table('workspace_favorites')->insert([
            'company_id' => $company->id,
            'user_id' => $member->id,
            'route_name' => 'inventory.products.index',
            'label' => 'Products & catalogue',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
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

        // Immutable audit and other historical attribution rows may still reference this identity.
        // In that case the login must be disabled and pseudonymised, not physically deleted.
        $this->assertDatabaseHas('users', [
            'id' => $member->id,
            'name' => 'Former employee #' . $member->id,
            'email' => 'former-user-' . $member->id . '@invalid.anerp',
        ]);
        // This schema has no users.is_active column. The retained tombstone is
        // prevented from logging in by pseudonymising the email and rotating
        // its password; authentication tokens and MFA credentials are cleared.
        $formerIdentity = User::findOrFail($member->id);
        self::assertNotSame($originalPasswordHash, $formerIdentity->password);
        self::assertNull($formerIdentity->mfa_secret);
        self::assertNull($formerIdentity->mfa_enabled_at);
        $this->assertDatabaseMissing('company_user', [
            'company_id' => $company->id,
            'user_id' => $member->id,
        ]);
        $this->assertDatabaseMissing('workspace_favorites', [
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
            'event' => 'USER ACCOUNT ARCHIVED AND LOGIN DEACTIVATED',
        ]);

        File::deleteDirectory($archivePath);
    }


    public function test_account_archive_discovers_nonstandard_user_foreign_key_columns(): void
    {
        [$owner, $company] = $this->workspace();
        $member = $this->member($company, 'hr_staff');

        Schema::create('archive_user_reference_probe', function (\Illuminate\Database\Schema\Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->unsignedBigInteger('performed_by_user');
            $table->foreign('performed_by_user')->references('id')->on('users');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note');
            $table->string('salary')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('passport_number')->nullable();
            $table->timestamps();
        });

        DB::table('archive_user_reference_probe')->insert([
            'company_id' => $company->id,
            'performed_by_user' => $member->id,
            'created_by' => $member->id,
            'note' => 'QA archive foreign-key coverage',
            'salary' => '120000',
            'bank_account_number' => 'PNG-BANK-ACC-998877',
            'passport_number' => 'P12345678',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Config::set('app.key', 'base64:' . base64_encode(random_bytes(32)));
        $archivePath = storage_path('app/private/account-archives');
        File::deleteDirectory($archivePath);
        Notification::fake();

        try {
            $this->actingAs($owner)
                ->withSession($this->companySession($owner, $company))
                ->post(route('company.users.resign-role', $member->id))
                ->assertRedirect();

            $this->actingAs($owner)
                ->withSession($this->companySession($owner, $company))
                ->delete(route('company.users.destroy', $member->id))
                ->assertRedirect(route('company.users.index'));

            $this->assertDatabaseHas('users', [
                'id' => $member->id,
                'name' => 'Former employee #' . $member->id,
                'email' => 'former-user-' . $member->id . '@invalid.anerp',
            ]);
            $this->assertDatabaseHas('archive_user_reference_probe', [
                'performed_by_user' => $member->id,
                'created_by' => $member->id,
                'note' => 'QA archive foreign-key coverage',
            ]);

            $archive = DB::table('company_user_account_archives')
                ->where('company_id', $company->id)
                ->where('target_user_id', $member->id)
                ->firstOrFail();

            $counts = is_array($archive->record_counts)
                ? $archive->record_counts
                : (json_decode((string) $archive->record_counts, true) ?: []);

            self::assertSame(1, (int) ($counts['archive_user_reference_probe'] ?? 0));
            $encrypted = File::get($archivePath . DIRECTORY_SEPARATOR . $archive->archive_filename);
            $snapshot = json_decode(gzdecode(\Illuminate\Support\Facades\Crypt::decryptString($encrypted)), true, 512, JSON_THROW_ON_ERROR);
            self::assertContains('archive_user_reference_probe', $snapshot['relationship_coverage']['user_foreign_key_tables'] ?? []);
            self::assertContains('performed_by_user', $snapshot['relationship_coverage']['user_foreign_key_columns']['archive_user_reference_probe'] ?? []);
            self::assertContains('created_by', $snapshot['relationship_coverage']['user_foreign_key_columns']['archive_user_reference_probe'] ?? []);
            // The archive is encrypted at rest and must retain full values for
            // a lossless authorised restore; redacting these fields would destroy
            // payroll/banking data during reactivation.
            self::assertSame('120000', $snapshot['records']['archive_user_reference_probe'][0]['salary'] ?? null);
            self::assertSame('PNG-BANK-ACC-998877', $snapshot['records']['archive_user_reference_probe'][0]['bank_account_number'] ?? null);
            self::assertSame('P12345678', $snapshot['records']['archive_user_reference_probe'][0]['passport_number'] ?? null);

            $this->actingAs($owner)
                ->withSession($this->companySession($owner, $company))
                ->post(route('company.users.archives.restore', $archive->id), [
                    'confirmation' => 'RESTORE ACCOUNT ' . $archive->target_email,
                ])
                ->assertRedirect();

            $restored = DB::table('users')->where('email', $archive->target_email)->first();
            self::assertNotNull($restored);
            $this->assertDatabaseHas('archive_user_reference_probe', [
                'company_id' => $company->id,
                'performed_by_user' => $restored->id,
                'created_by' => $restored->id,
                'note' => 'QA archive foreign-key coverage',
            ]);
            self::assertSame('120000', DB::table('archive_user_reference_probe')->where('performed_by_user', $restored->id)->value('salary'));
        } finally {
            File::deleteDirectory($archivePath);
            Schema::dropIfExists('archive_user_reference_probe');
        }
    }

    public function test_company_admin_can_download_only_a_checksum_verified_encrypted_account_archive(): void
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

        $archive = DB::table('company_user_account_archives')
            ->where('company_id', $company->id)
            ->where('target_user_id', $member->id)
            ->firstOrFail();

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->get(route('company.users.archives'))
            ->assertOk()
            ->assertSee($archive->archive_filename)
            ->assertSee($archive->sha256);

        $download = $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->get(route('company.users.archives.download', $archive->id));

        $download->assertOk()->assertDownload($archive->archive_filename);
        self::assertSame(
            hash_file('sha256', $archivePath . DIRECTORY_SEPARATOR . $archive->archive_filename),
            $archive->sha256
        );
        self::assertSame('application/octet-stream', $download->headers->get('content-type'));
        self::assertSame('no-store, private', $download->headers->get('cache-control'));

        File::put($archivePath . DIRECTORY_SEPARATOR . $archive->archive_filename, 'tampered');
        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->get(route('company.users.archives.download', $archive->id))
            ->assertStatus(409);

        File::deleteDirectory($archivePath);
    }


    public function test_company_admin_restores_an_encrypted_archive_as_a_restricted_account_without_restoring_old_permissions(): void
    {
        [$owner, $company, $branch] = $this->workspace();
        $member = $this->member($company, 'hr_staff');
        Config::set('app.key', 'base64:' . base64_encode(random_bytes(32)));
        Notification::fake();
        $archivePath = storage_path('app/private/account-archives');
        File::deleteDirectory($archivePath);
        $employeeId = DB::table('employees')->insertGetId([
            'company_id' => $company->id,
            'branch_id' => $branch->id,
            'user_id' => $member->id,
            'employee_number' => 'RESTORE-' . uniqid(),
            'first_name' => 'Former',
            'last_name' => 'Employee',
            'email' => $member->email,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->post(route('company.users.resign-role', $member->id))
            ->assertRedirect();

        $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->delete(route('company.users.destroy', $member->id))
            ->assertRedirect(route('company.users.index'));

        $archive = DB::table('company_user_account_archives')
            ->where('company_id', $company->id)
            ->where('target_user_id', $member->id)
            ->firstOrFail();

        $response = $this->actingAs($owner)
            ->withSession($this->companySession($owner, $company))
            ->post(route('company.users.archives.restore', $archive->id), [
                'confirmation' => 'RESTORE ACCOUNT ' . $archive->target_email,
            ]);

        $response->assertRedirect();
        $restored = DB::table('users')->where('email', $archive->target_email)->first();
        self::assertNotNull($restored);
        self::assertNotSame((int) $member->id, (int) $restored->id);
        $membership = DB::table('company_user')->where('company_id', $company->id)->where('user_id', $restored->id)->first();
        self::assertNotNull($membership);
        self::assertSame('former_employee', $membership->role_code);
        self::assertTrue((bool) $membership->is_active);
        self::assertSame([], \App\Support\CompanyRoleService::effectivePermissions((int) $company->id, 'former_employee'));
        $updatedArchive = DB::table('company_user_account_archives')->where('id', $archive->id)->first();
        self::assertNotNull($updatedArchive->restored_at);
        self::assertSame((int) $restored->id, (int) $updatedArchive->restored_user_id);
        $this->assertDatabaseHas('employees', [
            'id' => $employeeId,
            'company_id' => $company->id,
            'user_id' => $restored->id,
            'employee_number' => DB::table('employees')->where('id', $employeeId)->value('employee_number'),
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
