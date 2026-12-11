<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Services\LicenseClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class InstallAnERP extends Command
{
    protected $signature = 'anerp:install-admin';
    protected $description = 'Create the first company-wide licensed ANERP tenant, its covered operating locations and system administrator.';

    public function handle(LicenseClient $license): int
    {
        // Require a fresh online validation before writing or accepting a local tenant.
        $validation = $license->forceValidate();
        if (!$validation['active'] || !is_array($validation['claims'] ?? null)) {
            $this->error($validation['reason'] ?? 'A valid online company subscription is required.');
            $this->error('No company, operating location or administrator records were created.');
            return self::FAILURE;
        }

        $claims = $validation['claims'];
        $operatingLocations = $this->normaliseOperatingLocations($claims['operatingLocations'] ?? []);

        $testFixture = app()->environment('testing') && filter_var(env('ANERP_INSTALL_TEST_MODE', false), FILTER_VALIDATE_BOOL);
        if ($testFixture && env('ANERP_TEST_BRANCH_NAME')) {
            $testName = trim((string) env('ANERP_TEST_BRANCH_NAME'));
            $operatingLocations = [[
                'code' => strtoupper(trim((string) env('ANERP_TEST_BRANCH_CODE', 'HQ'))),
                'name' => $testName ?: 'Head Office',
                'location' => trim((string) env('ANERP_TEST_BRANCH_LOCATION', 'Lae')) ?: null,
            ]];
        }
        if (!$operatingLocations) {
            $operatingLocations = [['code' => 'HQ', 'name' => 'Head Office', 'location' => null]];
        }

        // Make repeated OVA bootstrap safe: every covered location and a company
        // membership must already exist before an existing tenant is accepted.
        $existingCompany = DB::table('companies')->where('central_company_id', $claims['companyId'])->first();
        if ($existingCompany) {
            $expectedNames = array_column($operatingLocations, 'name');
            $existingLocations = DB::table('branches')
                ->where('company_id', $existingCompany->id)
                ->where('is_active', true)
                ->whereIn('name', $expectedNames)
                ->count();
            $membershipExists = DB::table('company_user')
                ->where('company_id', $existingCompany->id)
                ->exists();
            if ($existingLocations === count($expectedNames) && $membershipExists) {
                $this->info('The company-wide licensed ANERP tenant and all covered locations are already installed. No records were changed.');
                return self::SUCCESS;
            }
            $this->error('A partial or mismatched company installation already exists. Contact ANERP support before retrying.');
            return self::FAILURE;
        }
        if (User::exists() || Company::exists()) {
            $this->error('Unbound local users or companies already exist. Refusing to attach them to this subscription.');
            return self::FAILURE;
        }

        if ($testFixture) {
            $companyName = trim((string) env('ANERP_TEST_COMPANY_NAME', $claims['companyName']));
            $adminName = trim((string) env('ANERP_TEST_ADMIN_NAME', 'ANERP CI Administrator'));
            $email = strtolower(trim((string) env('ANERP_TEST_ADMIN_EMAIL', 'ci-admin@anerp.invalid')));
            $password = (string) env('ANERP_TEST_ADMIN_PASSWORD', 'ANERP-CI-Only-Password-2026!');
        } else {
            $companyName = trim((string) $this->ask('Company name', (string) $claims['companyName']));
            $adminName = trim((string) $this->ask('Company administrator full name'));
            $email = strtolower(trim((string) $this->ask('Administrator email')));
            $password = (string) $this->secret('Administrator password (minimum 14 characters)');
        }

        if ($companyName === '' || $adminName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen((string) $password) < 14 || strlen((string) $password) > 200) {
            $this->error('Valid company and administrator details are required. The administrator password must be at least 14 characters.');
            return self::FAILURE;
        }

        if (mb_strtolower($companyName) !== mb_strtolower(trim((string) $claims['companyName']))) {
            $this->error('The local company name must match the company registered with the central subscription.');
            $this->line('Registered company: ' . $claims['companyName']);
            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($companyName, $operatingLocations, $adminName, $email, $password, $claims) {
                $now = now();
                $companyColumns = Schema::getColumnListing('companies');
                $companyAttributes = [
                    'name' => $companyName,
                    'legal_name' => $companyName,
                    'slug' => Str::slug($companyName),
                    'currency' => 'PGK',
                    'country' => 'PG',
                    'timezone' => 'Pacific/Port_Moresby',
                    'central_company_id' => $claims['companyId'],
                    'is_active' => true,
                    'is_demo' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
                $companyAttributes = array_intersect_key($companyAttributes, array_flip($companyColumns));
                foreach (['name', 'central_company_id'] as $required) {
                    if (!array_key_exists($required, $companyAttributes)) {
                        throw new \RuntimeException('The local companies schema is missing required company subscription binding column: ' . $required);
                    }
                }

                $companyId = DB::table('companies')->insertGetId($companyAttributes);
                $company = Company::query()->findOrFail($companyId);
                $branchColumns = Schema::getColumnListing('branches');
                $createdLocations = [];

                foreach ($operatingLocations as $location) {
                    $branchAttributes = [
                        'company_id' => $companyId,
                        'code' => $location['code'],
                        'branch_code' => $location['code'],
                        'name' => $location['name'],
                        'location' => $location['location'],
                        'province' => $location['location'] ?: 'Not specified',
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    $branchAttributes = array_intersect_key($branchAttributes, array_flip($branchColumns));
                    foreach (['company_id', 'name'] as $required) {
                        if (!array_key_exists($required, $branchAttributes)) {
                            throw new \RuntimeException('The local operating locations schema is missing required column: ' . $required);
                        }
                    }
                    $branchId = DB::table('branches')->insertGetId($branchAttributes);
                    $createdLocations[] = Branch::query()->findOrFail($branchId);
                }

                $user = User::create([
                    'name' => $adminName,
                    'email' => $email,
                    'password' => $password,
                ]);

                // The owner has company-wide access; operating-location restrictions
                // are assigned separately to ordinary users through company membership.
                $user->companies()->attach($company->id, [
                    'branch_id' => null,
                    'role_code' => 'owner',
                    'is_active' => true,
                ]);

                DB::table('audit_events')->insert([
                    'company_id' => $company->id,
                    'user_id' => $user->id,
                    'event' => 'COMPANY-WIDE LICENSED OVA INSTALLATION COMPLETED',
                    'auditable_type' => 'companies',
                    'auditable_id' => $company->id,
                    'before_data' => null,
                    'after_data' => json_encode([
                        'central_company_id' => $claims['companyId'],
                        'license_id' => $claims['sub'],
                        'plan_code' => $claims['planCode'],
                        'expires_at' => $claims['licenseExpiresAt'],
                        'operating_location_ids' => array_map(fn ($branch) => $branch->id, $createdLocations),
                        'administrator_user_id' => $user->id,
                    ], JSON_THROW_ON_ERROR),
                    'ip_address' => null,
                    'created_at' => $now,
                ]);
            });
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('The licensed company setup failed and was rolled back. Check the application logs.');
            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Company-wide ANERP subscription installed; company, covered operating locations and administrator created.');
        $this->line('Company: ' . $claims['companyName']);
        $this->line('Covered operating locations: ' . count($operatingLocations));
        $this->line('Plan: ' . $claims['planName']);
        $this->line('Expires: ' . $claims['licenseExpiresAt']);
        $this->line('Administrator: ' . $email);
        return self::SUCCESS;
    }

    /**
     * Only company operating locations are carried in the entitlement. They are
     * setup metadata covered by one subscription, never separate licence records.
     */
    private function normaliseOperatingLocations(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $locations = [];
        $names = [];
        $codes = [];
        foreach ($value as $item) {
            if (!is_array($item)) {
                continue;
            }
            $name = trim((string) ($item['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 160 || isset($names[mb_strtolower($name)])) {
                continue;
            }
            $base = strtoupper(trim((string) ($item['code'] ?? '')));
            $base = preg_replace('/[^A-Z0-9-]+/', '-', $base) ?: '';
            $base = trim(substr($base, 0, 60), '-');
            if ($base === '') {
                $base = strtoupper(trim((string) Str::slug($name), '-'));
                $base = substr($base ?: 'LOCATION', 0, 60);
            }
            $code = $base;
            $suffix = 2;
            while (isset($codes[strtolower($code)])) {
                $tail = '-' . $suffix++;
                $code = substr($base, 0, 60 - strlen($tail)) . $tail;
            }
            $location = trim((string) ($item['location'] ?? ''));
            $locations[] = [
                'code' => $code,
                'name' => $name,
                'location' => $location !== '' ? mb_substr($location, 0, 160) : null,
            ];
            $names[mb_strtolower($name)] = true;
            $codes[strtolower($code)] = true;
        }

        return $locations;
    }
}
