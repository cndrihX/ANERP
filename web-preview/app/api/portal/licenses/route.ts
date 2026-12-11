import { NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPortalUser } from "@/lib/platform-auth";

export const dynamic = "force-dynamic";

export async function GET() {
  const user = await getPortalUser();
  if (!user) return NextResponse.json({ error: "Sign in to the customer portal." }, { status: 401 });
  const result = await query(
    `SELECT l.id::text,l.status,l.issued_at,l.starts_at,l.expires_at,l.activated_at,l.last_validated_at,
            COALESCE(l.metadata->'operatingLocations','[]'::jsonb) AS operating_locations,
            p.code AS plan_code,p.name AS plan_name,p.duration_months,
            (l.key_ciphertext IS NOT NULL AND l.key_revealed_at IS NULL) AS key_available
       FROM licenses l
       JOIN license_plans p ON p.code=l.plan_code
      WHERE l.company_id=$1 ORDER BY l.created_at DESC`,
    [user.companyId],
  );
  return NextResponse.json({ licenses: result.rows }, { headers: { "Cache-Control": "no-store" } });
}
