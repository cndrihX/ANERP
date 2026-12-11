# PNG statutory payroll rules implemented in ANERP

**Rule set:** PNG-ITA-2025-2026.1  
**Effective date:** 1 January 2026  
**Currency:** PGK

## Salary and wages tax (PAYE)

The Income Tax Act 2025, Schedule 1 Part I clauses 3 and 4, specifies fortnightly marginal bands:

| Fortnightly employment income band | Resident | Non-resident |
|---|---:|---:|
| First K770 | 0% | 22% |
| K770–K1,270 | 30% | 30% |
| K1,270–K2,693 | 35% | 35% |
| K2,693–K9,615 | 40% | 40% |
| Above K9,615 | 42% | 42% |

Section 13 imposes salary and wages tax for each fortnight on gross PNG-source employment income, other than exempt income. Schedule 6 clause 2 provides:
- With an employment declaration: apply the relevant progressive fortnightly rates and subtract the allowed annual dependant tax credit divided by 26.
- Without an employment declaration: withhold at the maximum applicable rate (42%) on the fortnightly amount.

Section 56 provides the dependant tax credit. The annual credit is available to resident individuals only and depends on eligible dependants and assessed tax, with per-dependant limits and an overall cap. ANERP does not apply dependant credits to non-resident employees. ANERP stores the **approved annual credit amount** supplied by the employer/payroll administrator; it does not infer eligibility from a dependant count. The stored amount is capped at K1,050 and must be supported by the employee's declaration and IRC records.

Schedule 6 clause 5 describes payments for periods longer than a fortnight by converting the payment into full fortnight or part-fortnight amounts using daily earnings. ANERP segments periods longer than 14 days and normalizes weekly periods to a fortnightly equivalent. The weekly proration method should be checked against the latest IRC payroll circular before production use.

## Superannuation

The Bank of Papua New Guinea public notice states:
- Employers with 15 or more employees are within the compulsory regime.
- For employees continuously employed for three months or more, deduct 6% of base salary from the employee and contribute 8.4% of base salary from the employer's own funds.
- Contributions are due to an Authorised Superannuation Fund within 14 days after the end of each calendar month.
- Employers with fewer than 15 employees may elect to participate voluntarily.

ANERP calculates the 6% and 8.4% contributions on base pay only. Overtime, bonuses and commissions are not included in this base-pay calculation. The employee's 6% contribution is deducted from net pay after PAYE; the employer's 8.4% is an additional employer cost.

The system uses the company-wide active headcount across branches. Below 15 employees, the employer must elect voluntary participation at company level and the employee's voluntary opt-in flag must also be set. HR can mark a documented exemption; exemptions and special industries must be reviewed by the employer. The application does not automatically determine legal exemptions or employee nationality/residency eligibility.

## Release-readiness gap identified in the current payroll workflow

The current `PayrollController` still sets `$allowances = 0.0` and calculates gross pay as base pay only. The employee-level payroll form does not capture period-specific overtime, commission, bonuses, assessable benefits, housing/vehicle benefits, or other taxable allowances. The controller therefore cannot calculate the full assessable employment income described by the certified Act for an employee who receives those components. The current rule engine must not be described as filing-ready for such payrolls.

Before live payroll approval is enabled, ANERP needs a controlled per-period earnings register with separate taxable/non-taxable categories, evidence/approval, effective-date tax treatment and traceable source documents. It must support current-period overtime and commissions, recurring and one-off allowances, non-cash benefits using IRC-prescribed values, back-pay allocation, multiple payments within a fortnight, and termination payments including the Act's redundancy and qualifying long-service-leave treatment. It must then produce the monthly employer remittance statement (employee count, total wages and PAYE withheld), annual employee statements of earnings and the annual employer reconciliation pack.

The IRC's public Salary and Wages Tax webpage still describes the older 2024 rates and explicitly says its website was being updated after the Income Tax Act 2025 was published. For 2026 payroll, the certified Income Tax Act 2025 effective 1 January 2026 is the controlling source for the new fortnightly bands and Schedule 6 rules. The legacy IRC web page must not be used to override that Act. Obtain written IRC clarification if an operational conflict remains.

## Implemented controls and exclusions

- Tax residency is stored per employee (resident/non-resident).
- An employment declaration flag controls progressive bands versus the statutory maximum-rate withholding.
- Approved annual dependant credit is stored per employee and capped at K1,050.
- Superannuation opt-in, exemption, fund and member number are stored.
- Each payroll run and payroll line records the rule-set version.
- Payroll is still draft until maker-checker approval.

Not automated in this release: salary packaging/60:40 approvals, non-cash benefits (including motor vehicles/housing), redundancy and long-service-leave concessions, piecework, multiple separate payments within a fortnight, leave fare rules, termination final pay, statutory remittance files, tax returns, superannuation fund upload files and payments.

**Compliance boundary:** This is an implementation of the cited core bands and contribution rates, not a certification of full compliance. Employers must validate individual declarations, tax residency, exempt income, approved dependant credit, statutory exemptions and any later IRC/BPNG amendments with their PNG payroll adviser before processing live payroll.

## Official references

- Income Tax Act 2025, certified 20 October 2025, effective 1 January 2026: https://static.irc.gov.pg/2025/October/0uvVvY-media-certifiedincometaxact2025.pdf
- Bank of Papua New Guinea, Employer and Employee Superannuation Contributions: https://www.bankpng.gov.pg/publications/public-notices/employer-and-employee-superannuation-contributions
- NASFUND, What is Superannuation: https://www.nasfund.com.pg/superannuation/about-superannuation/what-is-superannuation


## ANERP calculation and access safeguards

The base salary entered on an employee record is the salary amount for the employee's selected pay frequency. If the employee's hire/termination dates cover only part of the payroll period, ANERP prorates base pay to the employed days and calculates PAYE over those paid days. Employees outside the employment window are excluded from the run. Only company owners, administrators, HR/payroll managers and the explicitly permitted finance/accounting roles can view company-wide HR/payroll records or approved payslips. Employee self-service leave applications require a linked login account and can only be submitted against that user's own employee record.
