import { NextResponse } from "next/server";
import { getPlatformUser } from "@/lib/platform-auth";
import { query } from "@/lib/db";

export const dynamic = "force-dynamic";

export async function GET() {
  const user=await getPlatformUser("payments.read");
  if(!user || user.roleCode!=="super_admin") return NextResponse.json({error:"Forbidden"},{status:403});
  const result=await query(
    `SELECT p.id::text,p.company_id::text,c.display_name AS company_name,
            p.plan_code,lp.name AS plan_name,p.provider,p.status,p.amount::text,p.currency,
            p.reference,p.receipt_filename,p.receipt_mime,p.receipt_sha256,p.notes,
            p.created_at,p.reviewed_at,p.paid_at
       FROM payment_records p JOIN platform_companies c ON c.id=p.company_id
       JOIN license_plans lp ON lp.code=p.plan_code
      ORDER BY p.created_at DESC LIMIT 250`,
  );
  return NextResponse.json({payments:result.rows},{headers:{"Cache-Control":"no-store"}});
}
