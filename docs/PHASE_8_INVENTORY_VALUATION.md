# Phase 8 — Inventory valuation controls

## Implemented in this increment
- Company-level valuation method setting: FIFO or moving weighted average.
- Company owners and administrators can select the method from the stock-control workspace before stock activity begins. Branch-restricted users cannot change a company-wide valuation policy.
- Inventory movements are costed before their automatic general-ledger journal is generated.
- FIFO creates receipt/opening/adjustment-in/transfer-in cost layers and consumes the oldest available layers on issues, negative adjustments and transfer-outs.
- Weighted average updates the warehouse/product moving average as quantities are received and issued.
- Exact movement total value is stored separately from rounded unit cost so FIFO issues spanning multiple layers retain cents-accurate journal values.
- Inter-branch transfer-in inherits the source transfer-out total cost; destination cost layers retain a four-decimal blended layer rate.
- Cost balances are maintained per company, warehouse and product.
- On first use, existing movement history is replayed in date/id order to initialise the costing balance. The same replay runs before a stock-count cost snapshot if legacy movements exist but the valuation balance has not yet been initialised. Historical posted journals are not rewritten.

## Valuation behavior
- FIFO issue value is the sum of the oldest available layer quantities multiplied by their layer costs.
- Weighted-average issue value uses the current balance value divided by current quantity, rounded to the currency precision.
- Inbound receipts use the recorded purchase unit cost. Opening balances and manual positive adjustments use the entered cost.
- Negative stock or historical movement sequences that cannot be reconciled block costing rather than silently creating negative or unvalued inventory.
- The valuation method is company-wide, while balances and layers remain warehouse/product scoped.

## Important cutover controls
- Before enabling FIFO or weighted average for a live company, reconcile physical stock, the stock movement ledger, existing inventory GL balances and historical unit-cost snapshots.
- The first valuation replay derives opening layers from existing movement records; it does not import supplier landed costs, freight allocation, batch expiry or serial-level costs.
- Valuation method can only be selected or changed before the first stock movement. After stock activity begins the setting is locked, because replaying historical movements under a different method without a balancing GL revaluation would make the inventory subledger disagree with posted journal values. A future change requires a controlled cutover with frozen postings, approved revaluation journal, reconciliation and independent sign-off.
- If legacy movements have negative quantities or missing/inconsistent costs, an authorised accountant/stock controller must resolve the discrepancy before automatic issue costing can proceed.
- Formal stock-count sessions and approval controls, supplier invoice three-way matching, and landed-cost allocation by received line value, quantity or equal share are now implemented in later branch increments. Barcode/batch/serial tracking, mixed-source landed-cost automation, and advanced allocation by weight/volume remain outstanding.
- Supplier payment allocation and independent AP/bank posting are implemented in the finance workspace; posted allocations reduce AP ageing.

## Stock-count controls
- Draft stock counts capture system quantity and counted quantity for each warehouse/product line, including variance and a cost snapshot. The costing balance is initialised from legacy movement history before the cost snapshot is captured, rather than falling back to product standard cost.
- Drafts must be submitted before approval. The creator and submitter cannot approve their own count; the approval permission is restricted to company owner/admin roles.
- Approval rechecks that system stock has not moved since the count was captured. If it changed, approval is blocked and a fresh count is required.
- Approved variances post through the existing inventory ledger and automatic inventory GL poster, using adjustment-in or adjustment-out movement types.
- Counts and warehouses are filtered by active company and assigned branch.

## Tests
- FIFO consumes oldest layers and posts the exact issue value to cost of goods sold.
- Weighted-average issues use the moving average and update remaining inventory value.
- Existing Phase 7 inventory-to-GL tests continue to cover branch journal attribution and balanced postings.

## Production status
The integrated implementation is covered by FIFO/weighted-average calculation tests, stock-count approval tests, valuation-policy lock tests and Phase 7 inventory-to-GL tests. It is not production-certified. Run the full PostgreSQL CI and backup/restore gates, reconcile opening quantities and costs to the physical count and GL control account, complete accountant review and operational UAT before enabling valuation for a live company.
