<?php

namespace Tests\Feature;

use App\Http\Controllers\FinanceController;
use App\Models\Company;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class FinanceJournalCrudPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_journal_post_cannot_bypass_journals_submodule_update_permission(): void
    {
        $company = Company::create(['name' => 'Journal CRUD Permission Test', 'is_active' => true]);
        $creator = $this->user($company, 'owner', 'journal-creator-' . uniqid(), ['*']);
        $poster = $this->user($company, 'journal_poster_without_crud', 'journal-poster-' . uniqid(), [
            'finance.view',
            'finance.create',
            'finance.post',
            // This test role has an explicitly configured CRUD set. Without
            // this marker the legacy migration intentionally derives CRUD
            // defaults from finance.post and would add the Update grant.
            'crud.configured',
            // Deliberately omit crud.finance.journals.update.
        ]);

        $journal = JournalEntry::create([
            'company_id' => $company->id,
            'journal_number' => 'QA-JV-' . strtoupper(str()->random(8)),
            'journal_date' => now()->toDateString(),
            'source' => 'manual',
            'status' => 'draft',
            'description' => 'Submodule permission regression',
            'created_by' => $creator->id,
        ]);

        $request = Request::create('/finance/journals/' . $journal->id . '/post', 'POST');
        $request->attributes->set('activeCompany', $company);
        $request->setUserResolver(static fn () => $poster);

        try {
            app(FinanceController::class)->postJournal($request, (int) $journal->id);
            self::fail('Journal posting bypassed crud.finance.journals.update.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }

        $this->assertDatabaseHas('journal_entries', [
            'id' => $journal->id,
            'company_id' => $company->id,
            'created_by' => $creator->id,
            'status' => 'draft',
            'posted_by' => null,
        ]);

        // Even a Company Owner must not self-post their own journal.
        $creatorRequest = Request::create('/finance/journals/' . $journal->id . '/post', 'POST');
        $creatorRequest->attributes->set('activeCompany', $company);
        $creatorRequest->setUserResolver(static fn () => $creator);
        try {
            app(FinanceController::class)->postJournal($creatorRequest, (int) $journal->id);
            self::fail('The journal creator was able to post their own journal.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }

        $this->assertDatabaseHas('journal_entries', [
            'id' => $journal->id,
            'status' => 'draft',
            'posted_by' => null,
        ]);
    }

    private function user(Company $company, string $roleCode, string $email, array $permissions): User
    {
        DB::table('company_roles')->insert([
            'company_id' => $company->id,
            'role_code' => $roleCode,
            'name' => $roleCode,
            'description' => 'Journal posting permission test.',
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            'is_system' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::create([
            'name' => $roleCode,
            'email' => $email . '@example.test',
            'password' => 'test-password',
        ]);
        $user->companies()->attach($company->id, [
            'role_code' => $roleCode,
            'is_active' => true,
        ]);

        return $user;
    }
}
