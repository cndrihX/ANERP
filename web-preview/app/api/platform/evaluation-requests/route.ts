import { NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";

export const dynamic="force-dynamic";

export async function GET(){
 const user=await getPlatformUser("companies.read");
 if(!user || user.roleCode!=="super_admin")return NextResponse.json({error:"Only the platform super-admin may review evaluation requests."},{status:403});
 const result=await query(
  `SELECT r.id::text,r.company_name,r.contact_name,r.email,r.phone,r.requested_role,
          r.requested_days,r.message,r.status,r.requested_at,r.reviewed_at,
          r.trial_expires_at,r.reviewer_note,u.name AS trial_user_name
     FROM evaluation_access_requests r
     LEFT JOIN users u ON u.id=r.trial_user_id
    ORDER BY CASE r.status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END,
             r.requested_at DESC LIMIT 250`,
 );
 return NextResponse.json({requests:result.rows},{headers:{"Cache-Control":"no-store"}});
}
