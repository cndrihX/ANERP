import { NextRequest,NextResponse } from "next/server";
import { db } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";

export const dynamic="force-dynamic";
export async function PATCH(request:NextRequest,context:{params:Promise<{id:string}>}){
 const user=await getPlatformUser("licenses.manage");
 if(!user||user.roleCode!=="super_admin")return NextResponse.json({error:"Forbidden"},{status:403});
 const {id}=await context.params;
 if(!/^[0-9a-f-]{36}$/i.test(id))return NextResponse.json({error:"Invalid request identifier."},{status:400});
 const body=await request.json().catch(()=>null);
 const status=String(body?.status||"");
 const notes=String(body?.reviewNotes||"").trim().slice(0,1000);
 if(!["reviewed","declined"].includes(status))return NextResponse.json({error:"Select reviewed or declined."},{status:422});
 const client=await db.connect();
 try{
  await client.query("BEGIN");
  const found=await client.query("SELECT id::text,status FROM company_license_requests WHERE id=$1 FOR UPDATE",[id]);
  if(!found.rows[0]){await client.query("ROLLBACK");return NextResponse.json({error:"Licence request not found."},{status:404});}
  if(found.rows[0].status!=="pending"){await client.query("ROLLBACK");return NextResponse.json({error:"This licence request has already been reviewed."},{status:409});}
  const updated=await client.query(
   "UPDATE company_license_requests SET status=$2,reviewed_by=$3,reviewed_at=NOW(),review_notes=$4,updated_at=NOW() WHERE id=$1 RETURNING id::text,status,reviewed_at",
   [id,status,user.id,notes||null]
  );
  await client.query(
   "INSERT INTO platform_audit_log(actor_platform_user_id,action,resource_type,resource_id,details) VALUES($1,$2,'company_license_requests',$3,$4::jsonb)",
   [user.id,status==="reviewed"?"COMPANY_LICENSE_REQUEST_REVIEWED":"COMPANY_LICENSE_REQUEST_DECLINED",id,JSON.stringify({reviewNotes:notes||null})]
  );
  await client.query("COMMIT");
  return NextResponse.json({ok:true,request:updated.rows[0]},{headers:{"Cache-Control":"no-store"}});
 }catch(error){
  await client.query("ROLLBACK").catch(()=>undefined);
  console.error("Company licence request review failed:",error);
  return NextResponse.json({error:"The licence request could not be updated."},{status:500});
 }finally{client.release();}
}
