# Commercial milestone — ANERP OVA runtime status

This document covers only the client OVA runtime in this repository.

## Repository responsibility split

- ANERP-WEB owns the client portal, preview and Super Admin dashboards, commercial proposal submission/review, PGK pricing, checkout, bank remittance proof handling, Stripe webhook processing, and delivery of signed licence/blueprint files.
- ANERP owns the client OVA installation runtime: local signature verification, offline entitlement enforcement, first-boot setup, tenant initialization, organization graph compilation, and operational ERP module enforcement.

The Vercel platform database and client OVA database remain separate. Demo evaluation users are synthetic and scoped to the kumul-trade-demo evaluation tenant; isolated sandbox credentials are not demo-company memberships.

## OVA implementation on this branch

- Packaged PNG industry blueprints and the versioned blueprint validator/registry.
- Read-only catalogue API used by the Web portal.
- RS256 verification of anerp-license.json and anerp-blueprint-manifest.json as a matched pair, including issuer/audience, company and proposal identity, expiry, entitlement parity, blueprint validation, and statutory baseline checks.
- The OVA installs the public verification key inside the image. The private signing key remains on the Web platform and is never shipped in the OVA.
- Verified commercial artefacts are encrypted at rest locally and bound to an installation fingerprint. Subsequent commercial licence status checks re-verify the local artefact pair without contacting the Web platform.
- The one-time /setup wizard imports both signed files, confirms IRC SWT, superannuation, 10% GST and audit-retention settings, creates a live tenant (is_sandbox = false), initializes the owner membership, and compiles/publishes the organization graph with OrganizationArchitectureService.
- The commercial runtime guard rejects routes for modules not present in signed enabledModules, enforces maxUsers on membership creation/reactivation and archive restoration, enforces maxWarehouses on warehouse creation, and enforces maxBranches/maxWarehouses during graph publish and restore.
- Legacy centrally validated licences retain their prior authorization behavior; strict module and quantity checks apply to signed commercial artefact licences.

## Web platform implementation location

Commercial proposal editing, Super Admin review and PGK quote calculation (10% GST), PNG EFT evidence/verification, Stripe Checkout/webhook confirmation, and signed artefact delivery are implemented in the corresponding ANERP-WEB feature branch. They do not run as commercial-payment services inside the client OVA.

## Verification and release gates

- Backend GitHub CI, Security Checks, Container Build, and Phase 1 Foundation must pass on the feature branch.
- Web Platform typecheck, demo/OVA parity, commercial pricing checks, and production build must pass on its feature branch.
- PostgreSQL RLS must be verified with a non-superuser, non-BYPASSRLS role.
- The signed artefact pair must be exercised on a clean, disconnected OVA after setup to prove the zero-network runtime path.
- OVA boot, restore, upgrade and rollback must be exercised on the supported ESXi environment.
- Live customer acceptance, independent security review and final sign-off remain release gates. CI success alone is not a production acceptance statement.
