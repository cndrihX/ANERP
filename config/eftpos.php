<?php

return [
    // Existing ANERP-normalized webhook contract secrets.
    // EFTPOS_WEBHOOK_SECRETS='{"example-acquirer":"unique-random-secret-at-least-32-characters"}'
    'webhook_secrets' => json_decode((string) env('EFTPOS_WEBHOOK_SECRETS', '{}'), true) ?: [],

    // Map provider slugs to external field names and event codes.
    // Keep secrets separate from provider mappings.
    // EFTPOS_PROVIDER_ADAPTERS='{"sample-bank":{"driver":"hmac_json","signature_header":"X-Bank-Signature","signature_prefix":"sha256=","field_map":{"event_id":"event.id","event_type":"event.code","pos_transaction_id":"payment.anerp_transaction_id","provider_reference":"payment.reference","terminal_id":"terminal.id","authorization_code":"payment.auth_code","amount":"payment.amount","currency":"payment.currency","occurred_at":"event.created_at"},"event_map":{"APPROVED":"authorization.approved","DECLINED":"authorization.declined","REVERSED":"reversal.confirmed","REVERSAL_FAILED":"reversal.failed"}}}'
    'providers' => json_decode((string) env('EFTPOS_PROVIDER_ADAPTERS', '{}'), true) ?: [],

    // EFTPOS_ADAPTER_SECRETS='{"sample-bank":"unique-random-secret-at-least-32-characters"}'
    'adapter_secrets' => json_decode((string) env('EFTPOS_ADAPTER_SECRETS', '{}'), true) ?: [],
];
