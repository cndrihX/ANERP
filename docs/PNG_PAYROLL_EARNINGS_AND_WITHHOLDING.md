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

For weekly and fortnightly payroll, a regular run is assigned to a 14-day withholding period. Both weekly runs in the same fortnight must use the same withholding-period start date. A supplementary run can record taxable amounts within that same period without generating base salary again. It can share dates with regular and other supplementary runs. The withholding service adds current taxable gross to amounts from previously approved runs for the same company, employee and exact 14-day window, unions the covered dates, and calculates only the additional PAYE required to reach the aggregate liability. Approval recalculates the draft against the then-approved runs to handle different approval order safely. In this implementation, approved payroll runs are the operational proxy for prior payments; ANERP payment execution and bank-clearing confirmation are not enabled, so approval alone is not evidence that money was actually paid or that the statutory payment date is verified.

A later payment can reduce the aggregate tax compared with amounts already withheld. In that case, the supplementary line records a negative PAYE adjustment, increases employee net pay, and posts the PAYE adjustment as a debit to the PAYE payable account. The withholding-period table retains each payment's gross, coverage dates, calculated withholding and rule version.

Monthly payroll continues to use the existing Schedule 6 clause 5 day-based allocation within that single monthly run. Monthly payments are not yet linked to separate supplementary runs. Superannuation remains calculated from the configured base-pay amount, not from these additional taxable earning components. The resulting gross, PAYE, superannuation and net amounts flow into the existing branch-attributed payroll accrual journal.

## Explicit limitations

This change is a first step in closing the earnings omission; it does **not** complete all Schedule 6 cases or certify statutory compliance.

- Cross-run aggregation currently covers weekly and fortnightly regular runs and supplementary payments that use the exact same selected 14-day withholding-period start and end. Only previously approved runs are treated as prior payments; draft runs are recalculated when approved. Keep the withholding-period dates consistent for every payment in a fortnight.
- Monthly runs retain the existing clause 5 day-based allocation inside one monthly payroll line. They are not yet linked to separate monthly supplementary payments or divided into persisted per-fortnight components for cross-run aggregation.
- The app's withholding-period grouping is an engineering implementation of Schedule 6; it still requires external PNG payroll review and official IRC case fixtures before production statutory reliance. Approved-run status is currently used as the prior-payment proxy. Connect actual payment execution and bank/payment confirmation before treating the withholding ledger as proof of tax withheld from sums actually paid.
- The generic additional-earnings inputs do not classify exempt employer-duty reimbursements. Do not enter an expense reimbursement as an exempt amount here; only a separately documented and approved tax determination can establish the exception.
- Non-cash benefit valuation (including housing, vehicles and residual benefits), salary packaging and the 40% prescribed-benefit limit are not automated here.
- Redundancy and qualifying long-service-leave payments require their Schedule 1 concessional rates and eligibility calculations; they are not accepted as ordinary additional earnings.
- The dependant credit remains an existing employee-level approved input. The app does not yet maintain dependant eligibility, per-dependant limits, annual tax-liability caps, apportionments or required evidence.
- Superannuation remittance files, payments, fund receipt confirmation and deadline monitoring are not part of this change.

## Verification

The feature tests `tests/Feature/PayrollAdditionalTaxableEarningsTest.php` and `tests/Feature/PayrollFortnightWithholdingTest.php` cover itemized earnings, weekly cumulative withholding, supplementary payments without duplicate base salary, multiple supplementary runs in the same period, and balanced ledger treatment for negative PAYE adjustments. The existing payroll access, statutory calculator and ledger posting suites remain relevant regression coverage.

External review, official case fixtures and confirmation of all applicable IRC guidance remain required before ANERP payroll can be represented as fully PNG-statutory compliant.
