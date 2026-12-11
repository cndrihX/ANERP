# ANERP Vercel public website and demo workspace

## Visual update

The sign-in form has a fully rounded black Google button with a multicolour Google mark and a fully rounded blue LinkedIn button with its white brand symbol. OAuth buttons remain disabled until their actual provider client credentials are configured. A developer strip appears above the site header and links to Casper Ndrih's LinkedIn profile.

The public homepage now displays several live metrics, branch inventory/staff summaries, recent synthetic invoices and recent activity, with shimmer skeletons while the first PostgreSQL request is running.

## Demo workspace navigation and access

The previous menu items were hash links without module pages. They are now server-rendered, role-checked pages:
- Sales and receivables
- Inventory and stock movements
- Procurement and supplier bills
- Finance (synthetic AR/AP)
- People and aggregate payroll (admin demo only)
- Customers
- Suppliers
- Warehouses
- Reports
- Overview and a safe demo-access summary

The demo administrator has read access to all business modules. The demo employee is restricted to Inventory, People directory and Reports, plus Overview. Module access is checked server-side as well as being filtered in the navigation. Both accounts are read-only; no write API, edit form or ERP admin settings page is exposed.

## Demo accounts

| Account | Email | Password | Access |
|---|---|---|---|
| Demo administrator | `demo.admin@anerp.test` | `ANERP-Demo-2026!` | All demo business views, read only |
| Demo employee | `demo.employee@anerp.test` | `ANERP-Employee-2026!` | Inventory, people directory and reports, read only |

Both accounts point to an isolated test company populated with invented PNG customers, suppliers, employees, stock, documents, branches and activity. The demo DB access is through a separate SELECT-only PostgreSQL principal.

## Production administrator boundary

This standalone Vercel preview is not the authenticated frontend for the ESXi Laravel ERP. A real ANERP production administrator should continue to authenticate to the Laravel ERP, where its server-side RBAC, tenant scoping, audit logging and write services are enforced. This preview cannot truthfully offer real production reads/writes until the Laravel API is deployed and a protected authentication/session integration is specified. It is deliberately not connected to production PostgreSQL.

## Data routes

- `GET /api/public/overview` returns aggregate demo metrics, branches, recent demo activity and a small sample of synthetic invoices.
- `GET /api/health` checks the demo database and tenant.
- Module pages query only the current authenticated demo company ID and use a fixed SQL allow-list per module.

OAuth is opt-in through Vercel environment variables; neither Google nor LinkedIn credentials are included in the repository.
