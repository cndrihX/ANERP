<?php

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AuditAppendOnlyTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_trigger_rejects_updates_to_audit_events(): void
    {
        $company = Company::create(['name' => 'Audit Immutability Co', 'is_active' => true]);
        $id = DB::table('audit_events')->insertGetId([
            'company_id' => $company->id,
            'event' => 'APPEND ONLY REGRESSION TEST',
            'auditable_type' => 'test',
            'auditable_id' => 1,
            'after_data' => json_encode(['state' => 'original'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        try {
            DB::transaction(function () use ($id): void {
                DB::table('audit_events')->where('id', $id)->update([
                    'event' => 'MUTATED',
                ]);
            });
            self::fail('The PostgreSQL append-only trigger allowed an UPDATE.');
        } catch (QueryException $exception) {
            self::assertStringContainsString('append-only', strtolower($exception->getMessage()));
        }

        $this->assertDatabaseHas('audit_events', [
            'id' => $id,
            'event' => 'APPEND ONLY REGRESSION TEST',
        ]);
    }

    public function test_database_trigger_rejects_deletes_from_audit_events(): void
    {
        $company = Company::create(['name' => 'Audit Delete Protection Co', 'is_active' => true]);
        $id = DB::table('audit_events')->insertGetId([
            'company_id' => $company->id,
            'event' => 'APPEND ONLY DELETE TEST',
            'auditable_type' => 'test',
            'auditable_id' => 2,
            'created_at' => now(),
        ]);

        try {
            DB::transaction(function () use ($id): void {
                DB::table('audit_events')->where('id', $id)->delete();
            });
            self::fail('The PostgreSQL append-only trigger allowed a DELETE.');
        } catch (QueryException $exception) {
            self::assertStringContainsString('append-only', strtolower($exception->getMessage()));
        }

        $this->assertDatabaseHas('audit_events', [
            'id' => $id,
            'event' => 'APPEND ONLY DELETE TEST',
        ]);
    }
}
