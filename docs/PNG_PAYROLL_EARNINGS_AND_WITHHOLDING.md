# PNG payroll earnings and withholding — implementation boundary

## Statutory references

This note records the software behavior implemented in ANERP. It is not a legal or tax opinion, and it does not replace review by a PNG-qualified payroll practitioner or confirmation from the Internal Revenue Commission.

The Income Tax Act 2025 came into operation on 1 January 2026. Section 19(2) includes salary and other remuneration, non-cash benefits valued under Schedule 2, allowances (subject to the specified employer-duty expenditure exception), reimbursed expenditure (subject to its exception), and other listed employment amounts in employment income. Schedule 6 clause 4 requires separate employment-income sums paid during one fortnight to be withheld on the aggregate. Clause 5 contains the allocation rule for a payment covering a period longer than a fortnight.

Primary sources:
- Certified Income Tax Act 2025, sections 13 and 19: https://www.treasury.gov.pg/wp-content/uploads/2025/10/Certified-Income-Tax-Act-2025.pdf
- Schedule 1, Part I, fortnightly rates; Schedule 6, clauses 2, 4 and 5 in the same Act.
- IRC salary and wages tax guidance: https://irc.gov.pg/pages/taxes/tax-agents/salary-wages-tax

## Implemented in ANERP

A payroll preparer can enter period-specific additional taxable amounts for each employee as:
- Taxable allowance
- Overtime
- Bonus
- Commission
- Stipend
- Other taxable employment income

The amounts are stored as itemized `payroll_line_taxable_earnings` rows with the preparer user ID. The payroll line stores the allowance subtotal and other-taxable-earnings subtotal separately. The gross and taxable gross are the sum of base pay and those taxable additions. PAYE is calculated once from that combined gross for the employee's payroll line and period; the amounts are not taxed separately by component.

A non-zero amount is accepted only for an active employee in the selected company, operating branch and pay frequency. Negative values and unsupported component keys are rejected. The payslip and payroll run list show the stored earning breakdown.

The existing period treatment remains in place: weekly and fortnightly run lengths are validated, and runs longer than a fortnight use the current calculator's day-based period normalization. Superannuation remains calculated from the configured base-pay amount, not from these additional earning components. The resulting gross, PAYE, superannuation and net amounts flow into the existing branch-attributed payroll accrual journal.

## Explicit limitations

This change is a first step in closing the earnings omission; it does **not** complete all Schedule 6 cases or certify statutory compliance.

- It aggregates the taxable components entered in one payroll run before calculating that payroll line's PAYE. It does not yet recalculate tax across two separately executed or out-of-cycle payroll runs that contain payments in the same statutory fortnight. Do not use overlapping runs as a substitute for a supported supplementary-payment workflow.
- The generic additional-earnings inputs do not classify exempt employer-duty reimbursements. Do not enter an expense reimbursement as an exempt amount here; only a separately documented and approved tax determination can establish the exception.
- Non-cash benefit valuation (including housing, vehicles and residual benefits), salary packaging and the 40% prescribed-benefit limit are not automated here.
- Redundancy and qualifying long-service-leave payments require their Schedule 1 concessional rates and eligibility calculations; they are not accepted as ordinary additional earnings.
- The dependant credit remains an existing employee-level approved input. The app does not yet maintain dependant eligibility, per-dependant limits, annual tax-liability caps, apportionments or required evidence.
- Superannuation remittance files, payments, fund receipt confirmation and deadline monitoring are not part of this change.

## Verification

The feature test `tests/Feature/PayrollAdditionalTaxableEarningsTest.php` checks that itemized components are persisted, combined with base pay before PAYE, and scope-checked against the selected company and pay frequency. The existing payroll access, statutory calculator and ledger posting suites remain relevant regression coverage.

External review, official case fixtures and confirmation of all applicable IRC guidance remain required before ANERP payroll can be represented as fully PNG-statutory compliant.
