<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\SandboxExpirationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SandboxExpirationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_expired_sandbox_revokes_access_but_preserves_proposal_snapshot(): void
    {
        $company = Company::create([
            'name' => 'Expired Preview Company',
            'is_active' => true,
            'is_sandbox' => true,
            'preview_domain' => 'expired-' . Str::lower(Str::random(8)) . '.test',
            'sandbox_expires_at' => now()->subDay(),
            'sandbox_status' => 'active',
        ]);
        $user = User::create([
            'name' => 'Preview Admin',
            'email' => 'preview-' . Str::lower(Str::random(8)) . '@example.test',
            'password' => 'test-password',
        ]);

        DB::table('company_user')->insert([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'role_code' => 'owner',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('company_user_sessions')->insert([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'session_id' => 'sandbox-session-' . Str::random(12),
            'last_activity' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $proposalId = (string) Str::uuid();
        DB::table('org_architecture_proposals')->insert([
            'id' => $proposalId,
            'company_id' => $company->id,
            'proposal_number' => 'PROP-' . Str::upper(Str::random(10)),
            'status' => 'draft',
            'graph_snapshot' => json_encode(['nodes' => [], 'edges' => []], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = app(SandboxExpirationService::class)->expireDue();

        self::assertSame(['expired' => 1, 'skipped' => 0], $result);
        self::assertFalse((bool) $company->fresh()->is_active);
        self::assertSame('expired', $company->fresh()->sandbox_status);
        self::assertFalse((bool) DB::table('company_user')->where('company_id', $company->id)->value('is_active'));
        self::assertNotNull(DB::table('company_user_sessions')->where('company_id', $company->id)->value('revoked_at'));
        self::assertDatabaseHas('org_architecture_proposals', ['id' => $proposalId, 'company_id' => $company->id]);
    }

    public function test_paid_sandbox_is_not_expired_by_the_cleanup_job(): void
    {
        $company = Company::create([
            'name' => 'Paid Preview Company',
            'is_active' => true,
            'is_sandbox' => true,
            'preview_domain' => 'paid-' . Str::lower(Str::random(8)) . '.test',
            'sandbox_expires_at' => now()->subDay(),
            'sandbox_status' => 'active',
        ]);
        $proposalId = (string) Str::uuid();
        DB::table('org_architecture_proposals')->insert([
            'id' => $proposalId,
            'company_id' => $company->id,
            'proposal_number' => 'PROP-' . Str::upper(Str::random(10)),
            'status' => 'approved',
            'graph_snapshot' => json_encode(['nodes' => [], 'edges' => []], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('license_invoices')->insert([
            'id' => (string) Str::uuid(),
            'company_id' => $company->id,
            'proposal_id' => $proposalId,
            'invoice_number' => 'INV-' . Str::upper(Str::random(10)),
            'payment_reference' => 'PAY-' . Str::upper(Str::random(10)),
            'currency' => 'PGK',
            'subtotal' => 100,
            'gst_rate' => 0,
            'gst_amount' => 0,
            'total_amount' => 100,
            'status' => 'paid',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $result = app(SandboxExpirationService::class)->expireDue();

        self::assertSame(['expired' => 0, 'skipped' => 1], $result);
        self::assertTrue((bool) $company->fresh()->is_active);
        self::assertSame('active', $company->fresh()->sandbox_status);
    }
}
