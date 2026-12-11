# ANERP product and deployment boundaries

## Production product

ANERP ERP is currently an **on-premises product only**. The production ERP is supplied as an OVA for a customer's own VMware ESXi environment. The OVA is installed and preconfigured on the customer's server after the installer has accepted the current legal documents and the central ANERP licensing service has validated the company-wide subscription.

ANERP does **not** currently sell, host or support a cloud ERP deployment. A cloud edition is planned for a future release; it is not part of the current product or subscription plans.

Each company purchases **one OVA subscription and receives one activation**. The subscription covers the complete company and every operating branch or location the company registers in its request. There is no branch licence, per-branch price, or separate branch activation. Branches remain normal internal ERP organisational units for inventory, warehouses, staff access, payroll, and operational reporting. The branch and location list is coverage metadata on the single company subscription, not a set of licence records. Subscription plans are:
- ANERP OVA Quarterly — 3 months.
- ANERP OVA Half-Year — 6 months.
- ANERP OVA Annual — 12 months.

The customer owns and operates the on-premises ESXi host, VM, guest operating system, database backups, server network and site security. ANERP's central online service handles company subscription validation, customer account administration, billing and support; it does not store the production ERP database.

## Separate online surfaces

| Route | Audience | Purpose | Data boundary |
|---|---|---|---|
| `/platform-login` → `/platform` | ANERP super-admin and delegated support sub-admins | Company onboarding, one company-wide subscription, plan prices, payment review, evaluation access and support operations | Central licensing, portal, evaluation-request and audit records |
| `/portal/signin` → `/portal` | Licensed customer company administrators and authorised billing/support users | View the company subscription, request or renew the company licence, submit deposit receipts, use configured payment checkout, view payment history and support tickets | Customer portal records only; no ERP transaction database |
| `/demo/request-access` | Prospective companies | Request temporary evaluation access | Request metadata only |
| `/demo/signin` → `/dashboard` | Approved prospects and authorised demo users | Preview module layout and synthetic workflows before purchasing | One synthetic demo company; read-only; expiry checked for each dashboard request |

The demo workspace is **not** the customer portal and is **not** a hosted trial ERP. It uses synthetic ANERP sample data. No customer inventory, finance, HR, payroll, sales or other production records are stored there, and demo accounts cannot create or modify ERP records.

The platform super-admin can approve evaluation requests and issue role-scoped, time-limited demo accounts. Evaluation roles control which synthetic fields and modules are visible. The account's approved expiry is checked during sign-in and again when the workspace is requested.

## Sign-in separation

Each audience has a separate sign-in route. The legacy `/signin` endpoint only redirects a user to the correct audience route; it is not a shared login form.

- Platform users sign in at `/platform-login`.
- Licensed customer portal users sign in at `/portal/signin`.
- Evaluation users sign in at `/demo/signin`.

A session for one audience does not grant access to the other audience's routes. In particular, a platform administrator or customer portal account cannot enter `/dashboard` by virtue of having a company identifier.

## Future cloud edition

A cloud ERP is a future product direction only. It requires a separate architecture, tenant data plane, availability and backup model, security assessment, operational support and commercial launch decision. Do not describe the current hosted website or customer portal as the production cloud ERP.
