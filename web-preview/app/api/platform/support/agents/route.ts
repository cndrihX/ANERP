import { NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";

export const dynamic="force-dynamic";
export async function GET(){
 const user=await getPlatformUser("tickets.assign");
 if(!user) return NextResponse.json({error:"Forbidden"},{status:403});
 const result=await query("SELECT id::text,display_name,email,role_code FROM platform_users WHERE is_active=TRUE ORDER BY display_name");
 return NextResponse.json({agents:result.rows},{headers:{"Cache-Control":"no-store"}});
}
