# External acceptance and release runbook

**Status date:** 11 December 2026  
**Appliance:** ANERP on-premises OVA  
**Purpose:** turn the remaining production acceptance gates into controlled, evidenced tests. A source-code test or simulated provider response is not a substitute for the real acceptance gate.

## Current evidence boundary

The OVA's exact hardening head previously passed its 241-test application suite (2,204 assertions), Docker/container image builds, PHP dependency audit, secret scan, container vulnerability scan, clean installation, fresh database migrations, backup/restore drill, upgrade recovery check, HTTP `/up` health check, and mocked OVF/OVA export/import tests.

The mocked ESXi job used a fixture `govc` executable. It did **not** connect to ESXi/vCenter, export a real VM, import an OVA into a hypervisor, power on a guest or validate guest persistence. The local EFTPOS sandbox command likewise does not contact a bank or terminal. No statutory adviser, IRC ITAS, live acquirer, live mail/SMS provider, penetration tester or customer UAT sign-off is represented by the code tests.

Record each gate as **PASS**, **FAIL**, or **BLOCKED**. A missing credential, target host, provider sandbox or independent sign-off is BLOCKED, never PASS.

## 1. Real VMware ESXi export, import, boot and recovery

### Required access and isolation

Before execution, the infrastructure owner must supply an authorised ESXi or vCenter endpoint, a least-privilege export/import account, the target version/build, a dedicated non-production datastore, test resource pool, isolated port group/VLAN, and an approved test window. Use a test VM with synthetic company data and no access to production systems or external payment/tax endpoints.

Do not use the production VM name or production network. The import script accepts only VM names beginning `ANERP-TEST-`, requires a reviewed network-mapping JSON file, verifies the adjacent SHA-256 file, refuses to overwrite an existing VM and requires the exact typed confirmation before power-on.

### Execution sequence

1. Record source VM name, VM hardware compatibility, guest Ubuntu/Docker versions, ESXi/vCenter version/build, datastore, resource pool, port groups, vCPU/RAM/disk allocation, firmware/boot mode, virtual disk controller and NIC mapping.
2. Confirm the source appliance is healthy, backed up and powered off. Capture `docker compose ps`, migration status, recent scheduler/backup status and a pre-export backup reference.
3. Install an approved `govc` release from the VMware govmomi project. Use certificate validation; do not set `GOVC_INSECURE=1` for this acceptance.
4. Export with `deploy/export-esxi-ova.sh` and the documented `GOVC_URL`, `GOVC_USERNAME`, `GOVC_PASSWORD`, and `ANERP_ESXI_VM` environment settings. The script checks the VM exists, exports OVF and disk files, packages the OVA and writes a SHA-256 manifest.
5. Verify the manifest independently with `sha256sum --check`. Retain the OVA, checksum, export log and file sizes in the acceptance evidence store.
6. Prepare and review `ANERP_ESXI_IMPORT_OPTIONS` JSON. Map every source network to the isolated QA port group. Confirm the test datastore, resource pool, VM folder and optional target host with the infrastructure owner.
7. Import with `deploy/import-esxi-test-ova.sh`, setting `ANERP_TEST_OVA`, `ANERP_ESXI_VM_NAME=ANERP-TEST-<unique>`, `ANERP_ESXI_DATASTORE`, `ANERP_ESXI_RESOURCE_POOL`, `ANERP_ESXI_IMPORT_OPTIONS`, and `ANERP_ESXI_IMPORT_CONFIRMATION="IMPORT AND POWER ON <exact-test-vm-name>"`. Set `ANERP_TEST_VM_URL` only to the isolated QA guest's health URL.
8. Capture the import task/result and VM hardware inventory. Power on and use the console to inspect boot, cloud-init/guest networking, Docker services, storage mounts and application logs.
9. Verify guest `/up`, login, licensed QA company, database migrations, company/branch isolation, scheduled tasks, attachment access, audit history and representative ledgers. Restart the guest and Docker services; confirm data and settings persist.
10. Run a whole-appliance off-host backup using `deploy/backup-appliance.sh` to a separate mounted filesystem with an approved age recipient. Verify the encrypted package/checksum. Restore it into a second isolated disposable PostgreSQL/OVA target using `deploy/restore-appliance-backup.sh`; verify schema, migrations, key escrow, attachments and representative ledger totals.
11. Record elapsed export/import/boot/restore time, recovery point, missing-data window, host events, warnings, defects, rollback/cleanup and business/technical sign-offs. Power off and remove the disposable test VM only after evidence has been retained.

### Acceptance criteria

- The real OVA imports to the target hypervisor without descriptor/disk/hardware errors.
- The guest boots reliably and the isolated network mapping is correct.
- PostgreSQL, Redis, application, scheduler and web services are healthy.
- Company data persists after guest and service restart.
- Off-host encrypted backup restores into a separate target with matching migration state and independently checked sample balances/attachments.
- Rollback and test-VM disposal are documented.

**Evidence to retain:** source and target ESXi/vCenter versions, VM inventory, OVA SHA-256, import spec, task logs, guest console/health evidence, migration status, backup checksum, restore evidence, RPO/RTO, defects and signed approval.

## 2. Independent PNG statutory and accounting review

ANERP includes calculation and workflow code for PNG salary/wages tax, superannuation, GST, import assessment, GST returns and Section 65A. Automated tests validate the implemented calculations against fixtures; they do not establish the interpretation of the law or certify every employer, industry, exemption, payroll event or tax period.

### Reviewer and source material

Appoint an independent PNG-qualified tax/accounting adviser and payroll specialist. Supply the exact release commit, statutory assumptions/version strings, synthetic test cases, calculation trace, chart-of-accounts postings, schedules, exports and representative expected results. Ask the adviser to record the exact legislative section, IRC circular/form revision and effective date used for each review decision.

Primary reference material to check at review time:

- IRC's notice says the **Income Tax Act 2025** commenced on 1 January 2026 and notes the IRC website may still contain Income Tax Act 1959 information: https://irc.gov.pg/news/public-notices/certified-income-tax-act-2025-now-available
- Certified Income Tax Act 2025, including Schedule 1 salary/wages tax rates: https://www.treasury.gov.pg/wp-content/uploads/2025/10/Certified-Income-Tax-Act-2025.pdf
- IRC GST/Section 65A factsheet: https://irc.gov.pg/pages/taxes/businesses-and-employers/gst-s-65a
- IRC tax payment due dates: https://irc.gov.pg/pages/know-your-taxes/tax-information
- Bank of Papua New Guinea public notice on employer and employee contributions: https://www.bankpng.gov.pg/publications/public-notices/employer-and-employee-superannuation-contributions
- Nambawan Super contribution guidance (fund guidance, not a substitute for the Act/adviser's opinion): https://www.nambawansuper.com.pg/what-is-super

### Required case review

- Resident and non-resident salary/wages employees; every fortnightly band and exact band boundary; declaration received/not received; dependant tax credit; weekly, fortnightly, monthly and irregular periods; overtime, allowances, leave, termination, partial employment, back pay and multiple concurrent employment cases.
- Superannuation eligibility, employee/employer rates, contribution base, service-period rules, employer-size thresholds, voluntary participation/opt-in, exemptions, caps and remittance timing.
- Domestic GST standard/zero-rated/exempt/out-of-scope transactions; registration and tax-invoice evidence; credit/debit notes; supplier returns; import GST customs base; freight/insurance and duty evidence; GST deferral approvals; province schedules and rounding.
- Section 65A notice scope/effective dates/revocation, supplier registration and tax evidence, payment allocations, partial payments, withholding cap, supplier advice, G1 credit and the correct remittance form (G2/G4/G5/G6) for each actual notice.
- GL balance and subledger reconciliation for all tax and withholding postings; reversal/correction cases and month-end cut-off.

### Specific code assumptions to review

The current `PngPayrollCalculator` uses the Act's fortnightly progressive bands, the 42% maximum rate where no employment declaration is recorded, and Schedule 6-style normalization for pay periods exceeding a fortnight. It accepts a manually supplied annual dependant-tax-credit amount; it does not determine dependant eligibility, number of dependants, the per-dependant caps or the employee's final Section 56 credit itself. **A likely compliance defect is already identified:** the Employee form validation and calculator both hard-cap this amount at K1,050. Section 56(2) specifies up to K450 for the first dependant and K300 for each additional dependant (subject to the applicable tax-liability percentage caps), while Section 56(4)(a) says the total credit must not exceed the greater of 35% of pre-credit annual tax or K1,050. A flat K1,050 maximum can therefore understate the permitted amount in some multi-dependant/high-tax cases. The adviser must confirm the correct interpretation and approved-credit workflow before this cap is changed; do not enter a higher amount until that review has been completed.

The payroll calculator also receives a single approved annual credit amount rather than storing each dependant, relationship, age/student/incapacity criteria, maintenance evidence, shared-maintenance apportionment or reviewer sign-off. The HR screen therefore does not itself establish entitlement under Section 56. Build a controlled dependant/evidence workflow after adviser approval.

The current payroll controller sets allowances to zero and calculates gross/taxable pay from base salary only. It does not yet model the full statutory treatment of overtime/allowances or Schedule 2 non-cash benefits, and the calculator does not implement the separate Schedule 1 rates for redundancy and qualifying long-service-leave payments. These are implementation gaps, not merely UAT cases. Block any claim of complete PNG payroll statutory compliance until the missing earning/tax treatments are implemented and independently tested.

The current superannuation calculation assumes 6% employee and 8.4% employer contributions after applying the code's three-month service, employer-size/voluntary-participation and exemption flags. The Bank of Papua New Guinea's public notice describes the mandatory rule for employers with 15 or more employees, voluntary participation for smaller employers, three months' continuous service, 6% employee and 8.4% employer contributions, and remittance within 14 days after month-end. The 2002 amendment to the Superannuation Act defines an employee by reference to a resident of PNG, allows an employer to apply for an exemption for a non-citizen contributing to a foreign fund, and permits regulations to delay mandatory contributions for non-citizens. Nambawan's operational guidance says non-citizens are not legally required to contribute, but that statement should not be treated as an automatic statutory exemption without checking the applicable regulation and any BPNG exemption.

**A schema gap is identified:** ANERP's employee records and HR validation currently contain `tax_residency` but no citizenship, PNG-residence, foreign-superannuation participation or BPNG exemption-application/decision evidence. Tax residency is not the same as citizenship or the Act's “resident of Papua New Guinea” definition. The current generic `superannuation_exempt` flag cannot prove the conditions or approval for a non-citizen exemption/delay. The payroll poster creates superannuation payable accounts but does not itself remit contributions to an approved fund or verify remittance within 14 days after month-end. These gaps require adviser/BPNG/approved-fund confirmation and implementation before statutory sign-off.

Confirm the Act's current definition/coverage, any prescribed non-citizen delay, employer headcount calculation (including related-company aggregation where applicable), contribution base, service continuity, exemption documentation/approval, payment timing and rate for each employment type with the adviser and relevant approved fund. Fund guidance is supporting reference material, not a statutory opinion.

The adviser must also validate leave fares, advance payments, multiple payments within one fortnight, benefits and any other Schedule 6 withholding case. Do not infer that general salary/wages bands cover these cases.

### Acceptance criteria

The adviser provides written approval or a defect list for every calculation family, with evidence examples and no unresolved material variance. Update the application fixtures from approved sample cases, then rerun the full suite. Do not label PNG statutory compliance “certified” without the signed independent review.

## 3. IRC / ITAS filing readiness

The current GST return controller creates a monthly draft, requires internal approval, locks a return as filed when an operator enters a filing reference, and exports an internal CSV supporting schedule. That export is **not** proof of an official IRC G1 form, an IRC supplier-listing workbook, electronic transmission to ITAS, acceptance by IRC or payment.

The IRC's current downloadable-resource catalogue also lists the Salary/Wages Tax employer forms S1 (Statement of Earnings), S2 (monthly remittance), S3 (employee declaration), S5 (lost/destroyed statement) and S6 (annual reconciliation), including electronic-submission templates. The official employer guidance requires monthly PAYE remittance by the 7th of the following month with employee count, total wages and total deductions, annual S1 statements by 14 January and the S6 annual reconciliation by 14 February. ANERP currently has no complete S1/S2/S6 generation or submission workflow. The payroll controller also sets allowances to zero and uses base salary only, so those exports would be materially incomplete for employees with overtime, commission, allowances or assessable benefits.

IRC's current public notices establish the following filing constraints:
- Since 21 November 2025, IRC says it will reject obsolete GST forms. Use the revised G1 bearing the effective date 1 January 2024, or the quarterly G1 only where quarterly filing has been approved. The current Form CR is the sole credit-offset/refund request form; old CR1/CR2 forms are invalid.
- A notified Section 65A withholder must lodge its G1 operating return and a separate withholding remittance form selected from G2, G4, G5 or G6 according to the actual notice. The supplier/withholder listing must include supplier name, TIN, expenditure amount, GST paid and expense nature.
- IRC's public tax information states GST is due on the 21st of the month and Salary/Wages Tax on the 7th of the month. Confirm the period-specific deadline and any approved extension with IRC before each filing.

Official references: revised GST form notice (7 November 2025), GST forms download page, Section 65A factsheet and tax payment dates:
- https://irc.gov.pg/news/public-notices/mandatory-use-of-revised-goods-and-services-tax-gst-forms
- https://irc.gov.pg/pages/downloadable-resources/goods-amp-services-tax-forms
- https://irc.gov.pg/pages/taxes/businesses-and-employers/gst-s-65a
- https://irc.gov.pg/pages/know-your-taxes/tax-information

The 2027 National Treasury Public Investment Program reports ITAS progress in 2026 through UAT/data-conversion environments, migration preparation and continued implementation activity in 2027, with additional infrastructure still planned. This is not an API specification or evidence that a taxpayer-facing integration sandbox is available. Do not invent an endpoint or submit real returns through an unverified interface. Reference: https://www.treasury.gov.pg/wp-content/uploads/2026/12/2027-Volume-3A.pdf

### Required access and work

- Obtain written confirmation from IRC of the applicable ITAS channel, available test tenant/sandbox, API/file specifications, authentication, signing, idempotency, submission/receipt semantics, correction flow and support contact.
- Obtain a valid test registration and authorised representative; do not guess endpoints or automate a real filing.
- Compare ANERP's CSV and stored G1 summary field-by-field against the current official G1 form, supplier listing template and selected Section 65A remittance form. Confirm supplier TIN/name, tax invoice/reference, expense nature, GST values, totals, date basis, branch/company aggregation, rounding and supporting-document requirements.
- Build an adapter only after a published/authorised interface is supplied. Validate transport security, authentication, retries, duplicate submissions, status polling, receipt verification, reconciliation and audit logging against the test tenant.
- Until then, retain the controlled manual filing process: independent review, authorised lodgement through IRC's accepted channel, record the actual filing/payment reference and attach the external acknowledgement.

**Acceptance criteria:** one complete synthetic return pack is reconciled, independently signed, accepted by the official test channel (when provided), and its receipt/status can be tied to the immutable ANERP audit event. Without an ITAS test interface, electronic integration remains **BLOCKED**; manual filing readiness must be assessed separately.

## 4. Live EFTPOS acquirer certification

The built-in command `php artisan eftpos:certify --sandbox` checks the local HMAC JSON adapter against deterministic vectors and makes no network request, settlement, database write or journal. It is not bank/acquirer certification.

### Required access

Select the actual PNG bank/acquirer and obtain its current integration specification, merchant test account, sandbox base URL, API credentials, signature/certificate requirements, terminal or simulator, test card/token set, webhook source ranges and test settlement/reversal process. Use provider-issued test instruments only.

### Test cases

- Valid/invalid signatures; malformed or oversized payload; unknown event; duplicate event; same event ID with changed payload; stale/future timestamps; replay; timeout; retry; out-of-order callbacks.
- Approved/declined authorisations; amount/currency/merchant/terminal mismatch; unrecognised transaction reference; duplicate POS reference; partial/full reversal; reversal before and after settlement; chargeback and fee; payout/settlement mismatch.
- Reconcile against the provider's sandbox report and a synthetic bank statement; verify no card PAN, CVV, track, PIN or authentication data is persisted.
- Verify a provider callback never creates journals, receipts, credits or bank movements on its own; only the separate authorised ANERP workflow may post accounting.

Implement a provider-specific adapter when its signature/transport is not the existing HMAC JSON pattern (for example certificate/mTLS or a non-JSON callback). Retest the full tenant/branch boundary and idempotency suite after the adapter is added.

**Acceptance criteria:** signed provider certification or written sandbox sign-off, all critical cases passed, accounting reconciliation completed, no cardholder data stored, and rollback/reversal tested. Live authorisation remains blocked until merchant and production credentials are issued by the selected provider.

## 5. SMTP and SMS delivery acceptance

Do not use production customer/employee addresses or phone numbers for initial validation. Obtain a controlled test domain, dedicated mailboxes and test SIM/phone destinations, and use the provider's sandbox/test mode where available.

Verify:
- SMTP TLS, credentials, sender identity, SPF/DKIM/DMARC alignment, message-id capture, accepted/rejected responses, bounce handling and provider delivery receipts.
- SMS endpoint authentication, content encoding/length, sender ID approval, accepted/rejected responses, provider message ID and delivery receipts.
- Retry/backoff, maximum-attempt terminal failure, duplicate suppression, concurrent claims, invalid HMAC receipt, replayed receipt, unknown notification ID and provider outage.
- A delivery failure never changes the outcome of the underlying ERP operation; no secrets or full message payloads appear in logs/audit metadata.

The current notification service uses tenant SMTP settings and a configurable SMS endpoint, with recorded attempts and retry/receipt state. A provider's “accepted” response is not the same as a delivered message. Record both states separately and reconcile with provider logs.

**Acceptance criteria:** controlled end-to-end delivery for both channels, negative-signature/replay cases rejected, retry behaviour observed, and provider receipt evidence tied to the ANERP notification record. No controlled provider account or test recipient means this gate remains **BLOCKED**.

## 6. Independent penetration test

Obtain written authorisation and a scoped rules-of-engagement document. Run only against a dedicated staging OVA and Web environment with synthetic data and test credentials. Exclude production systems, third-party tax/acquirer infrastructure and uncontrolled denial-of-service testing.

Minimum scope:
- Tenant and branch isolation; IDOR and guessed-record access; role/CRUD privilege escalation; former-employee archive and restore; company-wide versus branch-level access.
- Authentication, MFA, password recovery, sessions, CSRF, XSS, SQL injection and request validation.
- Approval staging/replay, segregation of duties, generic restore protections, immutable audit, export filtering and sensitive-data redaction.
- Webhook signature verification, replay/idempotency, provider endpoint key rotation, SSRF and outbound network controls.
- File upload/download, path traversal, archive integrity, private storage, log exposure and secret handling.
- Docker/guest hardening, TLS, firewall segmentation, exposed services, backup encryption and recovery key escrow.

Agree severity definitions and stop conditions before the test. Fix critical/high findings, rerun affected cases, obtain an independent retest and record accepted residual risks with named owner and expiry date.

## 7. Formal customer UAT

Nominate a customer process owner and individual testers for Owner/Admin, IT, Finance, HR, Payroll, Procurement, Warehouse, Sales/POS and Audit. Provision a separate licensed QA company and synthetic PNG data. Never import production personal, payroll, bank or tax data unless a separately approved privacy-safe migration rehearsal explicitly requires it.

Run the scenarios in `docs/ESXI_DEPLOYMENT.md` plus:
- Open balances and opening inventory reconciliation.
- Full procure-to-pay: PO, partial receipt, invoice match, landed cost, supplier credit/return, payment and bank reconciliation.
- Order-to-cash: price/tax, order, pick/bin scan, dispatch/POD, invoice, receipt, credit/refund and customer statement.
- Payroll-to-ledger: employee lifecycle, leave, attendance, pay calculation, independent approval, posting, payslip and statutory review.
- GST/Section 65A: evidence, computation, approvals, remittance schedule and external filing evidence.
- POS/EFTPOS: cash drawer, provider sandbox, settlement/reversal and variance reconciliation.
- Company/branch permissions, maker-checker, sequential approvals, audit snapshots, search/export, notification failure and recovery.
- Restore the QA backup into a separate target and prove the agreed RPO/RTO.

Each scenario must record preconditions, synthetic data IDs, role/actor, expected result, actual result, evidence reference, defect ID, retest and tester signature. A failed or skipped critical case cannot be signed off as a pass.

## 8. Audit coverage: query-builder writes and non-FK relationships

The request audit middleware captures Eloquent-bound before/after snapshots and tenant-owned Eloquent creations. This branch adds a request-scoped database query listener that records query-builder/raw SQL **write-attempt metadata**: operation, table, query count, duration and a hash fingerprint of SQL structure. It does not persist SQL text or bound values. A statement can execute and then be rolled back by its surrounding transaction, so this metadata is not proof of a committed row change.

This metadata proves which table/operation classes were written during an audited request; it is **not** a row-level before/after snapshot and does not prove the exact rows or values changed. The audit event explicitly records this boundary.

### Domain snapshots now implemented and remaining

The current mainline includes explicit domain snapshots for:
1. EFTPOS settlement batches: draft creation, posting and cancellation; reversal/chargeback cases: draft creation, posting and cancellation.
2. GST returns: draft preparation, independent approval and filing-reference capture. The filing snapshot explicitly records that the external submission is not independently verified.
3. Sales dispatch: pick scans, bin movements generated by dispatch, dispatch variances and their decisions, dispatch posting, POD state and POD attachment metadata.
4. Stock counts: creation with line-level quantities and variance, submission, and approval/posting with the count of resulting inventory movements.
5. Verified EFTPOS provider callbacks: normalized event identity, provider, transaction reference, payload hash, signature-verification result, adapter version, resulting provider status, reconciliation requirement and duplicate replay. Raw callback payloads and cardholder data are never copied into audit history.

Still required before audit-domain coverage can be called complete:
- Add row-level snapshots for warehouse-bin adjustments, quarantine/replenishment and other stock movements that are not generated by the audited dispatch or stock-count workflows.
- Add domain snapshots for Section 65A supplier withholding/remittance preparation, approval, payment allocation and correction workflows.
- Add explicit coverage for any other raw query-builder write found by the release query observer or source review.
- Add regression tests for provider callback replay, cross-tenant reference rejection and the new immutable system audit event.

For every hook, capture the company, branch, actor ID or named system actor, role-at-time, source record IDs, action, result, before/after state and correlation/reference IDs. Redact passwords, secrets, card data, payroll, bank, tax and identity fields. Keep the audit table append-only; add a separate audit event for compensating or correction actions rather than mutating prior audit evidence.

### Relationship coverage

Account archive discovery now includes actual single-column foreign keys plus integer identity-reference columns following known naming conventions. The archive manifest records discovered columns and nullability; restore uses the manifest to relink non-FK user references. Offboarding must preserve append-only audit actor references and retain an anonymised identity tombstone when historical/non-nullable/unscoped references still require it.

Heuristic column discovery cannot find every custom name, UUID mapping, composite relationship, JSON-embedded identifier, polymorphic relation or link stored outside the public schema. Maintain an explicit reviewed relationship registry for such links. Add fixture tables with and without foreign keys and test discovery, tenant scoping, nullable detachment, tombstone retention, archive integrity and restore relinking. Never infer that a column is a user ID from its name alone without checking its type and schema.

## 9. Release gate register

| Gate | Current evidence | Required external input | Status |
|---|---|---|---|
| Real ESXi export/import/boot/recovery | Mocked CI script checks only | Isolated ESXi/vCenter, datastore, pool, VLAN, VM and credentials | BLOCKED |
| Independent PNG statutory review | Calculation unit/feature tests and official source mapping | Qualified PNG adviser, signed case review | BLOCKED |
| IRC/ITAS filing readiness | Internal G1 draft, supporting CSV and manual filing reference; no electronic ITAS submission | Current IRC form/spec, approved test access/credentials, supplier-listing validation | BLOCKED |
| Live EFTPOS certification | Local HMAC adapter vectors and accounting workflow tests | Selected acquirer, sandbox, merchant/terminal, credentials, provider sign-off | BLOCKED |
| Live SMTP/SMS acceptance | Retry/receipt code and local tests | Test sender/domain, provider sandbox, test recipients, callback credentials | BLOCKED |
| Penetration test | Automated app/security scans | Written scope, independent tester, isolated staging access | BLOCKED |
| Customer UAT | Repository CI and documented scenarios | Named customer testers, QA company and signed result pack | BLOCKED |
| Query-builder audit metadata | Request-scoped table/operation fingerprints; not proof of committed rows | Green CI and release query review | IN PROGRESS |
| Non-FK account relationship discovery/restore | Integer FK + naming-heuristic discovery and manifest-backed restore | Explicit reviewed registry for UUID/composite/JSON/polymorphic/external links and full restore matrix | IN PROGRESS |
| Row-level snapshots for high-risk query-builder writes | EFTPOS settlements/reversals, GST return lifecycle, sales dispatch/POD, stock counts and verified provider callbacks now have explicit domain snapshots | Bin adjustments/quarantine/replenishment, Section 65A supplier remittance and all remaining raw writes need hooks and regression coverage | IN PROGRESS |

**Production release rule:** do not label an external gate PASS without the evidence artefact and named reviewer. Do not create live tax filings, bank transactions, payment authorisations, SMS messages or customer emails as test traffic.
