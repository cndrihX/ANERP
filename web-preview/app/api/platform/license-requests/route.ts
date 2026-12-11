import { NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";

export const dynamic="force-dynamic";
export async function GET(){
 const user=await getPlatformUser("licenses.read");
 if(!user||user.roleCode!=="super_admin")return NextResponse.json({error:"Forbidden"},{status:403});
 const result=await query(
  `SELECT r.id::text,r.company_id::text,r.plan_code,p.name AS plan_name,p.duration_months,
          r.operating_locations,r.message,r.status,r.review_notes,r.created_at,r.reviewed_at,
          c.display_name AS company_name,c.legal_name,c.contact_name,c.contact_email,c.contact_phone,
          pu.display_name AS requester_name,pu.email AS requester_email
     FROM company_license_requests r
     JOIN platform_companies c ON c.id=r.company_id
     JOIN license_plans p ON p.code=r.plan_code
     LEFT JOIN portal_users pu ON pu.id=r.requested_by_portal_user
    ORDER BY CASE WHEN r.status='pending' THEN 0 ELSE 1 END,r.created_at DESC
    LIMIT 300`
 );
 return NextResponse.json({requests:result.rows},{headers:{"Cache-Control":"no-store"}});
}
