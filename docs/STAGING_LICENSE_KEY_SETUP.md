# ANERP staging entitlement key setup

**OVA branch:** `feat/staging-license-key-separation`  
**Web issuer branch:** `feat/sandbox-session-lifecycle`  
**Staging key ID:** `anerp-license-staging-v1`

## Staging runtime settings

Set these only on an isolated staging OVA/runtime:

```dotenv
ANERP_LICENSE_URL=https://anerp-web-git-feat-sandbox-session-lifecycle-casndrih.vercel.app
ANERP_LICENSE_PUBLIC_KEY=/var/www/html/config/anerp-license-staging-public-key.pem
ANERP_LICENSE_KEY_ID=anerp-license-staging-v1
```

The OVA image build copies the public key to `/var/www/html/config/anerp-license-staging-public-key.pem`. The private key is never committed or returned by an endpoint. It is generated inside the designated Web Preview build, encrypted with the Preview-only AES-256-GCM licence-encryption key, and persisted in the isolated staging Neon database. The Preview runtime decrypts it only in memory for entitlement signing.

## Protected Preview issuer access

The Preview branch keeps Vercel Authentication enabled. Do not disable Deployment Protection to make the OVA connect.

Create a project **Protection Bypass for Automation** secret in Vercel for the ANERP-WEB project, then place it only in the Oracle host's root-owned `/opt/anerp/.env` as `ANERP_LICENSE_PROTECTION_BYPASS_SECRET`. The OVA adds the `x-vercel-protection-bypass` request header only when `ANERP_LICENSE_KEY_ID=anerp-license-staging-v1`. It fails closed if the staging secret is missing or malformed and never sends the header to the production issuer. Never put the secret in Git, deployment manifests, a workflow input, or a client-side setting. Rebuild/redeploy the protected Preview if Vercel requires its automation bypass secret to be regenerated, and keep the bypass credential scoped to the staging OVA only.

## Public-key fingerprint

Fingerprint algorithm: SHA-256 over DER-encoded SubjectPublicKeyInfo (SPKI).

`18c9bd172825e8ee27b9b3d904a8be7db3c011a71e254071768393e39ae36444`

The Web Preview build validation decrypts the stored RSA-3072 private key in memory, derives its public key, compares the SHA-256 fingerprint against this value, and verifies a fresh signing challenge. Only the public PEM is copied into this OVA branch.

## Key-ID enforcement

The OVA checks both the RS256 signature and the configured JWT `kid`. A token signed using the staging key but carrying the production key ID, or vice versa, is rejected. The default remains `anerp-license-v1`, preserving production token compatibility.

## Status boundary

This branch prepares the signed-token trust boundary and image contents only. It does not prove a real ESXi import/boot, licence activation against a deployed OVA appliance, external IRC/ITAS filing, acquirer EFTPOS certification, provider-delivered mail/SMS, or customer acceptance. Those require a dedicated staging appliance/runtime and external test counterparties.


## Oracle staging status — 15 December 2026

The staging OVA runtime is now prepared on Oracle: PostgreSQL 17 and Redis are
healthy, the initial local database backup passed checksum and isolated-restore
checks, and app/web images have built. Application services and migrations
remain stopped.

The root-owned `/opt/anerp/.env` is verified as mode `0600`, and its staging
issuer URL/key-ID/public-key settings are active in Compose. The automation
bypass secret is provisioned. Sync run `49455640693` and repeat verification
run `49457804288` reported `STAGING_BYPASS_SECRET_STATUS=CONFIGURED` and
verified the Compose issuer settings while creating a protected pre-change
backup.

Oracle-origin connectivity check `49457744272` passed: the protected Preview
`/demo/signin` page and `/api/licensing/terms` endpoint both returned HTTP
200 over HTTPS with certificate validation enabled. The terms response
contained EULA `2026-12-15`, Service Terms `2026-12-15` and Privacy Policy
`2026-12-09`.

The immutable OVA release for commit
`ee6956e15b3d5b12cbd5d745a88d9cda0f0eba01` is installed at
`/opt/anerp/releases/ee6956e15b3d` (delivery run `49457804171`). Its
archive SHA-256 is
`47f01831b80085ac4936e6ce9bf107ada20a2c11064158204573f46a59c4af80`.
The release was not made current and the application services remain stopped.
A staging company licence and authorised legal acceptance are still required
before activation.


## Secure handoff of the Preview automation bypass — completed

The repository Actions secret `ANERP_LICENSE_PROTECTION_BYPASS_SECRET` has
been saved and transferred to Oracle by the pinned-SSH sync workflow. Run
`49455640693` completed successfully and verified:

- `STAGING_BYPASS_SECRET_STATUS=CONFIGURED`
- `STAGING_ISSUER_PROFILE=VERIFIED`
- `COMPOSE_APP_STAGING_ISSUER=VERIFIED`
- `ENV_FILE_PERMISSIONS=ROOT_600`
- A protected pre-change environment backup was created.

The value is not committed, logged or passed as a remote command-line
argument. Vercel Preview SSO remains enabled.

**Read-only Preview connectivity: verified.** Oracle run `49457744272`
requested both `/demo/signin` and `/api/licensing/terms` using the protected
bypass header; both returned HTTP 200. TLS certificate validation remained
enabled. The terms payload matched the published legal document versions
listed above. The repeated profile sync in run `49457804288` also passed.

The authenticated Super Admin licence-issuance step remains outstanding.
The staging database contains one active QA company (`ANERP QA Test Company`),
one active test branch and no licences, activations or terms acceptances.
Use the Platform Super Admin page `/platform/licenses` to issue a QA-only
subscription; do not insert licence rows directly into PostgreSQL. The active
plan prices are currently unset, so this QA licence must not be treated as a
paid customer order.

No licence has been issued or activated, no legal acceptance has been
recorded, no database migration has run, and the ANERP application services
remain stopped.
