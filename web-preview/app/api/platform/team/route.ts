import { NextRequest,NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";
import { hashPassword } from "@/lib/password";

export const dynamic="force-dynamic";
const allowed=new Set(["tickets.read","tickets.reply","tickets.assign","tickets.time"]);

export async function GET() {
 const user=await getPlatformUser("team.manage");
 if(!user || user.roleCode!=="super_admin") return NextResponse.json({error:"Forbidden"},{status:403});
 const result=await query("SELECT id::text,email,display_name,role_code,permissions,is_active,last_login_at,created_at FROM platform_users ORDER BY created_at DESC");
 return NextResponse.json({users:result.rows},{headers:{"Cache-Control":"no-store"}});
}

export async function POST(request:NextRequest) {
 const user=await getPlatformUser("team.manage");
 if(!user || user.roleCode!=="super_admin") return NextResponse.json({error:"Only the super-admin may create platform sub-admins."},{status:403});
 const body=await request.json().catch(()=>null);
 const name=typeof body?.name==="string"?body.name.trim():"";
 const email=typeof body?.email==="string"?body.email.trim().toLowerCase():"";
 const password=typeof body?.password==="string"?body.password:"";
 const permissions=Array.isArray(body?.permissions)?body.permissions.filter((p:unknown):p is string=>typeof p==="string"&&allowed.has(p)):[];
 if(!name||name.length>160||!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)||password.length<14||password.length>200) return NextResponse.json({error:"Enter a name, valid email and password with at least 14 characters."},{status:422});
 if(!permissions.length) return NextResponse.json({error:"Select at least one support permission."},{status:422});
 try {
  const result=await query("INSERT INTO platform_users (email,display_name,password_hash,role_code,permissions,created_by) VALUES ($1,$2,$3,'sub_admin',$4::jsonb,$5) RETURNING id::text,email,display_name,role_code,permissions,is_active",[email,name,hashPassword(password),JSON.stringify(permissions),user.id]);
  await query("INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,resource_id,details) VALUES ($1,'PLATFORM_SUB_ADMIN_CREATED','platform_users',$2,$3::jsonb)",[user.id,result.rows[0].id,JSON.stringify({permissions})]);
  return NextResponse.json({ok:true,user:result.rows[0]},{status:201,headers:{"Cache-Control":"no-store"}});
 } catch(error) {
  console.error("ANERP sub-admin creation failed:",error);
  return NextResponse.json({error:"Email may already be in use or account could not be created."},{status:409});
 }
}
