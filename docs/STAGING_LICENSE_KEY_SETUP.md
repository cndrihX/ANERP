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
