<?php

return [
    'license_url' => rtrim(env('ANERP_LICENSE_URL', 'https://anerp-web.vercel.app'), '/'),
    'license_public_key_path' => env('ANERP_LICENSE_PUBLIC_KEY', base_path('config/anerp-license-public-key.pem')),
    'license_key_id' => env('ANERP_LICENSE_KEY_ID', 'anerp-license-v1'),
    'license_protection_bypass_secret' => env('ANERP_LICENSE_PROTECTION_BYPASS_SECRET', ''),
    'validation_interval_seconds' => (int) env('ANERP_LICENSE_VALIDATION_INTERVAL', 21600),
    'sandbox_ttl_days' => max(1, (int) env('ANERP_SANDBOX_TTL_DAYS', 14)),
    // Shared only between the authenticated portal server and this OVA runtime.
    'portal_provisioning_secret' => env('ANERP_PORTAL_PROVISIONING_SECRET', ''),
    'offline_grace_hours' => 72,
    'account_archive_external_path' => env('ANERP_ACCOUNT_ARCHIVE_EXTERNAL_PATH', '/var/anerp-account-archives'),
    'terms_version' => '2026-12-09',
    // Only the isolated Laravel test harness enables this. Production remains strict.
    'skip_license_check_in_tests' => (bool) env('ANERP_SKIP_LICENSE_CHECK_IN_TESTS', false),
];
