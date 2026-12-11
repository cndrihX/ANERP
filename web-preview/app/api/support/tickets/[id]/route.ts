import { NextRequest,NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";

export const dynamic="force-dynamic";

export async function PATCH(request:NextRequest,context:{params:Promise<{id:string}>}) {
 const user=await getPlatformUser("tickets.assign");
 if(!user) return NextResponse.json({error:"Support administrator access is required."},{status:403});
 const {id}=await context.params;
 if(!/^[0-9a-f-]{36}$/i.test(id)) return NextResponse.json({error:"Invalid ticket id."},{status:400});
 const body=await request.json().catch(()=>null);
 if(!body || typeof body!=="object") return NextResponse.json({error:"Invalid ticket update."},{status:400});
 const value=body as Record<string,unknown>;
 const status=value.status===undefined?undefined:String(value.status);
 const priority=value.priority===undefined?undefined:String(value.priority);
 const assignedTo=value.assignedTo===undefined?undefined:(value.assignedTo===null?null:Number(value.assignedTo));
 const billable=value.billable===undefined?undefined:value.billable===true;
 if(status!==undefined && !["open","in_progress","waiting_customer","resolved","closed"].includes(status)) return NextResponse.json({error:"Invalid ticket status."},{status:422});
 if(priority!==undefined && !["low","normal","high","urgent"].includes(priority)) return NextResponse.json({error:"Invalid ticket priority."},{status:422});
 if(assignedTo!==undefined && assignedTo!==null && (!Number.isInteger(assignedTo)||assignedTo<1)) return NextResponse.json({error:"Invalid assignee."},{status:422});
 if(assignedTo) {
  const valid=await query("SELECT id FROM platform_users WHERE id=$1 AND is_active=TRUE",[assignedTo]);
  if(!valid.rowCount) return NextResponse.json({error:"Selected support agent is unavailable."},{status:422});
 }
 const current=await query<{id:string;billable:boolean;hourly_rate:string|null;total_amount:string}>(
  "SELECT id::text,billable,hourly_rate::text,total_amount::text FROM support_tickets WHERE id=$1",[id]);
 if(!current.rows[0]) return NextResponse.json({error:"Ticket not found."},{status:404});
 let rate=current.rows[0].hourly_rate;
 if(billable===true && !current.rows[0].billable) {
  const setting=await query<{value:any}>("SELECT value FROM platform_settings WHERE key='support_hourly_rate'");
  const conf=setting.rows[0]?.value;
  const configured=Number(conf?.amount||0);
  if(!Number.isFinite(configured)||configured<=0) return NextResponse.json({error:"Set the hourly rate in support settings before marking tickets billable."},{status:409});
  rate=String(configured);
 }
 if(billable===false) {
  const time=await query("SELECT id FROM support_time_entries WHERE ticket_id=$1 AND billable=TRUE LIMIT 1",[id]);
  if(time.rowCount) return NextResponse.json({error:"Cannot make a ticket non-billable after billable time was recorded. Waive the charge instead."},{status:409});
 }
 const result=await query(
  `UPDATE support_tickets SET
     status=COALESCE($2,status),priority=COALESCE($3,priority),
     assigned_to=CASE WHEN $4::boolean THEN $5 ELSE assigned_to END,
     billable=COALESCE($6,billable),
     hourly_rate=CASE WHEN $6::boolean THEN $7 ELSE hourly_rate END,
     billing_status=CASE WHEN $6=TRUE THEN 'not_ready' WHEN $6=FALSE THEN 'not_billable' ELSE billing_status END,
     resolved_at=CASE WHEN $2='resolved' THEN NOW() WHEN $2='closed' THEN COALESCE(resolved_at,NOW()) ELSE resolved_at END,
     updated_at=NOW()
   WHERE id=$1 RETURNING id::text,status,priority,billable,hourly_rate::text,currency,billing_status,total_amount::text`,
  [id,status||null,priority||null,assignedTo!==undefined,assignedTo??null,billable??null,billable===true?rate:null],
 );
 await query(
  `INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,resource_id,details)
   VALUES ($1,'SUPPORT_TICKET_UPDATED','support_tickets',$2,$3::jsonb)`,
  [user.id,id,JSON.stringify({status,priority,assignedTo,billable})],
 );
 return NextResponse.json({ok:true,ticket:result.rows[0]},{headers:{"Cache-Control":"no-store"}});
}
