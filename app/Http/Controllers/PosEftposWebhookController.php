<?php

namespace App\Http\Controllers;

use App\Services\Eftpos\EftposProviderAdapterRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PosEftposWebhookController extends Controller
{
    private const EVENT_TYPES = [
        'authorization.approved' => 'authorized',
        'authorization.declined' => 'declined',
        'reversal.confirmed' => 'reversed',
        'reversal.failed' => 'reversal_failed',
    ];

    public function receive(Request $request, string $provider)
    {
        $provider = Str::slug($provider);
        abort_if($provider === '', 404);

        $secrets = config('eftpos.webhook_secrets', []);
        $secret = is_array($secrets) ? ($secrets[$provider] ?? null) : null;
        abort_unless(is_string($secret) && strlen($secret) >= 32, 503,
            'EFTPOS webhook integration is not configured for this provider.');

        $raw = $request->getContent();
        $signature = (string) $request->header('X-ANERP-Signature', '');
        $expected = hash_hmac('sha256', $raw, $secret);
        abort_unless($signature !== '' && hash_equals($expected,
            strtolower(str_replace('sha256=', '', $signature))), 401, 'Invalid EFTPOS webhook signature.');

        return $this->acceptNormalized($provider, $this->decodePayload($raw), hash('sha256', $raw),
            'anerp_hmac_contract', '1.0.0');
    }

    public function receiveAdapted(Request $request, string $provider, EftposProviderAdapterRegistry $registry)
    {
        $provider = Str::slug($provider);
        abort_if($provider === '', 404);

        $raw = $request->getContent();
        $configuration = $registry->configuration($provider);
        $adapter = $registry->resolveConfiguration($configuration);
        $event = $adapter->normalize($raw, $request->headers->all(),
            $configuration, $registry->secret($provider));
        $payload = $this->resolveMerchantReference($provider, $event->payload);

        return $this->acceptNormalized($provider, $payload, $event->payloadHash,
            $event->adapterDriver, $event->adapterVersion);
    }

    /**
     * Resolve a company-specific callback endpoint using its opaque key. Only
     * the endpoint-key hash is stored, and the signing secret is encrypted.
     */
    public function receiveConnection(Request $request, string $endpointKey, EftposProviderAdapterRegistry $registry)
    {
        abort_if(strlen($endpointKey) < 40 || strlen($endpointKey) > 100, 404);
        $connection = DB::table('pos_eftpos_provider_connections as connections')
            ->join('companies', 'companies.id', '=', 'connections.company_id')
            ->where('connections.endpoint_key_hash', hash('sha256', $endpointKey))
            ->where('connections.is_active', true)
            ->where('companies.is_active', true)
            ->whereNull('companies.deleted_at')
            ->select('connections.*')
            ->first();
        abort_unless($connection, 404, 'EFTPOS callback endpoint is unavailable.');
        if ($connection->branch_id !== null) {
            $activeBranch = DB::table('branches')->where('id', $connection->branch_id)
                ->where('company_id', $connection->company_id)->where('is_active', true)->exists();
            abort_unless($activeBranch, 404, 'EFTPOS callback endpoint is unavailable.');
        }

        $configuration = json_decode($connection->configuration, true);
        abort_unless(is_array($configuration), 503, 'EFTPOS provider configuration is invalid.');

        try {
            $secret = Crypt::decryptString($connection->secret_ciphertext);
        } catch (\Throwable $exception) {
            report($exception);
            abort(503, 'EFTPOS provider credentials cannot be decrypted.');
        }

        $raw = $request->getContent();
        abort_if(strlen($raw) > 65536, 413, 'EFTPOS provider callback payload exceeds the 64 KiB limit.');
        $adapter = $registry->resolveConfiguration($configuration + ['driver' => $connection->driver]);
        $event = $adapter->normalize($raw, $request->headers->all(), $configuration, $secret);
        $payload = $this->resolveMerchantReference(
            $connection->provider_code,
            $event->payload,
            (int) $connection->company_id,
            $connection->branch_id === null ? null : (int) $connection->branch_id,
        );

        return $this->acceptNormalized(
            $connection->provider_code,
            $payload,
            $event->payloadHash,
            $event->adapterDriver,
            $event->adapterVersion,
            (int) $connection->company_id,
            $connection->branch_id === null ? null : (int) $connection->branch_id,
            (int) $connection->id,
        );
    }

    private function resolveMerchantReference(
        string $provider,
        array $payload,
        ?int $companyId = null,
        ?int $branchId = null,
    ): array {
        if (!empty($payload['pos_transaction_id']) || empty($payload['pos_transaction_number'])) {
            return $payload;
        }

        $candidates = DB::table('pos_transactions')
            ->where('transaction_number', (string) $payload['pos_transaction_number'])
            ->where('payment_method', 'eftpos')
            ->when($companyId, fn ($query) => $query->where('company_id', $companyId))
            ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->get(['id', 'eftpos_provider']);

        $matches = $candidates->filter(
            fn ($candidate) => Str::slug((string) $candidate->eftpos_provider) === $provider
        );
        abort_unless($matches->count() === 1, 404,
            'The provider merchant reference does not identify exactly one ANERP EFTPOS transaction.');

        $payload['pos_transaction_id'] = (int) $matches->first()->id;

        return $payload;
    }

    private function decodePayload(string $raw): array
    {
        $payload = json_decode($raw, true);
        if (!is_array($payload) || array_is_list($payload)) {
            throw ValidationException::withMessages(['payload' => 'Webhook body must be a valid JSON object.']);
        }

        return $payload;
    }

    private function acceptNormalized(
        string $provider,
        array $payload,
        string $hash,
        string $adapterDriver,
        string $adapterVersion,
        ?int $companyId = null,
        ?int $branchId = null,
        ?int $connectionId = null,
    ) {
        $data = validator($payload, [
            'event_id' => ['required', 'string', 'max:160'],
            'event_type' => ['required', 'string', 'in:authorization.approved,authorization.declined,reversal.confirmed,reversal.failed'],
            'pos_transaction_id' => ['required', 'integer', 'min:1'],
            'pos_transaction_number' => ['nullable', 'string', 'max:80'],
            'provider_reference' => ['nullable', 'string', 'max:120'],
            'terminal_id' => ['nullable', 'string', 'max:80'],
            'authorization_code' => ['nullable', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['required', 'string', 'size:3'],
            'occurred_at' => ['nullable', 'date'],
        ])->validate();

        $request = request();
        $result = DB::transaction(function () use (
            $provider, $data, $hash, $adapterDriver, $adapterVersion, $companyId, $branchId, $request
        ) {
            $transaction = DB::table('pos_transactions')
                ->where('id', $data['pos_transaction_id'])
                ->where('payment_method', 'eftpos')
                ->when($companyId, fn ($query) => $query->where('company_id', $companyId))
                ->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
                ->lockForUpdate()->first();
            abort_unless($transaction, 404, 'The referenced ANERP EFTPOS transaction was not found in this provider connection scope.');

            $resolvedCompanyId = (int) $transaction->company_id;
            $existing = DB::table('pos_eftpos_provider_events')
                ->where('company_id', $resolvedCompanyId)
                ->where('provider', $provider)->where('event_id', $data['event_id'])
                ->lockForUpdate()->first();
            if ($existing) {
                abort_unless(hash_equals($existing->payload_sha256, $hash), 409,
                    'This provider event ID was already used with a different payload.');
                DB::table('audit_events')->insert([
                    'company_id' => $resolvedCompanyId,
                    'user_id' => null,
                    'event' => 'SYSTEM EFTPOS PROVIDER EVENT [duplicate]',
                    'module_key' => 'finance',
                    'submodule_key' => 'eftpos',
                    'action_key' => 'receive',
                    'outcome' => 'duplicate',
                    'http_method' => 'POST',
                    'route_name' => $request->route()?->getName() ?: 'eftpos.webhook',
                    'actor_role_code' => 'system:eftpos_provider',
                    'actor_branch_id' => $transaction->branch_id,
                    'user_agent' => substr((string) $request->userAgent(), 0, 500),
                    'auditable_type' => 'pos_eftpos_provider_events',
                    'auditable_id' => $existing->id,
                    'before_data' => json_encode(['provider_status' => $transaction->eftpos_provider_status]),
                    'after_data' => json_encode([
                        'provider' => $provider,
                        'provider_event_id' => $data['event_id'],
                        'event_type' => $data['event_type'],
                        'pos_transaction_id' => (int) $transaction->id,
                        'payload_sha256' => $hash,
                        'signature_verified' => true,
                        'duplicate' => true,
                        'processing_status' => $existing->processing_status,
                        'accounting_changed' => false,
                    ], JSON_THROW_ON_ERROR),
                    'ip_address' => $request->ip(),
                    'created_at' => now(),
                ]);
                return ['duplicate' => true, 'processing_status' => $existing->processing_status];
            }
            abort_unless(Str::slug((string) $transaction->eftpos_provider) === $provider, 409,
                'Webhook provider does not match the POS transaction provider.');
            if (!empty($data['pos_transaction_number'])) {
                abort_unless(hash_equals((string) $transaction->transaction_number, (string) $data['pos_transaction_number']), 409,
                    'Provider merchant reference does not match the resolved ANERP transaction.');
            }
            if (isset($data['amount']) && abs((float) $data['amount'] - (float) $transaction->amount) > 0.009) {
                abort(409, 'Provider event amount does not match the posted POS transaction.');
            }
            if (isset($data['currency']) && strtoupper($data['currency']) !== 'PGK') {
                abort(422, 'ANERP POS EFTPOS callbacks currently accept PGK transactions only.');
            }

            $nextStatus = self::EVENT_TYPES[$data['event_type']];
            $currentStatus = $transaction->eftpos_provider_status;
            $needsReconciliation = $data['event_type'] === 'authorization.declined';
            if ($data['event_type'] === 'reversal.confirmed') {
                $settled = DB::table('pos_eftpos_settlement_lines as lines')
                    ->join('pos_eftpos_settlements as settlements', 'settlements.id', '=', 'lines.pos_eftpos_settlement_id')
                    ->where('lines.pos_transaction_id', $transaction->id)
                    ->where('settlements.status', 'posted')->exists();
                if ($settled) {
                    $nextStatus = 'reversed_after_settlement';
                    $needsReconciliation = true;
                }
            }
            if (in_array($currentStatus, ['reversed', 'reversed_after_settlement'], true)
                && !in_array($nextStatus, ['reversed', 'reversed_after_settlement'], true)) {
                abort(409, 'A reversed EFTPOS transaction cannot transition back to an authorization state.');
            }
            if ($currentStatus === 'declined' && $nextStatus === 'authorized') {
                abort(409, 'A declined EFTPOS transaction cannot be authorized by a later callback.');
            }

            $now = now();
            $providerEventId = DB::table('pos_eftpos_provider_events')->insertGetId([
                'company_id' => $resolvedCompanyId,
                'provider' => $provider,
                'event_id' => $data['event_id'],
                'pos_transaction_id' => $transaction->id,
                'transaction_number' => $transaction->transaction_number,
                'event_type' => $data['event_type'],
                'provider_reference' => $data['provider_reference'] ?? null,
                'event_status' => $nextStatus,
                'amount' => $data['amount'] ?? null,
                'currency' => isset($data['currency']) ? strtoupper($data['currency']) : null,
                'payload_sha256' => $hash,
                'signature_verified' => true,
                'adapter_driver' => $adapterDriver,
                'adapter_version' => $adapterVersion,
                'processing_status' => $needsReconciliation ? 'needs_reconciliation' : 'processed',
                'processing_message' => $needsReconciliation
                    ? 'Provider reported a decline or a reversal after settlement. Finance reconciliation is required; no accounting entries were changed.'
                    : 'Verified provider event recorded. Accounting was not changed by the webhook.',
                'provider_occurred_at' => $data['occurred_at'] ?? null,
                'received_at' => $now,
                'processed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('audit_events')->insert([
                'company_id' => $resolvedCompanyId,
                'user_id' => null,
                'event' => 'SYSTEM EFTPOS PROVIDER EVENT [' . ($needsReconciliation ? 'needs_reconciliation' : 'processed') . ']',
                'module_key' => 'finance',
                'submodule_key' => 'eftpos',
                'action_key' => 'receive',
                'outcome' => $needsReconciliation ? 'pending_reconciliation' : 'completed',
                'http_method' => 'POST',
                'route_name' => $request->route()?->getName() ?: 'eftpos.webhook',
                'actor_role_code' => 'system:eftpos_provider',
                'actor_branch_id' => $transaction->branch_id,
                'user_agent' => substr((string) $request->userAgent(), 0, 500),
                'auditable_type' => 'pos_eftpos_provider_events',
                'auditable_id' => $providerEventId,
                'before_data' => json_encode(['provider_status' => $currentStatus]),
                'after_data' => json_encode([
                    'provider' => $provider,
                    'provider_event_id' => $data['event_id'],
                    'event_type' => $data['event_type'],
                    'pos_transaction_id' => (int) $transaction->id,
                    'transaction_number' => (string) $transaction->transaction_number,
                    'provider_reference_present' => !empty($data['provider_reference']),
                    'payload_sha256' => $hash,
                    'signature_verified' => true,
                    'adapter_driver' => $adapterDriver,
                    'adapter_version' => $adapterVersion,
                    'provider_status' => $nextStatus,
                    'processing_status' => $needsReconciliation ? 'needs_reconciliation' : 'processed',
                    'accounting_changed' => false,
                ], JSON_THROW_ON_ERROR),
                'ip_address' => $request->ip(),
                'created_at' => $now,
            ]);

            DB::table('pos_transactions')->where('id', $transaction->id)->update([
                'eftpos_provider_reference' => $data['provider_reference'] ?? $transaction->eftpos_provider_reference,
                'eftpos_provider_status' => $nextStatus,
                'eftpos_provider_event_at' => $data['occurred_at'] ?? $now,
                'eftpos_terminal_id' => $data['terminal_id'] ?? $transaction->eftpos_terminal_id,
                'eftpos_authorization_code' => $data['authorization_code'] ?? $transaction->eftpos_authorization_code,
                'updated_at' => $now,
            ]);

            return ['duplicate' => false, 'processing_status' => $needsReconciliation ? 'needs_reconciliation' : 'processed'];
        }, 3);

        if ($connectionId !== null) {
            DB::table('pos_eftpos_provider_connections')
                ->where('id', $connectionId)->where('company_id', $companyId)
                ->update([
                    'last_received_at' => now(),
                    'last_event_id' => $data['event_id'],
                    'last_processing_status' => $result['processing_status'],
                    'last_message' => $result['duplicate']
                        ? 'Previously accepted event replayed with the same payload hash.'
                        : ($result['processing_status'] === 'needs_reconciliation'
                            ? 'Verified event requires finance reconciliation; webhook did not post accounting entries.'
                            : 'Verified provider event recorded; webhook did not post accounting entries.'),
                    'updated_at' => now(),
                ]);
        }

        return response()->json([
            'accepted' => true,
            'duplicate' => $result['duplicate'],
            'processing_status' => $result['processing_status'],
        ], 200);
    }
}
