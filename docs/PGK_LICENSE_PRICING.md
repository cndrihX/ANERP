# PGK pricing catalogue

The platform-admin pricing catalogue is global commercial configuration, not tenant-owned data. It supports monthly and annual pricing for base tiers, named-user seats, branches, warehouses and module packs.

No prices are seeded by this migration. A Super Admin must configure PGK prices and effective dates before checkout is enabled. Each invoice must persist the exact line items and tax snapshot used at issuance, so later price or statutory changes cannot rewrite an existing invoice.

GST applicability and rate are explicit catalogue/tax-policy inputs. Do not assume every item or customer is automatically taxable.
