# ANERP Vercel demo frontend

This is the responsive public preview and authenticated read-only dashboard. It is deployed separately from the Laravel/Docker ERP application and reads its own isolated PostgreSQL demo database.

## Stack

- Next.js App Router, React and TypeScript
- Tailwind CSS with the Flowbite plugin
- Auth.js credentials login; optional Google and LinkedIn OAuth providers
- PostgreSQL via the `pg` driver, using a restricted read-only database role
- Vercel Git deployment from the `web-preview/` root directory; serverless functions run in Sydney (`syd1`)

## Demo tenant and accounts

- Company: **Kumul Trade & Logistics** (`kumul-trade-demo`)
- Region: PNG, PGK, `Pacific/Port_Moresby`
- Branches: Lae Head Office, Port Moresby Branch and Goroka Distribution
- Records: synthetic customers, suppliers, products, inventory, invoices, bills, orders, movements, staff, payroll summaries and activity.
- All demo data is fictional and stored in a separate Neon PostgreSQL project.

### Demo administrator — all modules, read-only

- Email: `demo.admin@anerp.test`
- Password: `ANERP-Demo-2026!`
- Access: Overview, Sales, Inventory, Procurement, Finance, People, Customers, Suppliers, Warehouses and Reports.
- No create, update, approve, delete or administrative settings access.

### Demo employee — all modules, sensitive fields limited, read-only

- Email: `demo.employee@anerp.test`
- Password: `ANERP-Employee-2026!`
- Access: Overview, Sales, Inventory, Procurement, Finance, People & Payroll, Customers, Suppliers, Warehouses and Reports.
- The employee can browse each module, but monetary totals, settlements, unit costs, inventory valuation, payroll amounts and employee names/private HR details are withheld from the employee data response.

## Live homepage data

The public homepage queries `GET /api/public/overview` from PostgreSQL. It shows company totals, recent invoices, branch summaries and recent activity; cards and tables use the current demo database result rather than hard-coded figures. The homepage refreshes KPI and list data every 60 seconds. Skeleton placeholders shimmer while initial queries are loading; they never substitute fake numbers when the service fails.

## Read-only and production boundary

The Vercel preview is intentionally isolated to synthetic demo-company records. Its PostgreSQL credential is SELECT-only. Both the demo administrator and demo employee are view-only; access is enforced server-side for module routes as well as hidden in navigation. Sensitive identity records, employee names for the employee role, payroll figures, monetary totals, settlements, unit costs, payment details, environment variables and ERP administration settings are not returned to employee demo views. The administrator demo role may see synthetic financial and payroll summary fields, but no credentials or real personal contact/bank information.

The preview does **not** authenticate to the ESXi Laravel ERP and does not expose production data or write operations. A real administrator's live company-wide view and updates must run through the authenticated Laravel ERP backend/API. That backend is not connected to this standalone Vercel preview; do not point this preview's database role at the production database or bypass the ERP's own authorization layer.

## OAuth

Google and LinkedIn login buttons are visually branded. They stay disabled until `AUTH_GOOGLE_ID` / `AUTH_GOOGLE_SECRET` and `AUTH_LINKEDIN_ID` / `AUTH_LINKEDIN_SECRET` are configured in Vercel. Provider emails must already belong to an active demo tenant membership; unknown identities are denied.

## Environment

Required:
- `DATABASE_URL`: the read-only demo database role
- `AUTH_SECRET`
- `AUTH_TRUST_HOST=true`
- `DEMO_COMPANY_SLUG=kumul-trade-demo`
- `DEMO_ADMIN_EMAIL`, `DEMO_PASSWORD_HASH`
- `DEMO_EMPLOYEE_EMAIL`, `DEMO_EMPLOYEE_PASSWORD_HASH`

Optional OAuth:
- `AUTH_GOOGLE_ID`, `AUTH_GOOGLE_SECRET`
- `AUTH_LINKEDIN_ID`, `AUTH_LINKEDIN_SECRET`

Do not commit secrets or replace the read-only database role with an owner credential.

## Routes

- `/`: public landing page with live KPI, branch, activity and invoice previews
- `/signin`: branded login choices and demo account access
- `/dashboard`: company overview
- `/dashboard/[section]`: role-authorized module pages
- `/dashboard/access`: safe demo role and permission summary, not ERP settings
- `/api/public/overview`: aggregate/list preview data only
- `/api/health`: database health

## Local development

```bash
npm install
cp .env.example .env.local
npm run dev
```
