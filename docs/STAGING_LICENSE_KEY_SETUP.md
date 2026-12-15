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
bypass secret has **not** been provisioned. The next step is to transfer that
credential through a secure secret-management path; do not place it in source
control or workflow logs. A real staging company licence and authorised legal
acceptance are also required before first activation.


## Secure handoff of the Preview automation bypass

The Oracle sync workflow now supports the repository Actions secret
`ANERP_LICENSE_PROTECTION_BYPASS_SECRET`. Generate this as a **Project
Protection Bypass for Automation** secret in the ANERP-WEB Vercel project,
then add the exact value under GitHub repository Settings → Secrets and
variables → Actions in `cndrihX/ANERP`.

After saving the secret, run the **Oracle ANERP staging licence profile sync**
workflow. It sends the value only over the existing pinned SSH connection's
standard input, validates the required 32-character alphanumeric format, backs
up the current environment file and atomically writes the value to
`/opt/anerp/.env` while preserving `root:root` mode `0600`. The secret
is not added to Git, a remote command argument or logs. Keep Vercel Preview
SSO protection enabled; do not create a public bypass or disable protection.

The latest sync run passed but reported
`PENDING_SECURE_PROVISIONING`, because the repository secret is not yet
present. No licence has been issued/activated and no customer terms have been
accepted by this automation.
