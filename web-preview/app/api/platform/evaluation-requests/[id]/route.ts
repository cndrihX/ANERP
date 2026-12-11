import { randomBytes } from "node:crypto";
import { NextRequest,NextResponse } from "next/server";
import { db } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";
import { hashPassword } from "@/lib/password";

export const dynamic="force-dynamic";

export async function PATCH(request:NextRequest,context:{params:Promise<{id:string}>}) {
 const user=await getPlatformUser("companies.manage");
 if(!user || user.roleCode!=="super_admin")return NextResponse.json({error:"Only the platform super-admin may approve evaluation access."},{status:403});
 const {id}=await context.params;
 if(!/^\d+$/.test(id))return NextResponse.json({error:"Invalid evaluation request."},{status:400});
 const body=await request.json().catch(()=>null);
 if(!body || typeof body!=="object")return NextResponse.json({error:"Invalid decision."},{status:400});
 const action=String(body.action||"");
 const role=String(body.role||"employee");
 const days=Number(body.days);
 const note=typeof body.note==="string"?body.note.trim().slice(0,1000):null;
 if(!["approve","decline"].includes(action))return NextResponse.json({error:"Choose approve or decline."},{status:422});
 if(action==="approve" && (!["owner","employee","viewer"].includes(role)||![7,14,30].includes(days))) {
  return NextResponse.json({error:"Select an approved demo role and a 7, 14 or 30 day trial."},{status:422});
 }

 const client=await db.connect();
 try{
  await client.query("BEGIN");
  const found=await client.query(
   `SELECT id,company_name,contact_name,email,requested_role,status
      FROM evaluation_access_requests WHERE id=$1 FOR UPDATE`,
   [id],
  );
  const requestRow=found.rows[0];
  if(!requestRow){await client.query("ROLLBACK");return NextResponse.json({error:"Evaluation request not found."},{status:404});}
  if(requestRow.status!=="pending"){await client.query("ROLLBACK");return NextResponse.json({error:"This evaluation request has already been reviewed."},{status:409});}
  if(action==="decline"){
   await client.query(
    `UPDATE evaluation_access_requests SET status='declined',reviewed_by=$2,reviewed_at=NOW(),reviewer_note=$3 WHERE id=$1`,
    [id,user.id,note],
   );
   await client.query(
    `INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,resource_id,details)
     VALUES ($1,'EVALUATION_ACCESS_DECLINED','evaluation_access_requests',$2,$3::jsonb)`,
    [user.id,id,JSON.stringify({email:requestRow.email,note})],
   );
   await client.query("COMMIT");
   return NextResponse.json({ok:true,status:"declined"},{headers:{"Cache-Control":"no-store"}});
  }

  const demo=await client.query(
   "SELECT id::text,name,slug FROM companies WHERE slug=$1 AND is_demo=TRUE AND is_active=TRUE FOR UPDATE",
   [process.env.DEMO_COMPANY_SLUG||"kumul-trade-demo"],
  );
  if(!demo.rows[0]){await client.query("ROLLBACK");return NextResponse.json({error:"The configured synthetic demo company is unavailable. No account was created."},{status:503});}
  const duplicate=await client.query("SELECT id FROM users WHERE lower(email)=lower($1) LIMIT 1",[requestRow.email]);
  if(duplicate.rowCount){await client.query("ROLLBACK");return NextResponse.json({error:"An account with this email already exists. Resolve the existing account before issuing trial access."},{status:409});}

  const temporaryPassword=randomBytes(18).toString("base64url");
  const passwordHash=hashPassword(temporaryPassword);
  const inserted=await client.query(
   `INSERT INTO users (name,email,password_hash,is_active,created_at)
    VALUES ($1,$2,$3,TRUE,NOW()) RETURNING id::text,name,email`,
   [requestRow.contact_name,requestRow.email,passwordHash],
  );
  const expires=await client.query<{expires_at:Date}>(
   "SELECT NOW()+make_interval(days=>$1) AS expires_at",
   [days],
  );
  await client.query(
   `INSERT INTO company_user (company_id,user_id,branch_id,role_code,is_active,access_expires_at)
    VALUES ($1,$2,NULL,$3,TRUE,$4)`,
   [demo.rows[0].id,inserted.rows[0].id,role,expires.rows[0].expires_at],
  );
  await client.query(
   `UPDATE evaluation_access_requests
      SET status='approved',reviewed_by=$2,reviewed_at=NOW(),trial_user_id=$3,
          trial_expires_at=$4,reviewer_note=$5
    WHERE id=$1`,
   [id,user.id,inserted.rows[0].id,expires.rows[0].expires_at,note],
  );
  await client.query(
   `INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,resource_id,details)
    VALUES ($1,'EVALUATION_ACCESS_APPROVED','evaluation_access_requests',$2,$3::jsonb)`,
   [user.id,id,JSON.stringify({email:requestRow.email,role,days,expiresAt:expires.rows[0].expires_at})],
  );
  await client.query("COMMIT");
  return NextResponse.json({
   ok:true,status:"approved",
   trialAccount:{name:inserted.rows[0].name,email:inserted.rows[0].email,role,expiresAt:expires.rows[0].expires_at},
   temporaryPassword,
   notice:"This account can only view the synthetic demo company. No customer ERP data is stored in the online evaluation workspace."
  },{status:200,headers:{"Cache-Control":"no-store"}});
 }catch(error){
  await client.query("ROLLBACK").catch(()=>undefined);
  console.error("ANERP evaluation access approval failed:",error);
  return NextResponse.json({error:"Evaluation access could not be provisioned."},{status:500});
 }finally{client.release();}
}
