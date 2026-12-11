<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Company;
use App\Services\Eftpos\EftposProviderAdapterRegistry;
use App\Support\CompanyAuthorizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class EftposProviderConnectionController extends Controller
{
    private const FIELD_KEYS = [
        'event_id', 'event_type', 'pos_transaction_id', 'pos_transaction_number',
        'provider_reference', 'terminal_id', 'authorization_code', 'amount', 'currency', 'occurred_at',
    ];

    private const EVENT_TYPES = [
        'authorization.approved', 'authorization.declined', 'reversal.confirmed', 'reversal.failed',
    ];

    private function company(Request $request): Company
    {
        CompanyAuthorizer::requirePermission($request, 'company.settings.manage');
        CompanyAuthorizer::requireCompanyWideAccess($request);

        return $request->attributes->get('activeCompany');
    }

    public function index(Request $request)
    {
        $company = $this->company($request);
        $connections = DB::table('pos_eftpos_provider_connections')
            ->where('company_id', $company->id)
            ->orderBy('display_name')
            ->get([
                'id', 'company_id', 'branch_id', 'provider_code', 'display_name', 'driver',
                'configuration', 'is_active', 'certification_status', 'certified_at',
                'certification_results', 'last_received_at', 'last_event_id',
                'last_processing_status', 'last_message', 'created_at', 'updated_at',
            ]);

        foreach ($connections as $connection) {
            $connection->configuration = json_decode($connection->configuration, true) ?: [];
            $connection->certification_results = json_decode($connection->certification_results ?? '[]', true) ?: [];
            $connection->secret_configured = true;
        }

        return view('settings.eftpos-providers.index', [
            'company' => $company,
            'connections' => $connections,
            'branches' => Branch::where('company_id', $company->id)
                ->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $company = $this->company($request);
        if ($request->filled('provider_code')) {
            $request->merge(['provider_code' => Str::slug((string) $request->input('provider_code'))]);
        }
        try {
            $data = $request->validate([
            'provider_code' => ['required', 'string', 'alpha_dash', 'max:80'],
            'display_name' => ['required', 'string', 'max:120'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')
                ->where(fn ($query) => $query->where('company_id', $company->id)->where('is_active', true))],
            'signature_header' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{1,100}$/'],
            'signature_prefix' => ['nullable', 'string', 'max:32'],
            'secret' => ['required', 'string', 'min:32', 'max:512'],
            'field_map' => ['required', 'string', 'max:10000'],
            'event_map' => ['required', 'string', 'max:10000'],
            ]);
            $configuration = $this->buildConfiguration($data);
        } catch (ValidationException $exception) {
            $request->request->remove('secret');
            $request->query->remove('secret');
            throw $exception;
        }

        $providerCode = Str::slug($data['provider_code']);
        abort_if($providerCode === '', 422, 'Enter a valid provider code.');
        $endpointKey = Str::random(64);
        $now = now();

        $connectionId = DB::table('pos_eftpos_provider_connections')->insertGetId([
            'company_id' => $company->id,
            'branch_id' => $data['branch_id'] ?? null,
            'provider_code' => $providerCode,
            'display_name' => $data['display_name'],
            'driver' => 'hmac_json',
            'configuration' => json_encode($configuration, JSON_THROW_ON_ERROR),
            'secret_ciphertext' => Crypt::encryptString($data['secret']),
            'endpoint_key_hash' => hash('sha256', $endpointKey),
            'is_active' => true,
            'certification_status' => 'not_run',
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->audit($request, $company->id, 'EFTPOS PROVIDER CONNECTION CREATED', $connectionId,
            ['provider_code' => $providerCode, 'branch_id' => $data['branch_id'] ?? null, 'driver' => 'hmac_json']);

        return redirect()->route('settings.eftpos-providers.index')
            ->with('status', 'Provider connection created. Copy the one-time callback URL and configure the provider to sign callbacks with your secret.')
            ->with('eftpos_endpoint_url', route('webhooks.eftpos.connection.receive', ['endpointKey' => $endpointKey]));
    }

    public function update(Request $request, int $connection)
    {
        $company = $this->company($request);
        $record = $this->connection($company->id, $connection);
        try {
            $data = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')
                ->where(fn ($query) => $query->where('company_id', $company->id)->where('is_active', true))],
            'signature_header' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{1,100}$/'],
            'signature_prefix' => ['nullable', 'string', 'max:32'],
            'secret' => ['nullable', 'string', 'min:32', 'max:512'],
            'field_map' => ['required', 'string', 'max:10000'],
            'event_map' => ['required', 'string', 'max:10000'],
            'is_active' => ['required', 'boolean'],
            ]);
            $configuration = $this->buildConfiguration($data);
        } catch (ValidationException $exception) {
            $request->request->remove('secret');
            $request->query->remove('secret');
            throw $exception;
        }
        $updates = [
            'display_name' => $data['display_name'],
            'branch_id' => $data['branch_id'] ?? null,
            'configuration' => json_encode($configuration, JSON_THROW_ON_ERROR),
            'is_active' => (bool) $data['is_active'],
            'updated_by' => $request->user()->id,
            'updated_at' => now(),
            // Any configuration change invalidates prior certification.
            'certification_status' => 'not_run',
            'certified_at' => null,
            'certification_results' => null,
        ];
        if (!empty($data['secret'])) {
            $updates['secret_ciphertext'] = Crypt::encryptString($data['secret']);
        }

        DB::table('pos_eftpos_provider_connections')->where('id', $record->id)->update($updates);
        $this->audit($request, $company->id, 'EFTPOS PROVIDER CONNECTION UPDATED', $record->id, [
            'branch_id' => $data['branch_id'] ?? null,
            'is_active' => (bool) $data['is_active'],
            'secret_rotated' => !empty($data['secret']),
            'driver' => 'hmac_json',
        ]);

        return back()->with('status', 'Provider connection updated. Signing credentials remain write-only.');
    }

    public function rotateEndpoint(Request $request, int $connection)
    {
        $company = $this->company($request);
        $record = $this->connection($company->id, $connection);
        $endpointKey = Str::random(64);

        DB::table('pos_eftpos_provider_connections')->where('id', $record->id)->update([
            'endpoint_key_hash' => hash('sha256', $endpointKey),
            'updated_by' => $request->user()->id,
            'updated_at' => now(),
        ]);
        $this->audit($request, $company->id, 'EFTPOS PROVIDER ENDPOINT ROTATED', $record->id, [
            'provider_code' => $record->provider_code,
        ]);

        return back()->with('status', 'Callback endpoint rotated. The previous URL is no longer valid.')
            ->with('eftpos_endpoint_url', route('webhooks.eftpos.connection.receive', ['endpointKey' => $endpointKey]));
    }

    public function certify(Request $request, int $connection, EftposProviderAdapterRegistry $registry)
    {
        $company = $this->company($request);
        $record = $this->connection($company->id, $connection);
        $configuration = json_decode($record->configuration, true) ?: [];

        try {
            $secret = Crypt::decryptString($record->secret_ciphertext);
            $adapter = $registry->resolveConfiguration($configuration);
            $cases = $adapter->certificationCases($configuration, $secret);
            $results = [];

            foreach ($cases as $case) {
                $passed = false;
                try {
                    $event = $adapter->normalize($case['body'], $case['headers'], $configuration, $secret);
                    $passed = ($case['expected_success'] ?? false)
                        && $event->payload['event_type'] === ($case['expected_event_type'] ?? null);
                } catch (Throwable $exception) {
                    $passed = !($case['expected_success'] ?? false);
                }

                $results[] = ['name' => $case['name'], 'passed' => $passed];
            }

            $passed = count($results) > 0 && collect($results)->every(fn ($result) => $result['passed']);
            DB::table('pos_eftpos_provider_connections')->where('id', $record->id)->update([
                'certification_status' => $passed ? 'passed' : 'failed',
                'certified_at' => now(),
                'certification_results' => json_encode($results, JSON_THROW_ON_ERROR),
                'updated_by' => $request->user()->id,
                'updated_at' => now(),
            ]);
        } catch (Throwable $exception) {
            report($exception);
            DB::table('pos_eftpos_provider_connections')->where('id', $record->id)->update([
                'certification_status' => 'failed',
                'certified_at' => now(),
                'certification_results' => json_encode([['name' => 'adapter configuration and secret', 'passed' => false]]),
                'updated_by' => $request->user()->id,
                'updated_at' => now(),
            ]);
            $passed = false;
        }

        $this->audit($request, $company->id, 'EFTPOS PROVIDER ADAPTER CERTIFIED', $record->id,
            ['certification_status' => $passed ? 'passed' : 'failed']);

        return back()->with('status', $passed
            ? 'Local adapter certification passed. This verifies signature handling and payload translation only; it does not certify a live bank or terminal.'
            : 'Local adapter certification failed. Review the mapping and application encryption key, then run certification again.');
    }

    private function connection(int $companyId, int $connectionId): object
    {
        return DB::table('pos_eftpos_provider_connections')
            ->where('company_id', $companyId)->where('id', $connectionId)->first()
            ?: abort(404);
    }

    private function buildConfiguration(array $data): array
    {
        $fieldMap = json_decode($data['field_map'], true);
        $eventMap = json_decode($data['event_map'], true);

        if (!is_array($fieldMap) || array_is_list($fieldMap) || !is_array($eventMap) || array_is_list($eventMap)) {
            throw ValidationException::withMessages([
                'field_map' => 'Field and event mappings must each be valid JSON objects.',
            ]);
        }

        foreach ($fieldMap as $key => $value) {
            if (!in_array($key, self::FIELD_KEYS, true) || !is_string($value)) {
                throw ValidationException::withMessages(['field_map' => 'Field mapping keys must be supported names with string paths.']);
            }
            if (strlen($value) > 180) {
                throw ValidationException::withMessages(['field_map' => 'Field mapping paths may not exceed 180 characters.']);
            }
            if (preg_match('/(^|[._-])(pan|primary_account_number|card_number|cvv|cvc|track[0-9]*|pin|security_code|cardholder_name)([._-]|$)/i', $value)) {
                throw ValidationException::withMessages(['field_map' => 'Card numbers, security codes, track data, PINs and cardholder names must never be mapped into ANERP.']);
            }
        }

        foreach (['event_id', 'event_type', 'amount', 'currency'] as $required) {
            if (empty($fieldMap[$required])) {
                throw ValidationException::withMessages(['field_map' => 'Required mappings: event_id, event_type, amount and currency.']);
            }
        }
        if (empty($fieldMap['pos_transaction_id']) && empty($fieldMap['pos_transaction_number'])) {
            throw ValidationException::withMessages(['field_map' => 'Map either pos_transaction_id or pos_transaction_number.']);
        }

        foreach ($eventMap as $providerCode => $eventType) {
            if (!is_string($providerCode) || $providerCode === '' || strlen($providerCode) > 80
                || !is_string($eventType) || !in_array($eventType, self::EVENT_TYPES, true)) {
                throw ValidationException::withMessages(['event_map' => 'Each provider event code must map to a supported ANERP event type.']);
            }
        }
        if (empty($eventMap)) {
            throw ValidationException::withMessages(['event_map' => 'Provide at least one provider event mapping.']);
        }

        return [
            'driver' => 'hmac_json',
            'signature_header' => $data['signature_header'],
            'signature_prefix' => $data['signature_prefix'] ?? 'sha256=',
            'field_map' => $fieldMap,
            'event_map' => $eventMap,
        ];
    }

    private function audit(Request $request, int $companyId, string $event, int $connectionId, array $details): void
    {
        DB::table('audit_events')->insert([
            'company_id' => $companyId,
            'user_id' => $request->user()->id,
            'event' => $event,
            'auditable_type' => 'pos_eftpos_provider_connections',
            'auditable_id' => $connectionId,
            'after_data' => json_encode($details, JSON_THROW_ON_ERROR),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
