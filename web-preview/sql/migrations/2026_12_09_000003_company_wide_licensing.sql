-- Company-wide subscription model.
-- A company-scoped licence has branch_id = NULL. Legacy branch licences keep
-- their branch_id so previously issued activations remain verifiable while they
-- naturally expire; all new purchase and issuance flows create company licences.

ALTER TABLE public.licenses ALTER COLUMN branch_id DROP NOT NULL;
CREATE UNIQUE INDEX IF NOT EXISTS licenses_one_company_scope_idx
  ON public.licenses (company_id)
  WHERE branch_id IS NULL;
CREATE INDEX IF NOT EXISTS licenses_company_scope_status_idx
  ON public.licenses (company_id, status, expires_at)
  WHERE branch_id IS NULL;

-- Prevent concurrent duplicate company-wide pending checkout/deposit records.
CREATE UNIQUE INDEX IF NOT EXISTS payment_records_one_company_pending_idx
  ON public.payment_records (company_id)
  WHERE branch_ids IS NULL AND status IN ('pending','pending_review');

ALTER TABLE public.payment_records ALTER COLUMN branch_ids DROP NOT NULL;
ALTER TABLE public.payment_records
  DROP CONSTRAINT IF EXISTS payment_records_branch_ids_check;
ALTER TABLE public.payment_records
  ADD CONSTRAINT payment_records_branch_ids_optional_check
  CHECK (branch_ids IS NULL OR cardinality(branch_ids) > 0);

COMMENT ON COLUMN public.licenses.branch_id IS
  'NULL for the current company-wide subscription. Non-NULL is retained only for legacy branch-scoped licences already issued before the company-wide model.';
COMMENT ON COLUMN public.payment_records.branch_ids IS
  'NULL for new company-wide subscription payments. Non-NULL arrays are retained for historical branch-scoped payment records.';

-- Keep the public plan catalogue explicit: prices are per company, not per branch.
UPDATE public.license_plans
   SET description = CASE code
     WHEN 'ova_quarterly' THEN 'Three months of ANERP OVA coverage for the entire company and all operating locations.'
     WHEN 'ova_half_year' THEN 'Six months of ANERP OVA coverage for the entire company and all operating locations.'
     WHEN 'ova_annual' THEN 'Twelve months of ANERP OVA coverage for the entire company and all operating locations.'
     ELSE description
   END
 WHERE code IN ('ova_quarterly','ova_half_year','ova_annual');
