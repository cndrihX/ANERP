import { NextRequest, NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPlatformUser, getPortalUser } from "@/lib/platform-auth";

export const dynamic="force-dynamic";

export async function GET() {
 const platform=await getPlatformUser("tickets.read");
 if(platform) {
  const result=await query(
   `SELECT t.id::text,t.ticket_number,t.company_id::text,c.display_name AS company_name,
           b.name AS branch_name,t.subject,t.category,t.priority,t.status,t.billable,t.hourly_rate::text,
           t.currency,t.billable_minutes,t.total_amount::text,t.billing_status,t.created_at,t.updated_at,
           pu.display_name AS assignee
      FROM support_tickets t JOIN platform_companies c ON c.id=t.company_id
      LEFT JOIN platform_branches b ON b.id=t.branch_id
      LEFT JOIN platform_users pu ON pu.id=t.assigned_to
     ORDER BY CASE t.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END,
              t.created_at DESC LIMIT 300`,
  );
  return NextResponse.json({tickets:result.rows},{headers:{"Cache-Control":"no-store"}});
 }
 const portal=await getPortalUser();
 if(!portal) return NextResponse.json({error:"Sign in to view support tickets."},{status:401});
 const result=await query(
  `SELECT t.id::text,t.ticket_number,t.subject,t.category,t.priority,t.status,t.billable,
          t.hourly_rate::text,t.currency,t.billable_minutes,t.total_amount::text,t.billing_status,
          t.created_at,t.updated_at,pu.display_name AS assignee
     FROM support_tickets t LEFT JOIN platform_users pu ON pu.id=t.assigned_to
    WHERE t.company_id=$1 ORDER BY t.created_at DESC LIMIT 200`,
  [portal.companyId],
 );
 return NextResponse.json({tickets:result.rows},{headers:{"Cache-Control":"no-store"}});
}

export async function POST(request:NextRequest) {
 const portal=await getPortalUser();
 if(!portal || !["company_admin","support"].includes(portal.roleCode)) return NextResponse.json({error:"Company administrator or support portal access is required."},{status:403});
 const value=await request.json().catch(()=>null);
 if(!value || typeof value!=="object") return NextResponse.json({error:"Invalid support request."},{status:400});
 const body=value as Record<string,unknown>;
 const subject=typeof body.subject==="string"?body.subject.trim():"";
 const description=typeof body.description==="string"?body.description.trim():"";
 const category=String(body.category||"general");
 const priority=String(body.priority||"normal");
 const branchId=typeof body.branchId==="string"?body.branchId:null;
 const billableRequested=body.billableRequested===true;
 if(!subject || subject.length>200 || description.length<10 || description.length>8000 ||
    !["general","installation","licensing","billing","bug","training","feature"].includes(category) ||
    !["low","normal","high","urgent"].includes(priority) ||
    (branchId!==null && !/^[0-9a-f-]{36}$/i.test(branchId))) {
  return NextResponse.json({error:"Enter a clear subject, description and valid category."},{status:422});
 }
 if(billableRequested && body.agreeBillableHourly!==true) {
  return NextResponse.json({error:"Confirm that you agree to the published hourly support rate before requesting billable work."},{status:422});
 }
 const company=await query("SELECT id FROM platform_companies WHERE id=$1 AND status='active'",[portal.companyId]);
 if(!company.rowCount) return NextResponse.json({error:"Your company account is inactive."},{status:403});
 if(branchId) {
  const branch=await query("SELECT id FROM platform_branches WHERE id=$1 AND company_id=$2 AND is_active=TRUE",[branchId,portal.companyId]);
  if(!branch.rowCount) return NextResponse.json({error:"Selected branch is not active for your company."},{status:422});
 }
 let rate:number|null=null,currency="PGK";
 if(billableRequested) {
  const setting=await query<{value:any}>("SELECT value FROM platform_settings WHERE key='support_hourly_rate'");
  const config=setting.rows[0]?.value;
  rate=Number(config?.amount||0);
  currency=String(config?.currency||"PGK");
  if(!Number.isFinite(rate)||rate<=0) return NextResponse.json({error:"Hourly support pricing has not yet been configured. Submit the ticket as non-billable or contact ANERP."},{status:409});
 }
 const created=await query<{id:string;ticket_number:string;status:string}>(
  `INSERT INTO support_tickets
    (company_id,branch_id,opened_by_portal_user,subject,category,priority,status,description,billable,hourly_rate,currency,billing_status)
   VALUES ($1,$2,$3,$4,$5,$6,'open',$7,$8,$9,$10,$11)
   RETURNING id::text,ticket_number::text,status`,
  [portal.companyId,branchId,portal.id,subject,category,priority,description,billableRequested,rate,currency,billableRequested?"not_ready":"not_billable"],
 );
 await query(
  "INSERT INTO support_ticket_messages (ticket_id,author_type,author_id,message) VALUES ($1,'portal',$2,$3)",
  [created.rows[0].id,portal.id,description],
 );
 return NextResponse.json({ok:true,ticket:created.rows[0],hourlyRate:rate,currency},{status:201,headers:{"Cache-Control":"no-store"}});
}
