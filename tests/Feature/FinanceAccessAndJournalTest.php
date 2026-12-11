<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\JournalEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class FinanceAccessAndJournalTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_members_without_finance_role_cannot_access_finance_workspace(): void
    {
        [$company, $viewer, $creator, $approver, $cash, $expense] = $this->fixture();

        $this->actingAs($viewer)->withSession($this->sessionData($company))
            ->get(route('finance.index'))->assertForbidden();
        $this->actingAs($creator)->withSession($this->sessionData($company))
            ->get(route('finance.index'))->assertOk();
    }

    public function test_balanced_journal_requires_independent_posting_and_rechecks_active_accounts(): void
    {
        [$company, $viewer, $creator, $approver, $cash, $expense] = $this->fixture();

        $this->actingAs($creator)->withSession($this->sessionData($company))
            ->post(route('finance.journals.store'), [
                'journal_date' => '2026-12-01', 'description' => 'Balanced journal',
                'lines' => [
                    ['account_id' => $expense->id, 'debit' => 100, 'credit' => 0],
                    ['account_id' => $cash->id, 'debit' => 0, 'credit' => 100],
                ],
            ])->assertRedirect()->assertSessionHasNoErrors();

        $journal = JournalEntry::where('company_id', $company->id)->where('source', 'manual')->firstOrFail();
        $this->actingAs($creator)->withSession($this->sessionData($company))
            ->post(route('finance.journals.post', $journal->id))->assertForbidden();

        $this->actingAs($approver)->withSession($this->sessionData($company))
            ->post(route('finance.journals.post', $journal->id))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('journal_entries', ['id' => $journal->id, 'status' => 'posted']);

        Account::whereKey($expense->id)->update(['is_active' => false]);
        $this->actingAs($creator)->withSession($this->sessionData($company))
            ->post(route('finance.journals.store'), [
                'journal_date' => '2026-12-02', 'description' => 'Inactive account journal',
                'lines' => [
                    ['account_id' => $expense->id, 'debit' => 10, 'credit' => 0],
                    ['account_id' => $cash->id, 'debit' => 0, 'credit' => 10],
                ],
            ])->assertSessionHasErrors('lines.0.account_id');
    }

    private function fixture(): array
    {
        $company = Company::create(['name' => 'Finance Access Co', 'is_active' => true]);
        $viewer = $this->member($company, 'employee', 'finance-viewer');
        $creator = $this->member($company, 'finance_manager', 'finance-creator');
        $approver = $this->member($company, 'finance_hod', 'finance-hod-approver');

        $cash = Account::create([
            'company_id' => $company->id, 'account_code' => '1000', 'name' => 'Cash at bank',
            'account_type' => 'asset', 'normal_balance' => 'debit', 'is_control_account' => true, 'is_active' => true,
        ]);
        $expense = Account::create([
            'company_id' => $company->id, 'account_code' => '6400', 'name' => 'General operating expense',
            'account_type' => 'expense', 'normal_balance' => 'debit', 'is_control_account' => false, 'is_active' => true,
        ]);

        return [$company, $viewer, $creator, $approver, $cash, $expense];
    }

    private function member(Company $company, string $role, string $label): User
    {
        $user = User::create([
            'name' => $label, 'email' => $label.'-'.uniqid().'@example.test', 'password' => 'password',
        ]);
        $user->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'test-encrypted-secret'])->save();
        $user->companies()->attach($company->id, ['role_code' => $role, 'is_active' => true]);
        return $user;
    }

    private function sessionData(Company $company): array
    {
        return ['active_company_id' => $company->id, 'mfa_verified_user_id' => auth()->id()];
    }
}
