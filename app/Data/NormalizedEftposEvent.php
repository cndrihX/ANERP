<?php

namespace App\Data;

final readonly class NormalizedEftposEvent
{
    public function __construct(
        public array $payload,
        public string $payloadHash,
        public string $adapterDriver,
        public string $adapterVersion,
    ) {
    }
}
