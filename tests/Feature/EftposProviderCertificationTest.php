<?php

namespace Tests\Feature;

use Tests\TestCase;

final class EftposProviderCertificationTest extends TestCase
{
    public function test_sandbox_certification_command_runs_without_provider_configuration(): void
    {
        config()->set('eftpos.providers', []);
        config()->set('eftpos.adapter_secrets', []);

        $this->artisan('eftpos:certify', ['--sandbox' => true])
            ->expectsOutputToContain('built-in-sandbox')
            ->expectsOutputToContain('All adapter contract checks passed')
            ->assertExitCode(0);
    }
}
