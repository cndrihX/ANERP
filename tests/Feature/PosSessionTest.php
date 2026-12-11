<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class PosSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_cash_sale_posts_receipt_and_closes_with_reconciled_cash(): void
    {
        [$company, $branch, $warehouse, $bank, $customer, $cashier, $manager, $invoice] = $this->fixture();

        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.open'), [
                'warehouse_id' => $warehouse->id, 'cash_bank_account_id' => $bank->id,
                'session_number' => 'TILL-001', 'opening_float' => 50,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $session = DB::table('pos_sessions')->where('session_number', 'TILL-001')->first();

        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.sale', $session->id), [
                'invoice_id' => $invoice->id, 'transaction_number' => 'POS-001',
                'cash_tendered' => 120, 'reference' => 'CASH-001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $transaction = DB::table('pos_transactions')->where('transaction_number', 'POS-001')->first();
        self::assertSame(110.0, (float) $transaction->amount);
        self::assertSame(120.0, (float) $transaction->cash_tendered);
        self::assertSame(10.0, (float) $transaction->change_amount);
        $receipt = DB::table('customer_receipts')->where('id', $transaction->customer_receipt_id)->first();
        self::assertSame('posted', $receipt->status);
        self::assertNotNull($receipt->journal_entry_id);
        $this->assertDatabaseHas('bank_transactions', [
            'bank_account_id' => $bank->id, 'journal_entry_id' => $receipt->journal_entry_id,
            'direction' => 'in', 'amount' => '110.00',
        ]);
        self::assertSame(160.0, (float) DB::table('pos_sessions')->where('id', $session->id)->value('expected_cash'));

        $this->actingAs($manager)->withSession($this->sessionData($company, $manager))
            ->post(route('sales.pos.close', $session->id), ['counted_cash' => 160, 'notes' => 'Till balanced'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $closed = DB::table('pos_sessions')->where('id', $session->id)->first();
        self::assertSame('closed', $closed->status);
        self::assertSame(0.0, (float) $closed->cash_variance);
    }

    public function test_pos_rejects_short_cash_and_prevents_duplicate_open_sessions(): void
    {
        [$company, $branch, $warehouse, $bank, $customer, $cashier, $manager, $invoice] = $this->fixture();
        $payload = ['warehouse_id' => $warehouse->id, 'cash_bank_account_id' => $bank->id, 'session_number' => 'TILL-002', 'opening_float' => 20];
        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.open'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $session = DB::table('pos_sessions')->where('session_number', 'TILL-002')->first();

        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.open'), array_merge($payload, ['session_number' => 'TILL-003']))->assertSessionHasErrors('session_number');
        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.sale', $session->id), [
                'invoice_id' => $invoice->id, 'transaction_number' => 'POS-SHORT',
                'cash_tendered' => 50,
            ])->assertSessionHasErrors('cash_tendered');
        $this->assertDatabaseMissing('pos_transactions', ['transaction_number' => 'POS-SHORT']);
        $this->assertDatabaseHas('pos_sessions', ['id' => $session->id, 'status' => 'open']);

        $this->actingAs($manager)->withSession($this->sessionData($company, $manager))
            ->post(route('sales.pos.close', $session->id), ['counted_cash' => 18, 'notes' => 'Cash shortage'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $closed = DB::table('pos_sessions')->where('id', $session->id)->first();
        self::assertSame(-2.0, (float) $closed->cash_variance);
        self::assertNotNull($closed->variance_journal_entry_id);
        $this->assertDatabaseHas('journal_lines', [
            'journal_entry_id' => $closed->variance_journal_entry_id,
            'account_id' => Account::where('company_id', $company->id)->where('account_code', '6590')->value('id'),
            'debit' => '2.00', 'credit' => '0.00',
        ]);
    }

    public function test_pos_eftpos_sale_posts_to_clearing_and_provider_settlement_posts_net_bank_deposit_and_fees(): void
    {
        [$company, $branch, $warehouse, $cashDrawer, $customer, $cashier, $manager, $invoice] = $this->fixture();
        $bankLedger = Account::create([
            'company_id' => $company->id, 'account_code' => '1001', 'name' => 'Operating Bank',
            'account_type' => 'asset', 'normal_balance' => 'debit', 'is_control_account' => true, 'is_active' => true,
        ]);
        $settlementBank = BankAccount::create([
            'company_id' => $company->id, 'branch_id' => $branch->id, 'account_id' => $bankLedger->id,
            'code' => 'BANK-SETTLE', 'name' => 'Operating Bank', 'currency' => 'PGK', 'is_active' => true,
        ]);

        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.open'), [
                'warehouse_id' => $warehouse->id, 'cash_bank_account_id' => $cashDrawer->id,
                'session_number' => 'TILL-EFTPOS-001', 'opening_float' => 50,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $session = DB::table('pos_sessions')->where('session_number', 'TILL-EFTPOS-001')->first();

        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.sale', $session->id), [
                'invoice_id' => $invoice->id, 'transaction_number' => 'POS-EFTPOS-001',
                'payment_method' => 'eftpos', 'eftpos_provider' => 'Example Acquirer',
                'eftpos_terminal_id' => 'TERM-LAE-01', 'eftpos_authorization_code' => 'AUTH-001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $transaction = DB::table('pos_transactions')->where('transaction_number', 'POS-EFTPOS-001')->first();
        self::assertSame('eftpos', $transaction->payment_method);
        self::assertSame(0.0, (float) $transaction->cash_tendered);
        self::assertSame(0.0, (float) $transaction->change_amount);
        $clearingBank = BankAccount::where('company_id', $company->id)->where('code', 'EFTPOS-CLEAR-'.$branch->id)->firstOrFail();
        $clearing = Account::findOrFail($clearingBank->account_id);
        self::assertSame('1160', $clearing->account_code);
        $receipt = DB::table('customer_receipts')->where('id', $transaction->customer_receipt_id)->first();
        self::assertSame($clearingBank->id, $receipt->bank_account_id);
        $this->assertDatabaseMissing('bank_transactions', ['journal_entry_id' => $receipt->journal_entry_id]);
        self::assertSame(50.0, (float) DB::table('pos_sessions')->where('id', $session->id)->value('expected_cash'));

        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.eftpos-settlements.store'), [
                'destination_bank_account_id' => $settlementBank->id,
                'settlement_reference' => 'BATCH-EFTPOS-001', 'settlement_date' => '2026-12-01',
                'fee_amount' => 2, 'eftpos_transaction_ids' => [$transaction->id],
            ])->assertRedirect()->assertSessionHasNoErrors();
        $settlement = DB::table('pos_eftpos_settlements')->where('settlement_reference', 'BATCH-EFTPOS-001')->first();
        self::assertSame(110.0, (float) $settlement->gross_amount);
        self::assertSame(2.0, (float) $settlement->fee_amount);
        self::assertSame(108.0, (float) $settlement->net_amount);

        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.eftpos-settlements.post', $settlement->id))->assertForbidden();
        $this->actingAs($manager)->withSession($this->sessionData($company, $manager))
            ->post(route('sales.pos.eftpos-settlements.post', $settlement->id))->assertRedirect()->assertSessionHasNoErrors();

        $posted = DB::table('pos_eftpos_settlements')->where('id', $settlement->id)->first();
        self::assertSame('posted', $posted->status);
        $this->assertDatabaseHas('journal_lines', [
            'journal_entry_id' => $posted->journal_entry_id, 'account_id' => $bankLedger->id,
            'debit' => '108.00', 'credit' => '0.00',
        ]);
        $this->assertDatabaseHas('journal_lines', [
            'journal_entry_id' => $posted->journal_entry_id, 'account_id' => $clearing->id,
            'debit' => '0.00', 'credit' => '110.00',
        ]);
        $merchantFees = Account::where('company_id', $company->id)->where('account_code', '6450')->firstOrFail();
        $this->assertDatabaseHas('journal_lines', [
            'journal_entry_id' => $posted->journal_entry_id, 'account_id' => $merchantFees->id,
            'debit' => '2.00', 'credit' => '0.00',
        ]);
        $this->assertDatabaseHas('bank_transactions', [
            'bank_account_id' => $settlementBank->id, 'journal_entry_id' => $posted->journal_entry_id,
            'direction' => 'in', 'amount' => '108.00',
        ]);
    }

    public function test_eftpos_transaction_cannot_be_settled_twice_or_counted_as_cash(): void
    {
        [$company, $branch, $warehouse, $cashDrawer, $customer, $cashier, $manager, $invoice] = $this->fixture();
        $bankLedger = Account::create([
            'company_id' => $company->id, 'account_code' => '1001', 'name' => 'Operating Bank',
            'account_type' => 'asset', 'normal_balance' => 'debit', 'is_control_account' => true, 'is_active' => true,
        ]);
        $settlementBank = BankAccount::create([
            'company_id' => $company->id, 'branch_id' => $branch->id, 'account_id' => $bankLedger->id,
            'code' => 'BANK-SETTLE', 'name' => 'Operating Bank', 'currency' => 'PGK', 'is_active' => true,
        ]);
        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.open'), [
                'warehouse_id' => $warehouse->id, 'cash_bank_account_id' => $cashDrawer->id,
                'session_number' => 'TILL-EFTPOS-002', 'opening_float' => 10,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $session = DB::table('pos_sessions')->where('session_number', 'TILL-EFTPOS-002')->first();
        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.sale', $session->id), [
                'invoice_id' => $invoice->id, 'transaction_number' => 'POS-EFTPOS-002',
                'payment_method' => 'eftpos', 'eftpos_provider' => 'Example Acquirer',
                'eftpos_authorization_code' => 'AUTH-002',
            ])->assertRedirect()->assertSessionHasNoErrors();
        $transaction = DB::table('pos_transactions')->where('transaction_number', 'POS-EFTPOS-002')->first();
        self::assertSame(10.0, (float) DB::table('pos_sessions')->where('id', $session->id)->value('expected_cash'));

        $payload = [
            'destination_bank_account_id' => $settlementBank->id,
            'settlement_reference' => 'BATCH-EFTPOS-002', 'settlement_date' => '2026-12-01',
            'fee_amount' => 0, 'eftpos_transaction_ids' => [$transaction->id],
        ];
        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.eftpos-settlements.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.eftpos-settlements.store'), array_merge($payload, ['settlement_reference' => 'BATCH-EFTPOS-DUPLICATE']))
            ->assertSessionHasErrors('eftpos_transaction_ids');
    }

    public function test_signed_eftpos_webhooks_are_idempotent_and_record_reversals_without_posting_accounting(): void
    {
        [$company, $branch, $warehouse, $cashDrawer, $customer, $cashier, $manager, $invoice] = $this->fixture();
        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.open'), [
                'warehouse_id' => $warehouse->id, 'cash_bank_account_id' => $cashDrawer->id,
                'session_number' => 'TILL-WEBHOOK-001', 'opening_float' => 20,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $session = DB::table('pos_sessions')->where('session_number', 'TILL-WEBHOOK-001')->first();

        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.sale', $session->id), [
                'invoice_id' => $invoice->id, 'transaction_number' => 'POS-WEBHOOK-001',
                'payment_method' => 'eftpos', 'eftpos_provider' => 'Example Acquirer',
                'eftpos_terminal_id' => 'TERM-001', 'eftpos_authorization_code' => 'AUTH-MANUAL',
            ])->assertRedirect()->assertSessionHasNoErrors();
        $transaction = DB::table('pos_transactions')->where('transaction_number', 'POS-WEBHOOK-001')->first();
        config()->set('eftpos.webhook_secrets.example-acquirer', str_repeat('s', 48));

        $payload = [
            'event_id' => 'EVT-AUTH-001', 'event_type' => 'authorization.approved',
            'pos_transaction_id' => $transaction->id, 'provider_reference' => 'ACQ-REF-001',
            'terminal_id' => 'TERM-001', 'authorization_code' => 'AUTH-001',
            'amount' => (float) $transaction->amount, 'currency' => 'PGK',
            'occurred_at' => '2026-12-01T10:15:00+10:00',
        ];
        $raw = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $url = route('webhooks.eftpos.receive', 'example-acquirer');
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_ANERP_SIGNATURE' => 'invalid'];
        $this->call('POST', $url, [], [], [], $headers, $raw)->assertUnauthorized();
        $this->assertDatabaseMissing('pos_eftpos_provider_events', ['event_id' => 'EVT-AUTH-001']);

        $headers['HTTP_X_ANERP_SIGNATURE'] = hash_hmac('sha256', $raw, str_repeat('s', 48));
        $beforeJournals = DB::table('journal_entries')->where('company_id', $company->id)->count();
        $this->call('POST', $url, [], [], [], $headers, $raw)
            ->assertOk()->assertJson(['accepted' => true, 'duplicate' => false, 'processing_status' => 'processed']);
        $this->call('POST', $url, [], [], [], $headers, $raw)
            ->assertOk()->assertJson(['accepted' => true, 'duplicate' => true, 'processing_status' => 'processed']);

        $approved = DB::table('pos_transactions')->where('id', $transaction->id)->first();
        self::assertSame('authorized', $approved->eftpos_provider_status);
        self::assertSame('ACQ-REF-001', $approved->eftpos_provider_reference);
        $this->assertDatabaseHas('pos_eftpos_provider_events', [
            'provider' => 'example-acquirer', 'event_id' => 'EVT-AUTH-001',
            'pos_transaction_id' => $transaction->id, 'signature_verified' => true,
            'processing_status' => 'processed',
        ]);

        $changedPayload = array_merge($payload, ['provider_reference' => 'DIFFERENT-REF']);
        $changedRaw = json_encode($changedPayload, JSON_UNESCAPED_SLASHES);
        $changedHeaders = ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_ANERP_SIGNATURE' => hash_hmac('sha256', $changedRaw, str_repeat('s', 48))];
        $this->call('POST', $url, [], [], [], $changedHeaders, $changedRaw)->assertStatus(409);

        $reversal = array_merge($payload, [
            'event_id' => 'EVT-REV-001', 'event_type' => 'reversal.confirmed',
            'provider_reference' => 'ACQ-REF-001',
        ]);
        $reversalRaw = json_encode($reversal, JSON_UNESCAPED_SLASHES);
        $reversalHeaders = ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_ANERP_SIGNATURE' => hash_hmac('sha256', $reversalRaw, str_repeat('s', 48))];
        $this->call('POST', $url, [], [], [], $reversalHeaders, $reversalRaw)
            ->assertOk()->assertJson(['accepted' => true, 'duplicate' => false, 'processing_status' => 'processed']);

        $reversed = DB::table('pos_transactions')->where('id', $transaction->id)->first();
        self::assertSame('reversed', $reversed->eftpos_provider_status);
        self::assertSame($beforeJournals, DB::table('journal_entries')->where('company_id', $company->id)->count());
        $this->assertDatabaseHas('pos_eftpos_provider_events', [
            'event_id' => 'EVT-REV-001', 'event_type' => 'reversal.confirmed',
            'processing_status' => 'processed',
        ]);

        $bankLedger = Account::create([
            'company_id' => $company->id, 'account_code' => '1001', 'name' => 'Settlement Bank',
            'account_type' => 'asset', 'normal_balance' => 'debit', 'is_control_account' => true, 'is_active' => true,
        ]);
        $settlementBank = BankAccount::create([
            'company_id' => $company->id, 'branch_id' => $branch->id, 'account_id' => $bankLedger->id,
            'code' => 'BANK-WEBHOOK-SETTLE', 'name' => 'Settlement Bank', 'currency' => 'PGK', 'is_active' => true,
        ]);
        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.eftpos-settlements.store'), [
                'destination_bank_account_id' => $settlementBank->id,
                'settlement_reference' => 'BATCH-WEBHOOK-REVERSED',
                'settlement_date' => '2026-12-01', 'fee_amount' => 0,
                'eftpos_transaction_ids' => [$transaction->id],
            ])->assertRedirect()->assertSessionHasErrors('eftpos_transaction_ids');
    }


    public function test_post_settlement_eftpos_reversal_requires_independent_finance_approval_and_posts_balanced_bank_debit(): void
    {
        [$company, $branch, $warehouse, $cashDrawer, $customer, $cashier, $manager, $invoice] = $this->fixture();
        $bankLedger = Account::create([
            'company_id' => $company->id, 'account_code' => '1001', 'name' => 'Operating Bank',
            'account_type' => 'asset', 'normal_balance' => 'debit', 'is_control_account' => true, 'is_active' => true,
        ]);
        $settlementBank = BankAccount::create([
            'company_id' => $company->id, 'branch_id' => $branch->id, 'account_id' => $bankLedger->id,
            'code' => 'BANK-REVERSAL', 'name' => 'Operating Bank', 'currency' => 'PGK', 'is_active' => true,
        ]);

        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.open'), [
                'warehouse_id' => $warehouse->id, 'cash_bank_account_id' => $cashDrawer->id,
                'session_number' => 'TILL-REVERSAL-001', 'opening_float' => 0,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $session = DB::table('pos_sessions')->where('session_number', 'TILL-REVERSAL-001')->first();
        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.sale', $session->id), [
                'invoice_id' => $invoice->id, 'transaction_number' => 'POS-REVERSAL-001',
                'payment_method' => 'eftpos', 'eftpos_provider' => 'Example Acquirer',
                'eftpos_authorization_code' => 'AUTH-REV-001',
            ])->assertRedirect()->assertSessionHasNoErrors();
        $transaction = DB::table('pos_transactions')->where('transaction_number', 'POS-REVERSAL-001')->first();
        $receipt = DB::table('customer_receipts')->where('id', $transaction->customer_receipt_id)->first();

        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.eftpos-settlements.store'), [
                'destination_bank_account_id' => $settlementBank->id, 'settlement_reference' => 'BATCH-REVERSAL-001',
                'settlement_date' => '2026-12-01', 'fee_amount' => 0,
                'eftpos_transaction_ids' => [$transaction->id],
            ])->assertRedirect()->assertSessionHasNoErrors();
        $settlement = DB::table('pos_eftpos_settlements')->where('settlement_reference', 'BATCH-REVERSAL-001')->first();
        $this->actingAs($manager)->withSession($this->sessionData($company, $manager))
            ->post(route('sales.pos.eftpos-settlements.post', $settlement->id))
            ->assertRedirect()->assertSessionHasNoErrors();

        config()->set('eftpos.webhook_secrets.example-acquirer', str_repeat('r', 48));
        $payload = [
            'event_id' => 'EVT-POST-SETTLEMENT-REVERSAL', 'event_type' => 'reversal.confirmed',
            'pos_transaction_id' => $transaction->id, 'provider_reference' => 'ACQ-REV-001',
            'amount' => (float) $transaction->amount, 'currency' => 'PGK',
        ];
        $raw = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $headers = ['CONTENT_TYPE' => 'application/json',
            'HTTP_X_ANERP_SIGNATURE' => hash_hmac('sha256', $raw, str_repeat('r', 48))];
        $journalCount = DB::table('journal_entries')->where('company_id', $company->id)->count();
        $this->call('POST', route('webhooks.eftpos.receive', 'example-acquirer'), [], [], [], $headers, $raw)
            ->assertOk()->assertJson(['processing_status' => 'needs_reconciliation']);
        self::assertSame($journalCount, DB::table('journal_entries')->where('company_id', $company->id)->count());
        $this->assertDatabaseHas('pos_transactions', ['id' => $transaction->id, 'eftpos_provider_status' => 'reversed_after_settlement']);

        $eventId = DB::table('pos_eftpos_provider_events')->where('event_id', 'EVT-POST-SETTLEMENT-REVERSAL')->value('id');
        $casePayload = [
            'provider_event_id' => $eventId, 'case_reference' => 'CB-CASE-001',
            'reason_code' => 'fraud', 'reason' => 'Issuer confirmed cardholder dispute',
            'evidence_reference' => 'DISPUTE-DOC-001', 'chargeback_date' => '2026-12-01',
            'amount' => 110, 'provider_fee' => 5,
        ];
        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.eftpos-reversals.store'), $casePayload)
            ->assertRedirect()->assertSessionHasNoErrors();
        $case = DB::table('pos_eftpos_reversal_cases')->where('case_reference', 'CB-CASE-001')->first();
        self::assertSame('draft', $case->status);

        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.eftpos-reversals.post', $case->id))->assertForbidden();
        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.eftpos-reversals.store'), $casePayload)->assertStatus(409);

        $this->actingAs($manager)->withSession($this->sessionData($company, $manager))
            ->post(route('sales.pos.eftpos-reversals.post', $case->id))
            ->assertRedirect()->assertSessionHasNoErrors();
        $posted = DB::table('pos_eftpos_reversal_cases')->where('id', $case->id)->first();
        self::assertSame('posted', $posted->status);
        self::assertNotNull($posted->journal_entry_id);
        self::assertNotNull($posted->bank_transaction_id);
        $clearing = Account::where('company_id', $company->id)->where('account_code', '1160')->firstOrFail();
        $fees = Account::where('company_id', $company->id)->where('account_code', '6450')->firstOrFail();
        $this->assertDatabaseHas('journal_lines', [
            'journal_entry_id' => $posted->journal_entry_id, 'account_id' => $clearing->id,
            'debit' => '110.00', 'credit' => '0.00',
        ]);
        $this->assertDatabaseHas('journal_lines', [
            'journal_entry_id' => $posted->journal_entry_id, 'account_id' => $fees->id,
            'debit' => '5.00', 'credit' => '0.00',
        ]);
        $this->assertDatabaseHas('journal_lines', [
            'journal_entry_id' => $posted->journal_entry_id, 'account_id' => $bankLedger->id,
            'debit' => '0.00', 'credit' => '115.00',
        ]);
        $this->assertDatabaseHas('bank_transactions', [
            'id' => $posted->bank_transaction_id, 'bank_account_id' => $settlementBank->id,
            'direction' => 'out', 'amount' => '115.00', 'is_reconciled' => false,
        ]);
        $this->assertDatabaseHas('customer_receipts', ['id' => $receipt->id, 'status' => 'posted']);
        self::assertSame($journalCount, DB::table('journal_entries')->where('company_id', $company->id)->count() - 1);
    }


    public function test_eftpos_reconciliation_report_is_company_and_branch_scoped_and_exports_csv(): void
    {
        [$company, $branch, $warehouse, $cashDrawer, $customer, $cashier, $manager, $invoice] = $this->fixture();
        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.open'), [
                'warehouse_id' => $warehouse->id, 'cash_bank_account_id' => $cashDrawer->id,
                'session_number' => 'TILL-RECON-001', 'opening_float' => 0,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $session = DB::table('pos_sessions')->where('session_number', 'TILL-RECON-001')->first();
        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.sale', $session->id), [
                'invoice_id' => $invoice->id, 'transaction_number' => 'POS-RECON-001',
                'payment_method' => 'eftpos', 'eftpos_provider' => 'Example Acquirer',
                'eftpos_authorization_code' => 'AUTH-RECON-001',
            ])->assertRedirect()->assertSessionHasNoErrors();

        $response = $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->get(route('finance.eftpos-reconciliation.index'));
        $response->assertOk()->assertSee('EFTPOS reconciliation')->assertSee('POS-RECON-001')
            ->assertViewHas('totals', function ($totals) {
                return $totals['unsettled_count'] === 1 && $totals['unsettled_amount'] === 110.0;
            });

        [$otherCompany, $otherBranch, $otherWarehouse, $otherDrawer, $otherCustomer, $otherCashier, $otherManager, $otherInvoice] = $this->fixture();
        $this->actingAs($otherCashier)->withSession($this->sessionData($otherCompany, $otherCashier))
            ->post(route('sales.pos.open'), [
                'warehouse_id' => $otherWarehouse->id, 'cash_bank_account_id' => $otherDrawer->id,
                'session_number' => 'TILL-OTHER-001', 'opening_float' => 0,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $otherSession = DB::table('pos_sessions')->where('session_number', 'TILL-OTHER-001')->first();
        $this->actingAs($otherCashier)->withSession($this->sessionData($otherCompany, $otherCashier))
            ->post(route('sales.pos.sale', $otherSession->id), [
                'invoice_id' => $otherInvoice->id, 'transaction_number' => 'POS-OTHER-TENANT',
                'payment_method' => 'eftpos', 'eftpos_provider' => 'Other Acquirer',
                'eftpos_authorization_code' => 'AUTH-OTHER-001',
            ])->assertRedirect()->assertSessionHasNoErrors();
        $scoped = $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->get(route('finance.eftpos-reconciliation.index'));
        $scoped->assertOk()->assertSee('POS-RECON-001')->assertDontSee('POS-OTHER-TENANT');

        $csv = $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->get(route('finance.eftpos-reconciliation.export'));
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $csvContent = $csv->streamedContent();
        self::assertStringContainsString('POS-RECON-001', $csvContent);
        self::assertStringNotContainsString('POS-OTHER-TENANT', $csvContent);
    }


    public function test_provider_adapter_normalizes_signed_callbacks_and_rejects_tampering_without_accounting_writes(): void
    {
        [$company, $branch, $warehouse, $cashDrawer, $customer, $cashier, $manager, $invoice] = $this->fixture();

        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.open'), [
                'warehouse_id' => $warehouse->id, 'cash_bank_account_id' => $cashDrawer->id,
                'session_number' => 'TILL-ADAPTER-001', 'opening_float' => 0,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $session = DB::table('pos_sessions')->where('session_number', 'TILL-ADAPTER-001')->first();
        $this->actingAs($cashier)->withSession($this->sessionData($company, $cashier))
            ->post(route('sales.pos.sale', $session->id), [
                'invoice_id' => $invoice->id, 'transaction_number' => 'POS-ADAPTER-001',
                'payment_method' => 'eftpos', 'eftpos_provider' => 'Example Acquirer',
                'eftpos_terminal_id' => 'TERM-ADAPTER-001',
                'eftpos_authorization_code' => 'AUTH-ADAPTER-MANUAL',
            ])->assertRedirect()->assertSessionHasNoErrors();
        $transaction = DB::table('pos_transactions')->where('transaction_number', 'POS-ADAPTER-001')->first();

        config()->set('eftpos.providers.example-acquirer', [
            'driver' => 'hmac_json',
            'signature_header' => 'X-Example-Signature',
            'signature_prefix' => 'sha256=',
            'field_map' => [
                'event_id' => 'event.id',
                'event_type' => 'event.code',
                'pos_transaction_id' => '',
                'pos_transaction_number' => 'payment.merchant_reference',
                'provider_reference' => 'payment.reference',
                'terminal_id' => 'terminal.id',
                'authorization_code' => 'payment.auth_code',
                'amount' => 'payment.amount',
                'currency' => 'payment.currency',
                'occurred_at' => 'event.created_at',
            ],
            'event_map' => [
                'APPROVED' => 'authorization.approved',
                'DECLINED' => 'authorization.declined',
                'REVERSED' => 'reversal.confirmed',
                'REVERSAL_FAILED' => 'reversal.failed',
            ],
        ]);
        $secret = str_repeat('provider-adapter-secret-', 2);
        config()->set('eftpos.adapter_secrets.example-acquirer', $secret);

        $providerBody = [
            'event' => [
                'id' => 'EXT-EVENT-ADAPTER-001',
                'code' => 'APPROVED',
                'created_at' => '2026-12-01T10:20:00+10:00',
            ],
            'payment' => [
                'merchant_reference' => $transaction->transaction_number,
                'reference' => 'ACQ-ADAPTER-001',
                'auth_code' => 'AUTH-ADAPTER-001',
                'amount' => (float) $transaction->amount,
                'currency' => 'PGK',
            ],
            'terminal' => ['id' => 'TERM-ADAPTER-001'],
        ];
        $raw = json_encode($providerBody, JSON_UNESCAPED_SLASHES);
        $url = route('webhooks.eftpos.adapter.receive', 'example-acquirer');
        $signature = 'sha256='.hash_hmac('sha256', $raw, $secret);
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_EXAMPLE_SIGNATURE' => $signature];

        $journalCount = DB::table('journal_entries')->where('company_id', $company->id)->count();
        $badHeaders = ['CONTENT_TYPE' => 'application/json', 'HTTP_X_EXAMPLE_SIGNATURE' => 'sha256='.str_repeat('0', 64)];
        $this->call('POST', $url, [], [], [], $badHeaders, $raw)->assertUnauthorized();
        $this->assertDatabaseMissing('pos_eftpos_provider_events', ['event_id' => 'EXT-EVENT-ADAPTER-001']);

        $this->call('POST', $url, [], [], [], $headers, $raw)
            ->assertOk()->assertJson(['accepted' => true, 'duplicate' => false, 'processing_status' => 'processed']);
        $this->call('POST', $url, [], [], [], $headers, $raw)
            ->assertOk()->assertJson(['accepted' => true, 'duplicate' => true, 'processing_status' => 'processed']);

        $updated = DB::table('pos_transactions')->where('id', $transaction->id)->first();
        self::assertSame('authorized', $updated->eftpos_provider_status);
        self::assertSame('ACQ-ADAPTER-001', $updated->eftpos_provider_reference);
        self::assertSame('AUTH-ADAPTER-001', $updated->eftpos_authorization_code);
        $this->assertDatabaseHas('pos_eftpos_provider_events', [
            'provider' => 'example-acquirer',
            'event_id' => 'EXT-EVENT-ADAPTER-001',
            'adapter_driver' => 'hmac_json',
            'adapter_version' => '1.0.0',
            'signature_verified' => true,
            'processing_status' => 'processed',
            'payload_sha256' => hash('sha256', $raw),
        ]);
        self::assertSame($journalCount, DB::table('journal_entries')->where('company_id', $company->id)->count());
    }


    public function test_tenant_eftpos_connections_encrypt_secrets_scope_callbacks_and_allow_shared_event_ids(): void
    {
        [$companyA, $branchA, $warehouseA, $bankA, $customerA, $cashierA, $ownerA, $invoiceA] = $this->fixture();
        $this->actingAs($cashierA)->withSession($this->sessionData($companyA, $cashierA))
            ->post(route('sales.pos.open'), [
                'warehouse_id' => $warehouseA->id, 'cash_bank_account_id' => $bankA->id,
                'session_number' => 'TILL-CONNECTION-A', 'opening_float' => 0,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $sessionA = DB::table('pos_sessions')->where('session_number', 'TILL-CONNECTION-A')->first();
        $this->actingAs($cashierA)->withSession($this->sessionData($companyA, $cashierA))
            ->post(route('sales.pos.sale', $sessionA->id), [
                'invoice_id' => $invoiceA->id, 'transaction_number' => 'POS-TENANT-SHARED',
                'payment_method' => 'eftpos', 'eftpos_provider' => 'Example Acquirer',
                'eftpos_authorization_code' => 'AUTH-TENANT-A',
            ])->assertRedirect()->assertSessionHasNoErrors();
        $transactionA = DB::table('pos_transactions')->where('transaction_number', 'POS-TENANT-SHARED')
            ->where('company_id', $companyA->id)->firstOrFail();

        [$companyB, $branchB, $warehouseB, $bankB, $customerB, $cashierB, $ownerB, $invoiceB] = $this->fixture();
        $this->actingAs($cashierB)->withSession($this->sessionData($companyB, $cashierB))
            ->post(route('sales.pos.open'), [
                'warehouse_id' => $warehouseB->id, 'cash_bank_account_id' => $bankB->id,
                'session_number' => 'TILL-CONNECTION-B', 'opening_float' => 0,
            ])->assertRedirect()->assertSessionHasNoErrors();
        $sessionB = DB::table('pos_sessions')->where('session_number', 'TILL-CONNECTION-B')->first();
        $this->actingAs($cashierB)->withSession($this->sessionData($companyB, $cashierB))
            ->post(route('sales.pos.sale', $sessionB->id), [
                'invoice_id' => $invoiceB->id, 'transaction_number' => 'POS-TENANT-SHARED',
                'payment_method' => 'eftpos', 'eftpos_provider' => 'Example Acquirer',
                'eftpos_authorization_code' => 'AUTH-TENANT-B',
            ])->assertRedirect()->assertSessionHasNoErrors();
        $transactionB = DB::table('pos_transactions')->where('transaction_number', 'POS-TENANT-SHARED')
            ->where('company_id', $companyB->id)->firstOrFail();

        $fieldMap = json_encode([
            'event_id' => 'event.id', 'event_type' => 'event.code',
            'pos_transaction_id' => 'payment.anerp_transaction_id', 'pos_transaction_number' => '',
            'provider_reference' => 'payment.reference', 'terminal_id' => 'terminal.id',
            'authorization_code' => 'payment.auth_code', 'amount' => 'payment.amount',
            'currency' => 'payment.currency', 'occurred_at' => 'event.created_at',
        ]);
        $eventMap = json_encode([
            'APPROVED' => 'authorization.approved', 'DECLINED' => 'authorization.declined',
            'REVERSED' => 'reversal.confirmed', 'REVERSAL_FAILED' => 'reversal.failed',
        ]);
        $secretA = str_repeat('tenant-a-secret-', 3);
        $secretB = str_repeat('tenant-b-secret-', 3);

        $connectionPayload = [
            'display_name' => 'Example Acquirer',
            'provider_code' => 'example-acquirer',
            'branch_id' => $branchA->id,
            'signature_header' => 'X-Example-Signature',
            'signature_prefix' => 'sha256=',
            'field_map' => $fieldMap,
            'event_map' => $eventMap,
        ];

        $unsafeMap = json_decode($fieldMap, true);
        $unsafeMap['provider_reference'] = 'payment.card.pan';
        $invalidPayload = array_merge($connectionPayload, [
            'secret' => $secretA,
            'field_map' => json_encode($unsafeMap),
        ]);
        $invalidResponse = $this->actingAs($ownerA)->withSession($this->sessionData($companyA, $ownerA))
            ->post(route('settings.eftpos-providers.store'), $invalidPayload)
            ->assertSessionHasErrors('field_map');
        $flashedInput = $invalidResponse->getSession()->get('_old_input', []);
        self::assertArrayNotHasKey('secret', $flashedInput);

        $responseA = $this->actingAs($ownerA)->withSession($this->sessionData($companyA, $ownerA))
            ->post(route('settings.eftpos-providers.store'), $connectionPayload + ['secret' => $secretA])
            ->assertRedirect()->assertSessionHasNoErrors();
        $urlA = $responseA->getSession()->get('eftpos_endpoint_url');
        self::assertNotEmpty($urlA);
        $endpointA = basename(parse_url($urlA, PHP_URL_PATH));

        $connectionPayload['branch_id'] = $branchB->id;
        $responseB = $this->actingAs($ownerB)->withSession($this->sessionData($companyB, $ownerB))
            ->post(route('settings.eftpos-providers.store'), $connectionPayload + ['secret' => $secretB])
            ->assertRedirect()->assertSessionHasNoErrors();
        $urlB = $responseB->getSession()->get('eftpos_endpoint_url');
        self::assertNotEmpty($urlB);
        $endpointB = basename(parse_url($urlB, PHP_URL_PATH));
        self::assertNotSame($endpointA, $endpointB);

        $storedA = DB::table('pos_eftpos_provider_connections')->where('company_id', $companyA->id)->first();
        self::assertSame(hash('sha256', $endpointA), $storedA->endpoint_key_hash);
        self::assertNotSame($secretA, $storedA->secret_ciphertext);
        self::assertSame($secretA, \Illuminate\Support\Facades\Crypt::decryptString($storedA->secret_ciphertext));

        $this->actingAs($ownerA)->withSession($this->sessionData($companyA, $ownerA))
            ->post(route('settings.eftpos-providers.certify', $storedA->id))
            ->assertRedirect();
        $this->assertDatabaseHas('pos_eftpos_provider_connections', [
            'id' => $storedA->id, 'certification_status' => 'passed',
        ]);

        $settingsPage = $this->actingAs($ownerA)->withSession($this->sessionData($companyA, $ownerA))
            ->get(route('settings.eftpos-providers.index'))->assertOk()->assertSee('Example Acquirer');
        $settingsPage->assertDontSee($secretA)->assertDontSee($storedA->secret_ciphertext)->assertDontSee($endpointA);

        $providerBody = function (int $transactionId): array {
            return [
                'event' => ['id' => 'SHARED-PROVIDER-EVENT-001', 'code' => 'APPROVED',
                    'created_at' => '2026-12-01T10:20:00+10:00'],
                'payment' => ['anerp_transaction_id' => $transactionId, 'reference' => 'ACQ-TENANT-001',
                    'auth_code' => 'AUTH-TENANT-001', 'amount' => 110, 'currency' => 'PGK'],
                'terminal' => ['id' => 'TERM-TENANT-001'],
            ];
        };
        $send = function (string $url, string $secret, int $transactionId) use ($providerBody) {
            $raw = json_encode($providerBody($transactionId), JSON_UNESCAPED_SLASHES);
            return $this->call('POST', $url, [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_EXAMPLE_SIGNATURE' => 'sha256='.hash_hmac('sha256', $raw, $secret),
            ], $raw);
        };

        $callbackA = route('webhooks.eftpos.connection.receive', ['endpointKey' => $endpointA]);
        $callbackB = route('webhooks.eftpos.connection.receive', ['endpointKey' => $endpointB]);

        // An endpoint belonging to company A cannot mutate company B's POS transaction.
        $send($callbackA, $secretA, (int) $transactionB->id)->assertNotFound();
        $this->assertDatabaseMissing('pos_eftpos_provider_events', [
            'company_id' => $companyA->id, 'event_id' => 'SHARED-PROVIDER-EVENT-001',
        ]);

        $send($callbackA, $secretA, (int) $transactionA->id)->assertOk()
            ->assertJson(['accepted' => true, 'duplicate' => false, 'processing_status' => 'processed']);
        // Different tenant, same acquirer/provider and external event ID: this is a separate event.
        $send($callbackB, $secretB, (int) $transactionB->id)->assertOk()
            ->assertJson(['accepted' => true, 'duplicate' => false, 'processing_status' => 'processed']);

        $this->assertDatabaseHas('pos_eftpos_provider_events', [
            'company_id' => $companyA->id, 'provider' => 'example-acquirer',
            'event_id' => 'SHARED-PROVIDER-EVENT-001', 'pos_transaction_id' => $transactionA->id,
        ]);
        $this->assertDatabaseHas('pos_eftpos_provider_events', [
            'company_id' => $companyB->id, 'provider' => 'example-acquirer',
            'event_id' => 'SHARED-PROVIDER-EVENT-001', 'pos_transaction_id' => $transactionB->id,
        ]);
        $this->assertDatabaseHas('pos_transactions', ['id' => $transactionA->id, 'eftpos_provider_status' => 'authorized']);
        $this->assertDatabaseHas('pos_transactions', ['id' => $transactionB->id, 'eftpos_provider_status' => 'authorized']);
        $this->assertDatabaseHas('pos_eftpos_provider_connections', [
            'id' => $storedA->id, 'last_event_id' => 'SHARED-PROVIDER-EVENT-001',
            'last_processing_status' => 'processed',
        ]);
    }

    private function fixture(): array
    {
        $company = Company::create(['name' => 'POS Co', 'is_active' => true]);
        $branch = Branch::create(['company_id' => $company->id, 'code' => 'LAE', 'name' => 'Lae', 'is_active' => true]);
        $warehouse = Warehouse::create(['company_id' => $company->id, 'branch_id' => $branch->id, 'code' => 'POS-WH', 'name' => 'POS Warehouse', 'is_active' => true]);
        $bankLedger = Account::create(['company_id' => $company->id, 'account_code' => '1000', 'name' => 'Cash drawer', 'account_type' => 'asset', 'normal_balance' => 'debit', 'is_control_account' => true, 'is_active' => true]);
        $ar = Account::create(['company_id' => $company->id, 'account_code' => '1100', 'name' => 'Accounts receivable', 'account_type' => 'asset', 'normal_balance' => 'debit', 'is_control_account' => true, 'is_active' => true]);
        $revenue = Account::create(['company_id' => $company->id, 'account_code' => '4000', 'name' => 'Sales revenue', 'account_type' => 'income', 'normal_balance' => 'credit', 'is_control_account' => false, 'is_active' => true]);
        $gst = Account::create(['company_id' => $company->id, 'account_code' => '2100', 'name' => 'GST output', 'account_type' => 'liability', 'normal_balance' => 'credit', 'is_control_account' => false, 'is_active' => true]);
        $bank = BankAccount::create(['company_id' => $company->id, 'branch_id' => $branch->id, 'account_id' => $bankLedger->id, 'code' => 'CASH-01', 'name' => 'Main Till', 'currency' => 'PGK', 'is_active' => true]);
        $customer = Customer::create(['company_id' => $company->id, 'code' => 'POS-CUST', 'name' => 'POS Customer', 'is_active' => true]);
        $cashier = $this->owner($company, 'pos-cashier');
        $manager = $this->owner($company, 'pos-manager');
        $journal = JournalEntry::create([
            'company_id' => $company->id, 'branch_id' => $branch->id, 'journal_number' => 'INV-POS-001',
            'journal_date' => '2026-11-28', 'source' => 'customer_invoice', 'status' => 'posted',
            'description' => 'POS test invoice', 'created_by' => $cashier->id, 'posted_by' => $manager->id, 'posted_at' => now(),
        ]);
        $invoice = CustomerInvoice::create([
            'company_id' => $company->id, 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'revenue_account_id' => $revenue->id, 'journal_entry_id' => $journal->id,
            'invoice_number' => 'INV-POS-001', 'invoice_date' => '2026-11-28',
            'amount' => 110, 'net_amount' => 100, 'gst_treatment' => 'standard',
            'gst_rate' => 10, 'gst_amount' => 10, 'currency' => 'PGK',
            'description' => 'POS test invoice', 'status' => 'posted',
            'created_by' => $cashier->id, 'posted_by' => $manager->id, 'posted_at' => now(),
        ]);
        JournalLine::create(['journal_entry_id' => $journal->id, 'account_id' => $ar->id, 'description' => 'AR', 'debit' => 110, 'credit' => 0]);
        JournalLine::create(['journal_entry_id' => $journal->id, 'account_id' => $revenue->id, 'description' => 'Revenue', 'debit' => 0, 'credit' => 100]);
        JournalLine::create(['journal_entry_id' => $journal->id, 'account_id' => $gst->id, 'description' => 'GST', 'debit' => 0, 'credit' => 10]);
        return [$company, $branch, $warehouse, $bank, $customer, $cashier, $manager, $invoice];
    }

    private function owner(Company $company, string $label): User
    {
        $user = User::create(['name' => $label, 'email' => $label.'-'.uniqid().'@example.test', 'password' => 'password']);
        $user->forceFill(['mfa_enabled_at' => now(), 'mfa_secret' => 'encrypted-test-secret'])->save();
        $user->companies()->attach($company->id, ['role_code' => 'owner', 'is_active' => true]);
        return $user;
    }

    private function sessionData(Company $company, User $user): array
    {
        return ['active_company_id' => $company->id, 'mfa_verified_user_id' => $user->id];
    }
}
