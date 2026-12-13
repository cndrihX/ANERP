# Commercial lifecycle schema

This migration introduces the persistence foundation for sandbox lifecycle, frozen architecture proposals, entitlements, PGK invoices, private EFT receipt metadata and idempotent payment events.

## Security boundaries

- Tenant-owned proposal, license, invoice and receipt tables carry `company_id` and receive PostgreSQL RLS policies.
- Invoice items are scoped through their parent invoice.
- The global industry blueprint registry is intentionally not tenant-scoped.
- Receipt bytes belong on private storage; only storage metadata and SHA-256 are persisted.
- Payment events have a provider/event uniqueness constraint to support webhook idempotency.
- Super Admin review authorization and payment verification authorization must be enforced by application services/controllers; table ownership alone is not an approval boundary.

## Lifecycle invariants

- Proposal snapshots are immutable after submission; subsequent edits require a new revision.
- Every license references an approved proposal.
- Every invoice preserves its issued tax snapshot and PGK totals.
- Every license carries explicit user, branch, warehouse and module entitlements.
- Sandbox promotion and cleanup must lock the company row and refuse conflicting lifecycle states.

## Follow-up implementation

The schema is only the persistence foundation. The subsequent milestones implement proposal state transitions, pricing, payment verification, signature generation, entitlement enforcement, fulfillment and promotion. Do not expose direct table writes from the web client.
