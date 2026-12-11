<?php

namespace App\Contracts;

use App\Data\NormalizedEftposEvent;

interface EftposProviderAdapter
{
    public function driver(): string;

    public function version(): string;

    /**
     * Verify the provider signature and translate its callback into ANERP's normalized event schema.
     * Implementations must not persist or log raw bodies, secrets or cardholder data.
     */
    public function normalize(string $rawBody, array $headers, array $configuration, string $secret): NormalizedEftposEvent;

    /**
     * Return deterministic local-only signed/invalid test vectors. Each case contains
     * name, body, headers and expected_success; successful cases may specify expected_event_type.
     */
    public function certificationCases(array $configuration, string $secret): array;
}
