<?php

namespace App\Services\Eftpos\Adapters;

use App\Contracts\EftposProviderAdapter;
use App\Data\NormalizedEftposEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ConfigurableHmacJsonAdapter implements EftposProviderAdapter
{
    private const SUPPORTED_EVENTS = [
        'authorization.approved',
        'authorization.declined',
        'reversal.confirmed',
        'reversal.failed',
    ];

    public function driver(): string
    {
        return 'hmac_json';
    }

    public function version(): string
    {
        return '1.0.0';
    }

    public function normalize(string $rawBody, array $headers, array $configuration, string $secret): NormalizedEftposEvent
    {
        if (strlen($secret) < 32) {
            throw new HttpException(503, 'Provider adapter secret must contain at least 32 characters.');
        }

        $signatureHeader = strtolower((string) ($configuration['signature_header'] ?? 'X-Provider-Signature'));
        $signature = $this->headerValue($headers, $signatureHeader);
        $prefix = (string) ($configuration['signature_prefix'] ?? 'sha256=');
        if ($signature === '' || ($prefix !== '' && !str_starts_with($signature, $prefix))) {
            throw new HttpException(401, 'Provider callback signature is missing or malformed.');
        }
        $provided = strtolower($prefix === '' ? $signature : substr($signature, strlen($prefix)));
        $expected = hash_hmac('sha256', $rawBody, $secret);
        if (!hash_equals($expected, $provided)) {
            throw new HttpException(401, 'Provider callback signature verification failed.');
        }

        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded) || array_is_list($decoded)) {
            throw new HttpException(422, 'Provider callback must contain a JSON object.');
        }

        $fieldMap = $configuration['field_map'] ?? [];
        if (!is_array($fieldMap)) {
            throw new HttpException(503, 'Provider adapter field mapping is invalid.');
        }

        $payload = [];
        foreach ([
            'event_id', 'event_type', 'pos_transaction_id', 'pos_transaction_number', 'provider_reference',
            'terminal_id', 'authorization_code', 'amount', 'currency', 'occurred_at',
        ] as $field) {
            $path = $fieldMap[$field] ?? $field;
            if (!is_string($path) || $path === '') {
                if (in_array($field, ['event_id', 'event_type', 'amount', 'currency'], true)) {
                    throw new HttpException(503, 'Provider adapter is missing a required field mapping: '.$field.'.');
                }
                continue;
            }

            $value = data_get($decoded, $path);
            if ($value !== null) {
                $payload[$field] = $value;
            }
        }

        foreach (['event_id', 'event_type', 'amount', 'currency'] as $required) {
            if (!array_key_exists($required, $payload) || $payload[$required] === '') {
                throw new HttpException(422, 'Provider callback is missing mapped field: '.$required.'.');
            }
        }

        if (empty($payload['pos_transaction_id']) && empty($payload['pos_transaction_number'])) {
            throw new HttpException(422, 'Provider callback must map an ANERP POS transaction ID or merchant transaction number.');
        }

        $eventMap = $configuration['event_map'] ?? [];
        if (!is_array($eventMap)) {
            throw new HttpException(503, 'Provider adapter event mapping is invalid.');
        }
        $providerEventType = (string) $payload['event_type'];
        $payload['event_type'] = $eventMap[$providerEventType] ?? $providerEventType;
        if (!in_array($payload['event_type'], self::SUPPORTED_EVENTS, true)) {
            throw new HttpException(422, 'Provider event code is not mapped to a supported ANERP EFTPOS event.');
        }

        return new NormalizedEftposEvent(
            $payload,
            hash('sha256', $rawBody),
            $this->driver(),
            $this->version(),
        );
    }

    public function certificationCases(array $configuration, string $secret): array
    {
        $fieldMap = $configuration['field_map'] ?? [];
        $eventMap = $configuration['event_map'] ?? [];
        $providerApprovedCode = 'authorization.approved';
        if (is_array($eventMap)) {
            foreach ($eventMap as $providerCode => $normalized) {
                if ($normalized === 'authorization.approved') {
                    $providerApprovedCode = (string) $providerCode;
                    break;
                }
            }
        }

        $fixture = [
            'event_id' => 'ANERP-CERT-EVENT-001',
            'event_type' => $providerApprovedCode,
            'pos_transaction_id' => 987654321,
            'pos_transaction_number' => 'ANERP-CERT-POS-001',
            'provider_reference' => 'ANERP-CERT-REF-001',
            'terminal_id' => 'ANERP-CERT-TERM-001',
            'authorization_code' => 'ANERP-CERT-AUTH-001',
            'amount' => 12.34,
            'currency' => 'PGK',
            'occurred_at' => '2026-12-01T10:15:00+10:00',
        ];

        $providerBody = [];
        foreach ($fixture as $field => $value) {
            $path = is_array($fieldMap) ? ($fieldMap[$field] ?? $field) : $field;
            if (is_string($path) && $path !== '') {
                $this->setPath($providerBody, $path, $value);
            }
        }

        $body = json_encode($providerBody, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $headerName = (string) ($configuration['signature_header'] ?? 'X-Provider-Signature');
        $prefix = (string) ($configuration['signature_prefix'] ?? 'sha256=');
        $signature = $prefix.hash_hmac('sha256', $body, $secret);
        $headers = [$headerName => $signature];

        $last = substr($signature, -1);
        $invalidSignature = substr($signature, 0, -1).($last === '0' ? '1' : '0');

        $unsupportedBody = $providerBody;
        $eventPath = is_array($fieldMap) ? ($fieldMap['event_type'] ?? 'event_type') : 'event_type';
        $this->setPath($unsupportedBody, (string) $eventPath, 'UNSUPPORTED_CERT_EVENT');
        $unsupportedJson = json_encode($unsupportedBody, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        $malformed = '{"broken":';

        return [
            [
                'name' => 'valid signed approval payload',
                'body' => $body,
                'headers' => $headers,
                'expected_success' => true,
                'expected_event_type' => 'authorization.approved',
            ],
            [
                'name' => 'invalid provider signature rejected',
                'body' => $body,
                'headers' => [$headerName => $invalidSignature],
                'expected_success' => false,
            ],
            [
                'name' => 'malformed JSON rejected',
                'body' => $malformed,
                'headers' => [$headerName => $prefix.hash_hmac('sha256', $malformed, $secret)],
                'expected_success' => false,
            ],
            [
                'name' => 'unsupported provider event rejected',
                'body' => $unsupportedJson,
                'headers' => [$headerName => $prefix.hash_hmac('sha256', $unsupportedJson, $secret)],
                'expected_success' => false,
            ],
        ];
    }

    private function headerValue(array $headers, string $headerName): string
    {
        foreach ($headers as $name => $value) {
            if (strtolower((string) $name) === $headerName) {
                return is_array($value) ? (string) ($value[0] ?? '') : (string) $value;
            }
        }

        return '';
    }

    private function setPath(array &$target, string $path, mixed $value): void
    {
        $segments = explode('.', $path);
        $cursor = &$target;
        foreach ($segments as $index => $segment) {
            if ($segment === '') {
                return;
            }
            if ($index === count($segments) - 1) {
                $cursor[$segment] = $value;
                return;
            }
            if (!isset($cursor[$segment]) || !is_array($cursor[$segment])) {
                $cursor[$segment] = [];
            }
            $cursor = &$cursor[$segment];
        }
    }
}
