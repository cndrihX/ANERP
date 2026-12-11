-- Replace all branch-scoped entitlement fields with one company entitlement.
-- Branches remain operating-location metadata under platform_companies, never licence units.

DROP INDEX IF EXISTS public.licenses_one_company_scope_idx;
DROP INDEX IF EXISTS public.licenses_company_scope_status_idx;
DROP INDEX IF EXISTS public.payment_records_one_company_pending_idx;

ALTER TABLE public.licenses
  DROP CONSTRAINT IF EXISTS licenses_branch_id_fkey;
ALTER TABLE public.licenses
  DROP COLUMN IF EXISTS branch_id;

ALTER TABLE public.payment_records
  DROP CONSTRAINT IF EXISTS payment_records_branch_ids_optional_check;
ALTER TABLE public.payment_records
  DROP CONSTRAINT IF EXISTS payment_records_branch_ids_check;
ALTER TABLE public.payment_records
  DROP COLUMN IF EXISTS branch_ids;

ALTER TABLE public.terms_acceptances
  DROP CONSTRAINT IF EXISTS terms_acceptances_branch_id_fkey;
ALTER TABLE public.terms_acceptances
  DROP COLUMN IF EXISTS branch_id;

CREATE UNIQUE INDEX IF NOT EXISTS licenses_one_company_only_idx
  ON public.licenses (company_id);
CREATE INDEX IF NOT EXISTS licenses_company_status_expires_idx
  ON public.licenses (company_id,status,expires_at);
CREATE UNIQUE INDEX IF NOT EXISTS payment_records_one_company_pending_idx
  ON public.payment_records (company_id)
  WHERE status IN ('pending','pending_review');

CREATE TABLE IF NOT EXISTS public.company_license_requests (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  company_id uuid NOT NULL REFERENCES public.platform_companies(id) ON DELETE CASCADE,
  requested_by_portal_user bigint REFERENCES public.portal_users(id) ON DELETE SET NULL,
  plan_code text NOT NULL REFERENCES public.license_plans(code) ON DELETE RESTRICT,
  operating_locations jsonb NOT NULL DEFAULT '[]'::jsonb,
  message text,
  status varchar(20) NOT NULL DEFAULT 'pending'
    CHECK (status IN ('pending','reviewed','declined')),
  reviewed_by bigint REFERENCES public.platform_users(id) ON DELETE SET NULL,
  reviewed_at timestamptz,
  review_notes text,
  created_at timestamptz NOT NULL DEFAULT now(),
  updated_at timestamptz NOT NULL DEFAULT now(),
  CONSTRAINT company_license_requests_locations_array_check
    CHECK (jsonb_typeof(operating_locations)='array' AND jsonb_array_length(operating_locations)>0)
);

CREATE INDEX IF NOT EXISTS company_license_requests_company_created_idx
  ON public.company_license_requests(company_id,created_at DESC);
CREATE INDEX IF NOT EXISTS company_license_requests_status_created_idx
  ON public.company_license_requests(status,created_at DESC);
CREATE UNIQUE INDEX IF NOT EXISTS company_license_requests_one_pending_per_company_idx
  ON public.company_license_requests(company_id)
  WHERE status='pending';

COMMENT ON TABLE public.company_license_requests IS
  'Authenticated customer requests for one company-wide OVA subscription. operating_locations lists the company branches covered by the single subscription.';
COMMENT ON COLUMN public.licenses.metadata IS
  'Company-level licence metadata, including the operating locations covered by the single company subscription.';
