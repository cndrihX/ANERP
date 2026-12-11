# ANERP OVA — Merchandising module

## Scope
The Merchandising module manages campaign planning and product assortments. It is separate from inventory movements and customer price lists: a campaign draft does not change stock, the base product selling price, or customer invoices.

## Module and routes
- Module key: merchandising (registered in `CompanyModuleCatalog::all()` and the role/CRUD permission catalogue)
- Submodule key: campaigns
- Route: /merchandising/campaigns
- Routes cover list, create, draft edit, submit, approve, reject, activate, complete, cancel and controlled draft deletion.
- Audit route: /audit/merchandising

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
Migration: 2026_12_11_000087_create_merchandising_campaigns.php.

Feature coverage: tests/Feature/MerchandisingCampaignWorkflowTest.php and the Merchandising default-policy case in tests/Feature/CompanyApprovalPolicyDefaultsTest.php.

The module is not release-certified by source tests alone; full ESXi and customer acceptance gates remain separate.
