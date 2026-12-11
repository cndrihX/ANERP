<?php

namespace Tests\Unit;

use App\Services\Eftpos\Adapters\ConfigurableHmacJsonAdapter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class EftposProviderAdapterTest extends TestCase
{
    private function configuration(): array
    {
        return [
            'driver' => 'hmac_json',
            'signature_header' => 'X-Test-Signature',
            'signature_prefix' => 'sha256=',
            'field_map' => [
                'event_id' => 'event.id',
                'event_type' => 'event.code',
                'pos_transaction_id' => 'payment.transaction_id',
                'provider_reference' => 'payment.reference',
                'amount' => 'payment.total',
                'currency' => 'payment.currency',
            ],
            'event_map' => [
                'OK' => 'authorization.approved',
                'NO' => 'authorization.declined',
                'REV' => 'reversal.confirmed',
                'REV_FAIL' => 'reversal.failed',
            ],
        ];
    }

    public function test_adapter_certification_vectors_pass_for_valid_and_rejected_callbacks(): void
    {
        $adapter = new ConfigurableHmacJsonAdapter();
        $secret = str_repeat('certification-secret-', 3);
        $cases = $adapter->certificationCases($this->configuration(), $secret);

        self::assertCount(4, $cases);
        foreach ($cases as $case) {
            try {
                $event = $adapter->normalize($case['body'], $case['headers'], $this->configuration(), $secret);
                $success = true;
                if (isset($case['expected_event_type'])) {
                    self::assertSame($case['expected_event_type'], $event->payload['event_type']);
                    self::assertSame(hash('sha256', $case['body']), $event->payloadHash);
                    self::assertSame('hmac_json', $event->adapterDriver);
                }
            } catch (HttpException) {
                $success = false;
            }

            self::assertSame($case['expected_success'], $success, $case['name']);
        }
    }

    public function test_adapter_rejects_short_secrets_and_unknown_event_codes(): void
    {
        $adapter = new ConfigurableHmacJsonAdapter();
        $secret = str_repeat('secure-adapter-secret-', 2);
        $configuration = $this->configuration();
        $cases = $adapter->certificationCases($configuration, $secret);

        try {
            $adapter->normalize($cases[0]['body'], $cases[0]['headers'], $configuration, 'short');
            self::fail('A short adapter secret must be rejected.');
        } catch (HttpException $exception) {
            self::assertSame(503, $exception->getStatusCode());
        }

        try {
            $body = json_decode($cases[0]['body'], true);
            $body['event']['code'] = 'NOT-MAPPED';
            $raw = json_encode($body, JSON_UNESCAPED_SLASHES);
            $headers = ['X-Test-Signature' => 'sha256='.hash_hmac('sha256', $raw, $secret)];
            $adapter->normalize($raw, $headers, $configuration, $secret);
            self::fail('An unknown provider event code must be rejected.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->getStatusCode());
        }
    }
}
