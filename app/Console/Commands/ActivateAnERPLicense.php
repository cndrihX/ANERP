<?php

namespace App\Console\Commands;

use App\Services\LicenseClient;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

class ActivateAnERPLicense extends Command
{
    protected $signature = 'anerp:license-activate {--key= : Licence key supplied by an administrator} {--accepted-by= : Authorised contact recorded for legal acceptance} {--accept-current-terms : Accept all current documents (test environment only)}';
    protected $description = 'Validate a company-wide subscription and accept the OVA legal documents before server installation.';

    public function handle(LicenseClient $license): int
    {
        $status = $license->status();
        if ($status['active']) {
            $this->info('This ANERP OVA is already activated for the licensed company.');
            $this->line('Company: ' . ($status['claims']['companyName'] ?? 'Licensed company'));
            $this->line('Plan: ' . ($status['claims']['planName'] ?? 'Subscription'));
            $this->line('Expires: ' . ($status['claims']['licenseExpiresAt'] ?? 'Unknown'));
            if (($status['offline'] ?? false) === true) {
                $this->warn($status['reason']);
            }
            return self::SUCCESS;
        }

        try {
            $terms = $license->terms();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());
            $this->error('The OVA installation has not started. Connect this VM to the internet and retry.');
            return self::FAILURE;
        }

        $documents = collect($terms['documents'] ?? []);
        $required = collect($terms['required'] ?? ['ova-eula', 'service-terms', 'privacy-policy']);
        $accepted = [];
        $acceptCurrentTerms = (bool) $this->option('accept-current-terms');
        if ($acceptCurrentTerms && !app()->environment('testing')) {
            $this->error('Automatic legal acceptance is available only in the isolated automated test environment.');
            return self::FAILURE;
        }

        $this->newLine();
        $this->info('ANERP OVA installation — company subscription validation and legal acceptance');
        $this->line('One company subscription covers the entire company and all of its operating branches on this OVA installation.');
        $this->line('The appliance must periodically contact the ANERP licensing service.');
        $this->newLine();

        foreach ($required as $code) {
            $document = $documents->firstWhere('code', $code);
            if (!$document) {
                $this->error('Required legal document unavailable: ' . $code);
                return self::FAILURE;
            }
            $this->line('============================================================');
            $this->info((string) $document['title'] . ' · version ' . $document['version']);
            $this->line(wordwrap((string) $document['body'], 88));
            $this->newLine();
            if (!$acceptCurrentTerms && !$this->confirm('Do you accept this document?', false)) {
                $this->error('Legal acceptance is required before the OVA can proceed.');
                return self::FAILURE;
            }
            $accepted[] = $code . ':' . $document['version'];
        }

        $key = trim((string) ($this->option('key') ?: $this->secret('Enter the ANERP OVA licence key')));
        if ($key === '') {
            $this->error('A licence key is required.');
            return self::FAILURE;
        }

        $acceptedBy = trim((string) ($this->option('accepted-by') ?: $this->ask('Full name of the authorised installation contact')));
        if (!$acceptedBy) {
            $this->error('An installation contact name is required for the acceptance record.');
            return self::FAILURE;
        }

        try {
            $claims = $license->activate(
                $key,
                (string) $acceptedBy,
                (string) ($terms['termsVersion'] ?? config('anerp.terms_version')),
                $accepted,
            );
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());
            $this->error('No ERP installation or database initialisation has been performed.');
            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Licence successfully validated.');
        $this->line('Company: ' . $claims['companyName']);
        $this->line('Plan: ' . $claims['planName']);
        $this->line('Expires: ' . $claims['licenseExpiresAt']);
        $this->info('You may now continue with the ANERP server installation.');
        return self::SUCCESS;
    }
}
