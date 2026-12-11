<?php

namespace App\Services\Eftpos;

use App\Contracts\EftposProviderAdapter;
use App\Services\Eftpos\Adapters\ConfigurableHmacJsonAdapter;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class EftposProviderAdapterRegistry
{
    public function configuration(string $provider): array
    {
        $providers = config('eftpos.providers', []);
        $definition = is_array($providers) ? ($providers[$provider] ?? null) : null;
        if (!is_array($definition)) {
            throw new HttpException(503, 'No EFTPOS provider adapter is configured for this provider.');
        }

        return $definition;
    }

    public function secret(string $provider): string
    {
        $secrets = config('eftpos.adapter_secrets', []);
        $secret = is_array($secrets) ? ($secrets[$provider] ?? null) : null;
        if (!is_string($secret) || strlen($secret) < 32) {
            throw new HttpException(503, 'Provider adapter signing secret is not configured or is too short.');
        }

        return $secret;
    }

    public function resolve(string $provider): EftposProviderAdapter
    {
        return $this->resolveConfiguration($this->configuration($provider));
    }

    public function resolveConfiguration(array $definition): EftposProviderAdapter
    {
        $driver = $definition['driver'] ?? null;

        if ($driver === 'hmac_json') {
            return app(ConfigurableHmacJsonAdapter::class);
        }

        if (is_string($driver) && class_exists($driver)) {
            $adapter = app($driver);
            if ($adapter instanceof EftposProviderAdapter) {
                return $adapter;
            }
        }

        throw new HttpException(503, 'The configured EFTPOS provider adapter driver is not supported.');
    }
}
