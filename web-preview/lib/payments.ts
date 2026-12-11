import type { PoolClient } from "pg";
import { decryptPlatformSecret,encryptPlatformSecret,hashServerValue,newLicenseKey } from "@/lib/platform-crypto";

async function issueOrRenewCompanyLicence(client:PoolClient,payment:any,platformUserId:number|null){
 const locations=await client.query(
  "SELECT branch_code AS code,name,location FROM platform_branches WHERE company_id=$1 AND is_active=TRUE ORDER BY name",
  [payment.company_id]
 );
 const metadata={coverage:"company",operatingLocations:locations.rows};
 const existing=await client.query(
  "SELECT id::text,status,expires_at,key_ciphertext,key_revealed_at FROM licenses WHERE company_id=$1 ORDER BY created_at DESC LIMIT 1 FOR UPDATE",
  [payment.company_id]
 );
 const current=existing.rows[0];
 if(current&&["suspended","revoked"].includes(current.status))throw new Error("The company subscription is suspended or revoked. A super-admin must review it before renewal.");
 if(current){
  const updated=await client.query(
   `UPDATE licenses SET expires_at=GREATEST(expires_at,NOW())+make_interval(months=>$2),
       status='active',plan_code=$4,metadata=$5::jsonb,updated_at=NOW(),updated_by=$3
     WHERE id=$1 RETURNING id::text,expires_at,status`,
   [current.id,payment.duration_months,platformUserId,payment.plan_code,JSON.stringify(metadata)]
  );
  return {...updated.rows[0],renewed:true,scope:"company",operatingLocations:locations.rows};
 }
 const key=newLicenseKey();
 const keyHash=hashServerValue("license-key",key);
 const ciphertext=encryptPlatformSecret(key);
 const inserted=await client.query(
  `INSERT INTO licenses
    (company_id,plan_code,key_hash,key_ciphertext,key_encryption_version,status,starts_at,expires_at,created_by,updated_by,metadata)
   VALUES($1,$2,$3,$4,1,'active',NOW(),NOW()+make_interval(months=>$5),$6,$6,$7::jsonb)
   RETURNING id::text,expires_at,status`,
  [payment.company_id,payment.plan_code,keyHash,ciphertext,payment.duration_months,platformUserId,JSON.stringify(metadata)]
 );
 return {...inserted.rows[0],renewed:false,scope:"company",keyIssued:true,operatingLocations:locations.rows};
}

export async function fulfilPaidPayment(client:PoolClient,paymentId:string,platformUserId:number|null){
 const result=await client.query(
  `SELECT p.id::text,p.company_id::text,p.plan_code,p.status,
          lp.name AS plan_name,lp.duration_months
     FROM payment_records p JOIN license_plans lp ON lp.code=p.plan_code
    WHERE p.id=$1 FOR UPDATE OF p`,
  [paymentId]
 );
 const payment=result.rows[0];
 if(!payment)throw new Error("Payment record not found.");
 if(payment.status==="paid"){
  const existing=await client.query(
   "SELECT id::text,expires_at,status FROM licenses WHERE company_id=$1 ORDER BY created_at DESC LIMIT 1",
   [payment.company_id]
  );
  return {alreadyPaid:true,license:existing.rows[0]||null};
 }
 if(!["pending","pending_review"].includes(payment.status))throw new Error("This payment is not eligible for approval.");
 const license=await issueOrRenewCompanyLicence(client,payment,platformUserId);
 await client.query(
  "UPDATE payment_records SET status='paid',paid_at=NOW(),reviewed_by=$2,reviewed_at=NOW(),updated_at=NOW() WHERE id=$1",
  [paymentId,platformUserId]
 );
 await client.query(
  `INSERT INTO platform_audit_log(actor_platform_user_id,action,resource_type,resource_id,details)
   VALUES($1,'SUBSCRIPTION_PAYMENT_APPROVED','payment_records',$2,$3::jsonb)`,
  [platformUserId,paymentId,JSON.stringify({planCode:payment.plan_code,scope:"company",operatingLocationCount:license.operatingLocations.length})]
 );
 return {alreadyPaid:false,license};
}
