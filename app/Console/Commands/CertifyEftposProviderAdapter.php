<?php

namespace App\Console\Commands;

use App\Contracts\EftposProviderAdapter;
use App\Services\Eftpos\Adapters\ConfigurableHmacJsonAdapter;
use App\Services\Eftpos\EftposProviderAdapterRegistry;
use Illuminate\Console\Command;
use Throwable;

class CertifyEftposProviderAdapter extends Command
{
    protected $signature = 'eftpos:certify {provider? : Configured provider slug} {--all : Certify every configured provider} {--sandbox : Run local certification vectors without provider credentials}';
    protected $description = 'Certify EFTPOS provider adapters without network or accounting writes.';

    public function handle(EftposProviderAdapterRegistry $registry): int
    {
        if ($this->option('sandbox')) {
            $adapter = app(ConfigurableHmacJsonAdapter::class);
            $secret = str_repeat('ANERP-SANDBOX-ONLY-', 3);
            $configuration = [
                'driver' => 'hmac_json',
                'signature_header' => 'X-Sandbox-Signature',
                'signature_prefix' => 'sha256=',
                'field_map' => [
                    'event_id' => 'event.id',
                    'event_type' => 'event.code',
                    'pos_transaction_id' => 'payment.anerp_transaction_id',
                    'provider_reference' => 'payment.provider_reference',
                    'terminal_id' => 'terminal.id',
                    'authorization_code' => 'payment.authorization_code',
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
            ];

            return $this->runCertification('built-in-sandbox', $adapter, $configuration, $secret);
        }

        $provider = $this->argument('provider');
        $configured = config('eftpos.providers', []);
        if (!is_array($configured) || $configured === []) {
            $this->error('No EFTPOS provider adapters are configured. Use --sandbox for local-only certification.');
            return self::FAILURE;
        }

        if ($this->option('all')) {
            $providers = array_keys($configured);
        } elseif (is_string($provider) && $provider !== '') {
            $providers = [$provider];
        } else {
            $this->error('Specify a provider slug, use --all, or run with --sandbox.');
            return self::FAILURE;
        }

        $failed = false;
        foreach ($providers as $slug) {
            try {
                $adapter = $registry->resolve((string) $slug);
                $configuration = $registry->configuration((string) $slug);
                $secret = $registry->secret((string) $slug);
                if ($this->runCertification((string) $slug, $adapter, $configuration, $secret) !== self::SUCCESS) {
                    $failed = true;
                }
            } catch (Throwable $caught) {
                $this->error((string) $slug.': '.$caught->getMessage());
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function runCertification(
        string $label,
        EftposProviderAdapter $adapter,
        array $configuration,
        string $secret,
    ): int {
        $rows = [];
        $failed = false;
        foreach ($adapter->certificationCases($configuration, $secret) as $case) {
            $passed = false;
            $actual = 'rejected';
            try {
                $event = $adapter->normalize(
                    (string) $case['body'],
                    (array) $case['headers'],
                    $configuration,
                    $secret,
                );
                $actual = $event->payload['event_type'] ?? 'normalized';
                $passed = (bool) $case['expected_success']
                    && (!isset($case['expected_event_type']) || $actual === $case['expected_event_type']);
            } catch (Throwable $caught) {
                $actual = 'rejected ('.$caught->getCode().')';
                $passed = !(bool) $case['expected_success'];
            }

            if (!$passed) {
                $failed = true;
            }
            $rows[] = [$case['name'], $passed ? 'PASS' : 'FAIL', $actual];
        }

        $this->newLine();
        $this->info('EFTPOS adapter certification: '.$label.' · '.$adapter->driver().' v'.$adapter->version());
        $this->table(['Scenario', 'Result', 'Observed'], $rows);
        if ($failed) {
            $this->error('Certification failed. No provider request or accounting write was performed.');
            return self::FAILURE;
        }

        $this->info('All adapter contract checks passed. No network request, database write, settlement or journal was performed.');
        return self::SUCCESS;
    }
}
