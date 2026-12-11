import { NextRequest,NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";

export const dynamic="force-dynamic";
const allowed=new Set(["tickets.read","tickets.reply","tickets.assign","tickets.time"]);

export async function PATCH(request:NextRequest,context:{params:Promise<{id:string}>}) {
 const user=await getPlatformUser("team.manage");
 if(!user || user.roleCode!=="super_admin") return NextResponse.json({error:"Only the super-admin may update platform staff."},{status:403});
 const {id}=await context.params;
 if(!/^\d+$/.test(id)) return NextResponse.json({error:"Invalid account id."},{status:400});
 const body=await request.json().catch(()=>null);
 const permissions=Array.isArray(body?.permissions)?body.permissions.filter((p:unknown):p is string=>typeof p==="string"&&allowed.has(p)):undefined;
 const isActive=typeof body?.isActive==="boolean"?body.isActive:undefined;
 if(permissions===undefined && isActive===undefined) return NextResponse.json({error:"No supported changes provided."},{status:422});
 const current=await query("SELECT id,role_code FROM platform_users WHERE id=$1",[id]);
 if(!current.rows[0] || current.rows[0].role_code!=="sub_admin") return NextResponse.json({error:"Sub-admin account not found."},{status:404});
 const updated=await query(
  `UPDATE platform_users SET
    permissions=COALESCE($2::jsonb,permissions),
    is_active=COALESCE($3,is_active),updated_at=NOW()
   WHERE id=$1 RETURNING id::text,email,display_name,role_code,permissions,is_active`,
  [id,permissions===undefined?null:JSON.stringify(permissions),isActive??null],
 );
 await query("INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,resource_id,details) VALUES ($1,'PLATFORM_SUB_ADMIN_UPDATED','platform_users',$2,$3::jsonb)",[user.id,id,JSON.stringify({permissions,isActive})]);
 return NextResponse.json({ok:true,user:updated.rows[0]},{headers:{"Cache-Control":"no-store"}});
}
