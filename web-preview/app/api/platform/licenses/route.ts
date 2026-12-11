import { NextRequest,NextResponse } from "next/server";
import { db,query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";
import { decryptPlatformSecret,encryptPlatformSecret,hashServerValue,newLicenseKey } from "@/lib/platform-crypto";

export const dynamic="force-dynamic";

export async function GET(){
 const user=await getPlatformUser("licenses.read");
 if(!user||user.roleCode!=="super_admin")return NextResponse.json({error:"Forbidden"},{status:403});
 const result=await query(
  `SELECT l.id::text,l.status,l.issued_at,l.starts_at,l.expires_at,l.activated_at,
          l.installation_id::text,l.last_validated_at,l.notes,
          COALESCE(l.metadata->'operatingLocations','[]'::jsonb) AS operating_locations,
          c.id::text AS company_id,c.display_name AS company_name,
          p.code AS plan_code,p.name AS plan_name,p.duration_months
     FROM licenses l JOIN platform_companies c ON c.id=l.company_id
     JOIN license_plans p ON p.code=l.plan_code
    ORDER BY l.created_at DESC LIMIT 500`
 );
 return NextResponse.json({licenses:result.rows},{headers:{"Cache-Control":"no-store"}});
}

export async function POST(request:NextRequest){
 const user=await getPlatformUser("licenses.manage");
 if(!user||user.roleCode!=="super_admin")return NextResponse.json({error:"Only the platform super-admin may issue company licences."},{status:403});
 const body=await request.json().catch(()=>null);
 if(!body||typeof body!=="object")return NextResponse.json({error:"Invalid company licence request."},{status:400});
 const companyId=typeof body.companyId==="string"?body.companyId:"";
 const planCode=typeof body.planCode==="string"?body.planCode:"";
 const notes=typeof body.notes==="string"?body.notes.trim().slice(0,1000):null;
 if(!/^[0-9a-f-]{36}$/i.test(companyId)||!["ova_quarterly","ova_half_year","ova_annual"].includes(planCode))return NextResponse.json({error:"Select a company and a valid subscription term."},{status:422});
 const client=await db.connect();
 try{
  await client.query("BEGIN");
  const company=await client.query("SELECT id::text,display_name,status FROM platform_companies WHERE id=$1 FOR UPDATE",[companyId]);
  const plan=await client.query("SELECT code,name,duration_months,active FROM license_plans WHERE code=$1 FOR SHARE",[planCode]);
  if(!company.rows[0]||company.rows[0].status!=="active"||!plan.rows[0]||!plan.rows[0].active){
   await client.query("ROLLBACK");return NextResponse.json({error:"The selected company or plan is inactive."},{status:422});
  }
  const locations=await client.query(
   "SELECT branch_code AS code,name,location FROM platform_branches WHERE company_id=$1 AND is_active=TRUE ORDER BY name",
   [companyId]
  );
  const metadata={coverage:"company",operatingLocations:locations.rows};
  const existing=await client.query(
   "SELECT id::text,status,expires_at,key_ciphertext,key_revealed_at FROM licenses WHERE company_id=$1 ORDER BY created_at DESC LIMIT 1 FOR UPDATE",
   [companyId]
  );
  const current=existing.rows[0];
  if(current&&["suspended","revoked"].includes(current.status)){
   await client.query("ROLLBACK");
   return NextResponse.json({error:"This company subscription is suspended or revoked. Review its status before renewing it.",activeLicenseId:current.id},{status:409});
  }
  let license:any;let licenseKey:string|undefined;
  const action=current?"COMPANY_LICENSE_RENEWED":"COMPANY_LICENSE_ISSUED";
  if(current){
   const renewed=await client.query(
    `UPDATE licenses SET plan_code=$2,
       expires_at=GREATEST(expires_at,NOW())+make_interval(months=>$3),
       metadata=$4::jsonb,status='active',updated_by=$5,updated_at=NOW(),notes=COALESCE($6,notes)
      WHERE id=$1 RETURNING id::text,issued_at,starts_at,expires_at,status`,
    [current.id,planCode,plan.rows[0].duration_months,JSON.stringify(metadata),user.id,notes]
   );
   license=renewed.rows[0];
   if(!current.key_revealed_at&&current.key_ciphertext){
    licenseKey=decryptPlatformSecret(current.key_ciphertext);
    await client.query("UPDATE licenses SET key_revealed_at=NOW(),updated_at=NOW() WHERE id=$1",[current.id]);
   }
  }else{
   licenseKey=newLicenseKey();
   const keyHash=hashServerValue("license-key",licenseKey);
   const ciphertext=encryptPlatformSecret(licenseKey);
   const inserted=await client.query(
    `INSERT INTO licenses
      (company_id,plan_code,key_hash,key_ciphertext,key_encryption_version,status,starts_at,expires_at,created_by,updated_by,notes,metadata)
     VALUES ($1,$2,$3,$4,1,'active',NOW(),NOW()+make_interval(months=>$5),$6,$6,$7,$8::jsonb)
     RETURNING id::text,issued_at,starts_at,expires_at,status`,
    [companyId,planCode,keyHash,ciphertext,plan.rows[0].duration_months,user.id,notes,JSON.stringify(metadata)]
   );
   license=inserted.rows[0];
  }
  await client.query(
   `INSERT INTO platform_audit_log(actor_platform_user_id,action,resource_type,resource_id,details)
    VALUES($1,$2,'licenses',$3,$4::jsonb)`,
   [user.id,action,license.id,JSON.stringify({companyId,planCode,durationMonths:plan.rows[0].duration_months,coverage:"company",operatingLocationCount:locations.rowCount})]
  );
  await client.query("COMMIT");
  return NextResponse.json({
   ok:true,renewed:Boolean(current),license,company:company.rows[0],plan:plan.rows[0],
   locationsCovered:locations.rows,...(licenseKey?{licenseKey}:{}),
   keyNotice:licenseKey?"Your company-wide activation key is shown once. Copy it securely to the company IT administrator.":"The company licence has been renewed. The existing activation key remains unchanged.",
  },{status:current?200:201,headers:{"Cache-Control":"no-store"}});
 }catch(error){
  await client.query("ROLLBACK").catch(()=>undefined);
  console.error("ANERP company licence issue failed:",error);
  return NextResponse.json({error:"The company licence could not be issued."},{status:500});
 }finally{client.release();}
}
