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

The OVA image build copies the public key to `/var/www/html/config/anerp-license-staging-public-key.pem`. The private key is not in this repository or OVA image; it is stored as the sensitive Preview-only `ANERP_LICENSE_PRIVATE_KEY` value in Vercel.

## Public-key fingerprint

Fingerprint algorithm: SHA-256 over DER-encoded SubjectPublicKeyInfo (SPKI).

`18c9bd172825e8ee27b9b3d904a8be7db3c011a71e254071768393e39ae36444`

The private/public pair was checked locally with an RSA-3072 challenge signature. The Web Preview build validation also derives the public key from the Vercel-held private key, checks the fingerprint against this value, and verifies a fresh signing challenge.

## Key-ID enforcement

The OVA checks both the RS256 signature and the configured JWT `kid`. A token signed using the staging key but carrying the production key ID, or vice versa, is rejected. The default remains `anerp-license-v1`, preserving production token compatibility.

## Status boundary

This branch prepares the signed-token trust boundary and image contents only. It does not prove a real ESXi import/boot, licence activation against a deployed OVA appliance, external IRC/ITAS filing, acquirer EFTPOS certification, provider-delivered mail/SMS, or customer acceptance. Those require a dedicated staging appliance/runtime and external test counterparties.
