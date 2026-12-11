# ANERP release acceptance checklist

**Applies to:** the ANERP OVA application and the ANERP-WEB central platform.  
**Prepared:** 11 December 2026.  
**Rule:** source-level tests, mock fixtures and successful CI runs do not substitute for the external acceptance evidence below.

## Gate register

| Gate | Current status | Required owner / witness | Release evidence |
|---|---|---|---|
| Exact-commit CI, image build and security checks | PARTIAL PASS — application/tested source commit `349f0afe2127ea9ff95161d7cece7cd79299dd2e` (the subsequent checklist refresh is documentation-only): 245 tests / 2,276 assertions; [CI](https://github.com/cndrihX/ANERP/actions/runs/48715026218), [container build](https://github.com/cndrihX/ANERP/actions/runs/48715026148), and [security](https://github.com/cndrihX/ANERP/actions/runs/48715026184) all successful. Image digest/artifact record remains outstanding. | ANERP maintainer | Exact-commit run links, test totals, build result, secret/dependency/container scan results, and release image digest |
| Real ESXi export/import/boot and recovery | Blocked — no real hypervisor drill recorded | VMware/ESXi administrator plus ANERP operator | Signed drill record, OVA checksum, ESXi/vCenter version, inventory import, console/health checks, persistence test and isolated recovery result |
| PNG statutory review | BLOCKED — source review found PAYE earning/dependant-credit gaps and superannuation remittance/eligibility gaps; see [issue #3](https://github.com/cndrihX/ANERP/issues/3) | PNG accountant/payroll/tax practitioner | Signed case matrix and approved tax/rate/form schedule with effective dates |
| IRC / ITAS filing readiness | BLOCKED — internal CSV/reference workflow only; no verified IRC acceptance or ANERP ITAS interface; see [issue #4](https://github.com/cndrihX/ANERP/issues/4) | Company tax agent and authorised filer | Reconciled return pack, portal submission receipt/reference or documented filing outcome; no claim of automated filing |
| Live EFTPOS/acquirer certification | Blocked — no named acquirer certification | Acquirer integration/certification team | Acquirer-approved test evidence for terminal, authorisation, timeouts, reversals, settlement and signature/webhook validation |
| Live SMTP/SMS acceptance | Blocked — provider credentials and callbacks not acceptance-tested | Mail/SMS provider administrator | Provider message IDs and accepted/delivered/failed callback evidence, plus retry and reconciliation results |
| Independent penetration test | BLOCKED — automated scans passed, but independent assessment not supplied; see [issue #5](https://github.com/cndrihX/ANERP/issues/5) | Independent security assessor | Scope, report, remediation register, retest report and risk acceptance for any residual findings |
| Formal customer UAT | BLOCKED — no customer test execution or sign-off supplied; see [issue #5](https://github.com/cndrihX/ANERP/issues/5) | Named pilot customer and business process owners | Approved UAT plan, executed test evidence, defect disposition and signed acceptance |
| Backup, restore, RPO/RTO and data migration | BLOCKED — CI uses mocks; no witnessed full OVA restore, measured objectives or customer opening-balance schedules; see [issue #6](https://github.com/cndrihX/ANERP/issues/6) | Infrastructure owner, backup custodian and finance/stock controllers | Off-host encrypted backup of database and private files, retained APP_KEY recovery material, timed isolated restore, measured RPO/RTO and reconciled opening balances |

Statuses are intentionally **Blocked** or **Pending** rather than “Failed” where a real external test has not been performed. Update this register only when evidence exists and is linked in the release record.

## 1. Exact-commit automated verification

- [x] Record the ANERP source/test SHA (`349f0afe2127ea9ff95161d7cece7cd79299dd2e`), the evidence-checklist refresh SHA (`15e1f778713c3e766afdb2d4affdc535f6298e06`), and ANERP-WEB main SHA (`0212d8bd6bdf4a0405e6da33a951f7c13f424179`).
- [x] Confirm main-branch CI, container build and security workflows completed successfully for the exact ANERP main commit.
- [x] Record the application test result (245 passed, 2,276 assertions), secret scan, PHP dependency audit and container vulnerability scan.
- [ ] Preserve the built image digest/artifact and verify a release tag resolves to the reviewed commit.
- [ ] Record an actual appliance deployment smoke test and confirm no generated test credentials, customer records, production secrets or plaintext configuration were committed.

A successful mock govc/OVA fixture proves script behavior only. It does not satisfy the ESXi gate below.

## 2. Real ESXi appliance drill

Perform on a non-production ESXi/vCenter environment matching the intended customer platform.

- [ ] Record ESXi/vCenter version, host build, storage type, network/port-group names, VM hardware compatibility and available resources.
- [ ] Power off the source appliance cleanly and export the OVA from the actual hypervisor.
- [ ] Calculate and preserve a SHA-256 checksum for the exported OVA.
- [ ] Import the OVA into a **separate inventory/location**. Do not overwrite the source VM.
- [ ] Validate virtual disks, controllers, CPU/RAM, firmware/boot mode, NIC mapping and datastore placement.
- [ ] Power on the imported VM; capture console output and verify guest boot, Docker/Compose health, database readiness and application health endpoint.
- [ ] Complete a first-login and representative company/branch access check using synthetic data.
- [ ] Write a harmless test setting/business record, reboot the imported appliance and verify persistence.
- [ ] Take an application-consistent encrypted database backup and separately protect private uploads/attachments, deployment configuration and APP_KEY recovery material.
- [ ] Restore into a separate isolated target and verify sign-in, company isolation, finance, inventory, payroll, reports, audit and attachments.
- [ ] Record elapsed recovery time, last recoverable transaction, defects, rollback procedure and operator/witness sign-off.

**Pass:** separate inventory import and first boot work on the real target hypervisor, application and data checks succeed, and an isolated restore is usable. A successful export alone is not a pass.

## 3. PNG statutory and payroll review

The application currently supplies calculation/form-preparation workflows; this review must validate them against the current rules applicable to the review period. Do not change statutory values from memory or assumptions.

- [ ] Agree the review period and obtain the authoritative legislation, IRC guidance, fund guidance and effective-date schedule from the appointed PNG practitioner.
- [ ] Review PAYE treatment and tax tables across representative employee cases, pay frequencies, year-to-date changes, termination and back-pay scenarios.
- [ ] Validate employee/fund eligibility, residency or citizenship treatment where legally relevant, exemptions, contribution bases, employer/employee rates, caps, rounding and effective dates for superannuation.
- [ ] Verify fund remittance workflow against actual fund requirements and require evidence of receipt before describing a contribution as remitted.
- [ ] Review GST treatment, input-tax-credit evidence, adjustments and return totals.
- [ ] Review Section 65A applicability, notice scope/effective/revocation dates, withholding base, remittance calculations and supporting evidence.
- [ ] Review G1 outputs, supporting schedules, tax-period mapping and reconciliation back to ledgers.
- [ ] Run signed practitioner-approved examples through the application and reconcile each expected result to the generated result.
- [ ] Record exceptions, required code changes and a signed reviewer decision.

**Pass:** practitioner signs the case matrix and versioned rules/form schedule. The signature is not replaced by unit tests.

## 4. IRC / ITAS filing readiness

- [ ] Identify the responsible tax agent/authorised filer and confirm the taxpayer's IRC/ITAS access outside ANERP.
- [ ] Generate the return and evidence pack for a closed, reconciled period.
- [ ] Reconcile return totals to the general ledger, tax control accounts, source transactions and practitioner-approved calculations.
- [ ] Validate names, TINs, period labels, attachments, form versions and rounding against the actual filing requirements.
- [ ] Submit through the authorised IRC/ITAS process, or document the approved manual filing method.
- [ ] Retain the portal acknowledgement, submission reference, filed copy, date and authorised filer.
- [ ] Reconcile any assessed amount or follow-up notice back to the accounting records.

**Pass:** a real filing/acceptance receipt or documented filing outcome exists. ANERP must not be described as electronically integrated with IRC/ITAS unless a supported production interface has been independently demonstrated.

## 5. Live EFTPOS/acquirer certification

- [ ] Name the acquirer, processor, terminal/POS model, certification contact and approved protocol/version.
- [ ] Obtain sandbox/terminal credentials through the acquirer; store secrets only in the approved secret store.
- [ ] Validate request authentication/signatures, TLS, terminal identity, currency/amount encoding and environment separation.
- [ ] Exercise approval, decline, timeout, retry, duplicate request, duplicate webhook, out-of-order callback, reversal, refund and settlement reconciliation.
- [ ] Confirm idempotency prevents duplicate posting and that a reversal does not create an unbalanced or duplicated ledger entry.
- [ ] Verify settlement totals against acquirer reports and bank settlement evidence.
- [ ] Complete acquirer-mandated certification scripts and retain the signed result.

**Pass:** the acquirer confirms the tested production integration/terminal configuration. Local adapter tests and HMAC fixtures are not certification.

## 6. Live SMTP/SMS acceptance

- [ ] Select production providers and obtain valid sender/domain, SMTP/API credentials and callback secrets.
- [ ] Configure TLS, sender authentication, SPF/DKIM/DMARC where applicable, callback endpoint allowlisting/signature validation and secret rotation.
- [ ] Test accepted, delivered, delayed, bounced/undeliverable, rejected, expired and duplicate callback scenarios.
- [ ] Verify retries use bounded backoff and do not send duplicate business notices after provider acceptance.
- [ ] Reconcile ANERP notification status with provider message IDs and delivery receipts.
- [ ] Confirm suppression, opt-out, privacy, retention and recipient-data handling meet the customer's policy.
- [ ] Keep provider test logs and a signed operational acceptance record.

**Pass:** accepted and delivered receipts are verified against the selected live provider; “queued” or “accepted by ANERP” alone is not delivery.

## 7. Independent security and operational review

- [ ] Define scope for OVA, ANERP-WEB, public endpoints, API/webhooks, host/Compose deployment, tenant boundaries, private files and administrator workflows.
- [ ] Include authentication/MFA/session, authorization and cross-tenant access, approval bypass/replay, IDOR, injection, upload/download access, webhook signatures/replay, secrets, dependency/container and backup/key handling.
- [ ] Perform authenticated and unauthenticated testing with safe synthetic data.
- [ ] Log each finding with severity, affected release, reproducible evidence, owner and remediation.
- [ ] Fix and retest all critical/high findings; document an authorised risk decision for any accepted residual issue.
- [ ] Validate monitoring, alert routing, audit retention, patching, time synchronisation and incident response contacts.

**Pass:** independent report and retest are signed off, and no unresolved critical/high issues remain without explicit documented risk acceptance.

## 8. Customer UAT and opening balances

- [ ] Name the pilot company, branches, business owners and authorised UAT signatories.
- [ ] Approve scenarios for user roles, approval limits, inventory, purchase-to-pay, sales-to-cash, POS, payroll, tax, reports, notifications, audit and recovery.
- [ ] Test ordinary, exception, reversal, period-close and segregation-of-duties paths using representative synthetic or approved masked data.
- [ ] Reconcile migrated opening stock, quantities, cost layers, GL balances, bank, AP/AR, payroll opening balances and tax control balances to signed source schedules.
- [ ] Record actual/expected outcome, evidence, defect severity and retest result for each scenario.
- [ ] Train users and confirm support/escalation ownership.
- [ ] Obtain business owner and finance/stock-controller sign-off.

**Pass:** all critical UAT scenarios pass, no release-blocking defects remain, and opening balances reconcile with signed approval.

## 9. Release decision

Release is blocked until:
1. exact-commit source/build/security checks pass;
2. real ESXi and isolated recovery tests pass for the intended appliance target;
3. PNG statutory review and opening-balance reconciliation are signed;
4. filing, EFTPOS and SMTP/SMS evidence is complete for every integration advertised as live;
5. independent security findings are closed or explicitly risk-accepted; and
6. customer UAT is signed.

For any gate that is not applicable to a particular deployment, record the reason, the deployment scope and the approving owner. Do not silently omit a gate or convert an untested capability into a pass.

## 10. Known product scope exclusions

The current OVA phase audit records manufacturing/MRP/WIP, fixed-asset lifecycle/facilities/maintenance/field service/rental, full CRM/customer portal/e-commerce, advanced governed BI, a generic integration hub/workflow engine and advanced warehouse execution/complete lot-serial-expiry traceability as roadmap gaps. These must not be included in a release promise or customer UAT scope as if they were finished modules.
