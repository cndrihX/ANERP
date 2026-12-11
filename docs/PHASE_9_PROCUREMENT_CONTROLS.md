# Phase 9 — Procurement and supplier invoice controls

## Delivered in this increment
- Supplier bills can be linked to an approved purchase order and classified as goods invoices or landed-cost invoices.
- Goods invoices require invoice lines to identify the purchase-order line, billed quantity and unit price.
- A goods invoice cannot exceed received, not-yet-invoiced quantity for a PO line.
- Goods invoice unit prices must match the approved PO price within K0.01; matched line totals reconcile to the invoice net amount. Eligible GST is posted separately to GST input tax, while gross AP includes the GST amount.
- Pending and approved invoice matches are counted when preventing duplicate billing, including invoices that have been matched but not yet posted.
- Goods invoice approval clears goods-received-not-invoiced (GRNI) into accounts payable through a balanced posted journal.
- Landed-cost invoices can be allocated across received stock by received line value, received quantity, equal share, product weight or product volume per received product line; the selected basis is persisted for audit.
- The allocation capitalises the share represented by on-hand inventory and expenses the consumed share to cost of goods sold. The allocation basis is selected by the independent approver and stored on each allocation record.
- FIFO remaining layers and weighted-average inventory balances are updated when landed costs are capitalised.
- Invoice creator and invoice matcher cannot approve their own invoice. The approval action requires the dedicated procurement.invoice.approve permission, granted to procurement approvers, finance managers and accountants; owners/admins retain all permissions.
- Direct posting of a supplier bill linked to a purchase order is blocked in the general finance bill workflow. It must pass through matching approval.
- Domestic PNG GST is calculated on general supplier bills and customer invoices using the 10% standard rate, zero-rated, exempt and out-of-scope treatments. The company GST registration flag controls output GST and input-credit eligibility; supplier registration number plus tax invoice reference are required before domestic input GST is posted. Import GST is calculated from the actual customs duty, excise and freight/insurance values on the Customs assessment; HS code, import declaration, assessment reference, tariff source and verification date are retained. Eligible import GST is posted separately; otherwise it is capitalised into landed cost.
- General supplier bill posting separates net expense and eligible input GST from gross AP; customer invoice posting separates net revenue and output GST from gross AR. A G1-style management summary reports domestic output GST, eligible domestic input credits and the net difference.
- G1 return preparation includes verified customer Section 65A withholding certificates as a separate line-16 credit schedule; supplier GST withheld by the company is recorded in the separate Section 65A remittance/liability workflow and is not incorrectly treated as the company's own customer-withholding credit.

## Landed-cost safety guard
Landed-cost allocation is deliberately conservative. It blocks when the selected product/warehouse stock pool includes other inbound sources or inter-warehouse transfers, or when FIFO layers do not reconcile to on-hand stock. In those cases, the stock controller must reconcile the affected cost pool before allocating freight. This avoids silently applying the charge to unrelated stock layers.

## Accounting behavior
- Goods invoice: debit GRNI (2600), credit accounts payable (2000).
- Landed-cost invoice: debit inventory (1200) for the remaining-stock portion, debit COGS (5000) for the consumed portion, and credit accounts payable (2000) for the invoice total.
- Supplier stock-return credit note: debit AP for gross credit, credit eligible GST input tax, credit inventory at FIFO/weighted-average carrying value, and post any difference to purchase-price variance. Stock issue and journal links are atomic and branch-attributed.
- All journals are posted in the supplier bill's branch and retain the bill's creator and the independent approver.

## Section 65A notice handling

Section 65A is not a blanket withholding percentage. The Commissioner General issues a written notice directing a registered buyer to pay all GST payable to all suppliers or a specified supplier; the notice remains effective until revoked. The IRC fact sheet states that notified buyers file G1 plus the applicable G2/G4/G5/G6 remittance form and provide supplier-level remittance details. ANERP now records the written notice, all-supplier or specified-supplier scope, effective/revocation dates, selected remittance form, supplier payment withholding, separate cash/liability journal, IRC remittance batch, supplier-level listing export and manual supplier-advice confirmation. It never applies withholding without a recorded active notice.

Official reference: https://static.irc.gov.pg/2021/December/5ExWcL-media-GST-Section-65A-Fact-Sheet.pdf

## Current limitations and external acceptance

- The G1 workflow prepares date-ranged return snapshots and supports the Section 65A customer-withholding credit on line 16 using verified customer certificates. Supplier-side Section 65A withholding remains a separate buyer remittance workflow. The return snapshot and exports require accountant reconciliation before filing.
- Section 65A notices are date-scoped, including the revocation date; notices no longer apply to payments after revocation. Remittance batches, supplier-level listing CSVs and manual supplier-advice history are implemented. Official G1/G2/G4/G5/G6 form generation and electronic filing to IRC/ITAS are not implemented; supplier advice is not automatically emailed.
- Domestic GST treatment and input-credit evidence checks are implemented for the supported invoice workflows. Non-standard GST adjustments, private-use and exempt-sale input-tax apportionment, and special-case statutory schedules still require accountant review and further implementation.
- Import assessments use actual Customs-assessed values or a manually verified tariff source, with HS code, import entry, assessment reference and tariff verification details retained. ANERP does not infer or certify tariff classifications; a PNG customs broker or authorised importer must verify HS classifications and assessed duty.
- Goods price variance beyond K0.01 is blocked for manual resolution; a controlled price-tolerance approval workflow remains outstanding.
- Landed costs are capitalised only after the product/warehouse pool is reconciled. Mixed inbound sources, customer-return quantities and transfer-history cost pools are blocked from unsafe PO-only allocation until the stock controller reconciles them.
- Landed-cost allocation supports received line value, received quantity, equal share, product weight and product volume. Charge-specific customs/freight allocation rules and automated supplier-invoice document OCR remain outstanding.
- Supplier inventory returns and supplier expense credit notes are separate, independently approved workflows. The costing/GL effect and AP reductions are reflected in the ageing report after posting.
- No statutory compliance certification is implied. Independent PNG accountant/tax adviser review, sample-case reconciliation, operational UAT and confirmation against current IRC/Customs instructions remain release gates.

## Acceptance checks
- Verify standard 10%, zero-rated, exempt and out-of-scope domestic GST treatments; verify company GST registration, supplier registration evidence and tax-invoice-reference gates for domestic input credits. Verify import GST base uses the actual Customs-assessed duty, excise and freight/insurance values, requires import entry and assessment evidence, and posts eligible input GST separately through landed-cost matching.
- Create and submit a purchase order with multiple distinct product lines; verify each line is independently received and matched.
- Apply migrations against a clean PostgreSQL database and run the complete test suite.
- Confirm a bill cannot be matched to another company's PO or another supplier's PO.
- Confirm invoice quantity cannot exceed received quantity less all matched/posted invoices.
- Confirm price and total variances block matching.
- Confirm invoice creator/matcher cannot approve their own invoice.
- Confirm goods invoice approval clears GRNI to AP.
- Confirm landed cost is split between inventory and COGS based on remaining stock, including import duty, excise and freight captured from customs assessments.
- Confirm supplier stock return postings reduce on-hand quantities, FIFO/weighted-average valuation and AP; confirm the credit note journal reverses GST input tax and balances to the carrying-value variance.
- Verify supplier payment drafts allocate only to posted bills for the same supplier and branch, prevent overpayment, enforce maker-checker, create a balanced AP/bank journal and outgoing bank transaction, and reduce AP ageing.
- Verify general supplier credit notes remain limited to posted PGK expense bills. Verify inventory returns are limited to received quantities on posted, PO-matched goods bills, cannot exceed available stock or outstanding AP, enforce maker-checker, update valuation layers, reverse eligible input GST, post AP/inventory/variance journals and reduce AP ageing.
- Confirm mixed inbound sources and transfer history block unsafe landed-cost capitalisation.
- Create an actual written Section 65A notice with all-supplier and specified-supplier scopes; verify effective/revocation dates, overlap blocking and no withholding before notice activation.
- Verify supplier payment gross settlement equals net cash plus GST withheld; verify actual bill GST is apportioned to partial payments, prior drafts reserve tax, supplier TIN/GST registration/province are required, and the posting journals AP/bank/withholding liability correctly.
- Verify remittance batches only include unremitted withholding records, maker-checker posting debits the withholding liability and creates an outgoing bank transaction, supplier advice can be recorded, and the CSV contains supplier name/registration/TIN, gross amount, GST remitted, supply nature and province.
- Review all postings and stock valuation effects with an accountant before live use.

## Integration status

The Phase 9 procurement controls and Phase 10 sales/receivables modules are being integrated through clean mainline PR #15. They are not merged into `main` until the exact-head application tests, container builds, security checks and clean-install/backup-restore smoke test pass. A passing software workflow does not replace stock/GL reconciliation, accountant approval, IRC filing approval or production acceptance.


Official GST references used for the current calculator and posting scope:
- PNG Goods and Services Tax Act 2003, sections 6–9 and 30–31: https://www.paclii.org/pg/legis/consol_act/gasta2003226.pdf
- IRC G1 GST return notes: https://static.irc.gov.pg/2021/December/h8qIml-media-2018-05-01-G1-Goods-Services-Tax-Return.pdf
- IRC GST Section 65A fact sheet: https://static.irc.gov.pg/2021/December/5ExWcL-media-GST-Section-65A-Fact-Sheet.pdf
