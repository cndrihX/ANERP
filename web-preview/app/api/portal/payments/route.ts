import { NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPortalUser } from "@/lib/platform-auth";

export const dynamic = "force-dynamic";

export async function GET() {
  const user=await getPortalUser();
  if(!user) return NextResponse.json({error:"Sign in to the customer portal."},{status:401});
  const result=await query(
    `SELECT p.id::text,p.provider,p.status,p.amount::text,p.currency,p.reference,p.created_at,p.paid_at,
            p.plan_code,lp.name AS plan_name,
            (p.receipt_ciphertext IS NOT NULL) AS receipt_uploaded
       FROM payment_records p JOIN license_plans lp ON lp.code=p.plan_code
      WHERE p.company_id=$1 ORDER BY p.created_at DESC LIMIT 100`,
    [user.companyId],
  );
  return NextResponse.json({payments:result.rows},{headers:{"Cache-Control":"no-store"}});
}
