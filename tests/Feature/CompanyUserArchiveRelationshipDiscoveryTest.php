<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\CompanyUserArchiveService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class CompanyUserArchiveRelationshipDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_archive_discovers_integer_user_references_without_foreign_keys(): void
    {
        $company = Company::create(['name' => 'Archive Relationship Fixture', 'is_active' => true]);
        $user = User::create([
            'name' => 'Archive Target',
            'email' => 'archive-relationship-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);

        Schema::create('archive_identity_link_fixture', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // Deliberately omit foreign keys for these legacy/application-level links.
            $table->unsignedBigInteger('approved_by_user_id')->nullable();
            $table->unsignedBigInteger('operator_id')->nullable();
            $table->timestamps();
        });

        DB::table('archive_identity_link_fixture')->insert([
            'company_id' => $company->id,
            'approved_by_user_id' => $user->id,
            'operator_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('archive_unscoped_identity_fixture', function (Blueprint $table): void {
            $table->id();
            // No company_id and no foreign key: a login-only reference cannot
            // prove that this global row belongs to the current company.
            $table->unsignedBigInteger('operator_id')->nullable();
            $table->string('setting_value')->nullable();
            $table->timestamps();
        });
        DB::table('archive_unscoped_identity_fixture')->insert([
            'operator_id' => $user->id,
            'setting_value' => 'global setting',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(CompanyUserArchiveService::class);
        $method = new \ReflectionMethod($service, 'collectCompanyRecords');
        $method->setAccessible(true);
        [$records, $counts, $total, $employeeIds, $coverage] = $method->invoke(
            $service,
            $company->id,
            $user->id
        );

        self::assertSame(1, $counts['archive_identity_link_fixture'] ?? 0);
        self::assertGreaterThan(0, $total);
        self::assertSame($user->id, (int) ($records['archive_identity_link_fixture'][0]['approved_by_user_id'] ?? 0));
        self::assertSame($user->id, (int) ($records['archive_identity_link_fixture'][0]['operator_id'] ?? 0));
        self::assertContains('approved_by_user_id', $coverage['user_heuristic_columns']['archive_identity_link_fixture'] ?? []);
        self::assertContains('operator_id', $coverage['user_reference_columns']['archive_identity_link_fixture'] ?? []);
        self::assertContains('archive_unscoped_identity_fixture', $coverage['unscoped_user_reference_tables'] ?? []);
        self::assertArrayNotHasKey('archive_unscoped_identity_fixture', $records);

        $restoredUser = User::create([
            'name' => 'Restored Archive Target',
            'email' => 'restored-archive-relationship-' . uniqid() . '@example.test',
            'password' => 'test-password',
        ]);
        $restoreSnapshot = [
            'records' => $records,
            'relationship_coverage' => $coverage,
        ];
        $restoreMethod = new \ReflectionMethod(app(\App\Services\CompanyUserArchiveRestoreService::class), 'restoreRelatedRecords');
        $restoreMethod->setAccessible(true);
        $summary = $restoreMethod->invoke(
            app(\App\Services\CompanyUserArchiveRestoreService::class),
            $restoreSnapshot,
            $company->id,
            $user->id,
            $restoredUser->id
        );

        self::assertGreaterThanOrEqual(1, $summary['relinked']);
        $this->assertDatabaseHas('archive_identity_link_fixture', [
            'company_id' => $company->id,
            'approved_by_user_id' => $restoredUser->id,
            'operator_id' => $restoredUser->id,
        ]);
    }
}
