# Commercial milestone implementation status

This branch is the coordinated implementation stream for ANERP and ANERP-WEB. ANERP remains the source of truth for organization graphs, validation, tenant provisioning, proposals, licenses and entitlements.

## Implemented in the current increment

- Packaged PNG industry blueprints for technology, mining, healthcare, retail, distribution, manufacturing, media, law, government/statutory and blank canvas.
- Small, medium and large employee bands (1–14, 15–150, 151+; the boundary is made disjoint by starting Large at 151).
- Versioned blueprint registry schema, packaged defaults, idempotent publication seeder and graph-contract validator.
- Read-only catalogue/detail API for the ANERP-WEB portal.
- Sandbox lifecycle metadata and commercial schema for proposals, entitlements, invoices, line items, EFT receipt metadata, payment events and pricing.
- Tenant RLS policies for proposal/license/invoice/receipt/payment-event rows and invoice-line scoping.
- Daily sandbox expiry command that revokes membership/session/invitation access, protects paid sandboxes and preserves proposal snapshots.
- ANERP-WEB server-only API client and authenticated blueprint browse/detail pages.

## Not yet complete

The current increment does not claim sandbox creation, employee credential generation, proposal state transitions, Super Admin approval UI, checkout/payment processing, signed offline license files, OVA fulfillment, /setup import, entitlement middleware, or sandbox promotion are complete. Those are the next implementation milestones.

## Verification

- Laravel tests: php artisan test
- Blueprint publication: php artisan db:seed --class="Database\\Seeders\\IndustryBlueprintSeeder"
- Sandbox cleanup is not a dry-run. Execute it only after reviewing sandbox records: php artisan anerp:sandboxes-cleanup --limit=100
- PostgreSQL RLS must be exercised using a non-superuser role without BYPASSRLS; a superuser test pass does not prove tenant isolation.
- OVA boot, offline signature verification and ESXi deployment require release-environment validation and are not covered by web CI alone.
