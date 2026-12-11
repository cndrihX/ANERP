import { NextRequest,NextResponse } from "next/server";
import { db,query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";

export const dynamic="force-dynamic";

export async function POST(request:NextRequest,context:{params:Promise<{id:string}>}) {
 const user=await getPlatformUser("tickets.time");
 if(!user) return NextResponse.json({error:"Support time-entry permission is required."},{status:403});
 const {id}=await context.params;
 if(!/^[0-9a-f-]{36}$/i.test(id)) return NextResponse.json({error:"Invalid ticket id."},{status:400});
 const body=await request.json().catch(()=>null);
 const minutes=Number(body?.minutes);
 const note=typeof body?.note==="string"?body.note.trim():"";
 const billable=body?.billable!==false;
 if(!Number.isInteger(minutes)||minutes<1||minutes>1440||note.length<3||note.length>1000) return NextResponse.json({error:"Enter 1–1,440 minutes and a short work note."},{status:422});
 const client=await db.connect();
 try {
  await client.query("BEGIN");
  const ticket=await client.query(
   "SELECT id::text,billable,hourly_rate::numeric AS hourly_rate,currency,billable_minutes FROM support_tickets WHERE id=$1 FOR UPDATE",
   [id],
  );
  const record=ticket.rows[0];
  if(!record) {await client.query("ROLLBACK");return NextResponse.json({error:"Ticket not found."},{status:404});}
  if(billable && (!record.billable || Number(record.hourly_rate)<=0)) {await client.query("ROLLBACK");return NextResponse.json({error:"This ticket is not approved for billable support time."},{status:409});}
  await client.query(
   `INSERT INTO support_time_entries (ticket_id,platform_user_id,minutes,hourly_rate,currency,note,billable)
    VALUES ($1,$2,$3,$4,$5,$6,$7)`,
   [id,user.id,minutes,billable?record.hourly_rate:0,record.currency,note,billable],
  );
  const aggregate=await client.query(
   "SELECT COALESCE(SUM(minutes) FILTER (WHERE billable),0)::int AS billable_minutes FROM support_time_entries WHERE ticket_id=$1",
   [id],
  );
  const billableMinutes=Number(aggregate.rows[0].billable_minutes);
  const total=billableMinutes>0?Math.ceil(billableMinutes/60)*Number(record.hourly_rate):0;
  await client.query(
   `UPDATE support_tickets SET billable_minutes=$2,total_amount=$3,
       billing_status=CASE WHEN $2>0 THEN 'pending' ELSE billing_status END,updated_at=NOW()
     WHERE id=$1`,
   [id,billableMinutes,total],
  );
  await client.query(
   `INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,resource_id,details)
    VALUES ($1,'SUPPORT_TIME_RECORDED','support_tickets',$2,$3::jsonb)`,
   [user.id,id,JSON.stringify({minutes,billable,billableMinutes,total,currency:record.currency})],
  );
  await client.query("COMMIT");
  return NextResponse.json({ok:true,billableMinutes,totalAmount:total,currency:record.currency,roundedHours:Math.ceil(billableMinutes/60)},{headers:{"Cache-Control":"no-store"}});
 } catch(error) {
  await client.query("ROLLBACK").catch(()=>undefined);
  console.error("ANERP support time entry failed:",error);
  return NextResponse.json({error:"Support time could not be recorded."},{status:500});
 } finally {client.release();}
}
