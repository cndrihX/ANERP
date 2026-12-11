import { NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPortalUser } from "@/lib/platform-auth";

export const dynamic="force-dynamic";

export async function GET() {
 const user=await getPortalUser();
 if(!user) return NextResponse.json({error:"Sign in to the customer portal."},{status:401});
 const [company,branches]=await Promise.all([
  query("SELECT id::text,legal_name,display_name,contact_name,contact_email,contact_phone,country,status FROM platform_companies WHERE id=$1",[user.companyId]),
  query("SELECT id::text,branch_code,name,location FROM platform_branches WHERE company_id=$1 AND is_active=TRUE ORDER BY name",[user.companyId]),
 ]);
 if(!company.rows[0]) return NextResponse.json({error:"Company account not found."},{status:404});
 return NextResponse.json({company:company.rows[0],branches:branches.rows,user:{id:user.id,name:user.name,email:user.email,roleCode:user.roleCode}},{headers:{"Cache-Control":"no-store"}});
}
