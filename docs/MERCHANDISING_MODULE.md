# ANERP OVA — Merchandising module

## Scope
The Merchandising module manages campaign planning and product assortments. Drafts do not change stock, base product selling prices or customer price lists. Once a campaign is approved and activated, eligible sales orders automatically receive the best effective campaign price for the order date and warehouse branch; the campaign reference is retained on both sales-order and customer-invoice lines.

## Module and routes
- Module key: merchandising (registered in `CompanyModuleCatalog::all()` and the role/CRUD permission catalogue)
- Submodule key: campaigns
- Route: /merchandising/campaigns
- Routes cover list, create, draft edit, submit, approve, reject, activate, complete, cancel and controlled draft deletion.
- Audit route: /audit/merchandising

## Sales pricing integration
- Sales-order pricing resolves active campaigns by company, product, effective date and warehouse branch; company-wide campaigns also apply to branch orders.
- A fixed item promotional price takes precedence; when absent, the campaign percentage is calculated from the effective customer price-list/base price.
- The best eligible campaign price is compared with the customer's permitted line-discount price; the two discounts are not stacked.
- The campaign ID is stored on sales_order_lines and customer_invoice_lines, and the sales-order register displays the campaign code.
- The product's base selling price and customer price-list rows remain unchanged.

## Data model
- merchandising_campaigns: tenant/branch-scoped campaign header, date range, PGK budget, campaign discount, status and approval metadata.
- merchandising_campaign_items: tenant-scoped products, display placement, target quantities and optional promotional price.
- Products are validated against the active company; cross-company product IDs are rejected.
- Campaign and item writes execute in transactions. Branch-assigned members cannot read or mutate another branch's campaign.

## Permissions

The executable module catalogue exposes `merchandising.campaigns.index`, registers the legacy business grants and generates independent `crud.merchandising.campaigns.{read,create,update,delete}` controls. Existing staff/manager/HOD profiles receive conservative CRUD defaults from their legacy grants; delete remains opt-in and is never inferred.
- merchandising.view: read campaigns and assortments.
- merchandising.create: create and submit campaign drafts.
- merchandising.manage: edit drafts, cancel permitted drafts, activate approved campaigns and complete active campaigns.
- merchandising.approve plus protected approval.manage.merchandising: approve/reject submitted campaigns.
- crud.merchandising.campaigns.delete: delete only draft/cancelled campaigns. The audit before-state remains.
- audit.view.merchandising: view the dedicated department audit scope.

## Approval and separation of duties
Default approver role: merchandising_hod. The submitter cannot approve or reject their own campaign. If a policy explicitly disables approval, submission may auto-approve; otherwise a separate eligible approver is required. Configured approval stages are enforced in order.

## Audit
Each create/update/submit/approval/rejection/activation/completion/cancellation/deletion captures a structured domain snapshot containing before and after campaign and assortment rows. Sensitive attributes are still redacted by the shared audit middleware. The department audit page is role-scoped.

## Migration and tests
Migrations: 2026_12_11_000087_create_merchandising_campaigns.php and 2026_12_11_000090_add_merchandising_campaign_to_sales_lines.php.

Feature coverage: tests/Feature/MerchandisingCampaignWorkflowTest.php, tests/Feature/MerchandisingPromotionPricingTest.php and the Merchandising default-policy case in tests/Feature/CompanyApprovalPolicyDefaultsTest.php. The pricing tests cover fixed prices, percentage promotions, branch isolation and campaign traceability through invoice creation.

The module is not release-certified by source tests alone; full ESXi and customer acceptance gates remain separate.
