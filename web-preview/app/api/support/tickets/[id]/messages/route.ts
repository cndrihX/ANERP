import { NextRequest, NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPlatformUser, getPortalUser } from "@/lib/platform-auth";

export const dynamic="force-dynamic";

export async function GET(_request:NextRequest,context:{params:Promise<{id:string}>}) {
 const {id}=await context.params;
 if(!/^[0-9a-f-]{36}$/i.test(id)) return NextResponse.json({error:"Invalid ticket id."},{status:400});
 const platform=await getPlatformUser("tickets.read");
 const portal=platform?null:await getPortalUser();
 if(!platform && !portal) return NextResponse.json({error:"Sign in to view this ticket."},{status:401});
 const result=await query(
  `SELECT m.id,m.author_type,m.author_id,m.message,m.created_at,
          CASE WHEN m.author_type='platform' THEN pu.display_name ELSE cu.display_name END AS author_name
     FROM support_ticket_messages m
     JOIN support_tickets t ON t.id=m.ticket_id
     LEFT JOIN platform_users pu ON m.author_type='platform' AND pu.id=m.author_id
     LEFT JOIN portal_users cu ON m.author_type='portal' AND cu.id=m.author_id
    WHERE m.ticket_id=$1 AND ($2::uuid IS NULL OR t.company_id=$2)
    ORDER BY m.created_at ASC LIMIT 500`,
  [id,portal?.companyId||null],
 );
 if(!result.rowCount) {
  const exists=await query("SELECT id FROM support_tickets WHERE id=$1",[id]);
  if(!exists.rowCount) return NextResponse.json({error:"Ticket not found."},{status:404});
  if(!platform) return NextResponse.json({error:"Ticket not found."},{status:404});
 }
 return NextResponse.json({messages:result.rows},{headers:{"Cache-Control":"no-store"}});
}

export async function POST(request:NextRequest,context:{params:Promise<{id:string}>}) {
 const {id}=await context.params;
 if(!/^[0-9a-f-]{36}$/i.test(id)) return NextResponse.json({error:"Invalid ticket id."},{status:400});
 const platform=await getPlatformUser("tickets.reply");
 const portal=platform?null:await getPortalUser();
 if(!platform && !portal) return NextResponse.json({error:"Sign in to reply to this ticket."},{status:401});
 const body=await request.json().catch(()=>null);
 const message=body&&typeof body.message==="string"?body.message.trim():"";
 if(message.length<2 || message.length>8000) return NextResponse.json({error:"Reply must contain 2 to 8,000 characters."},{status:422});
 const ticket=await query<{id:string;company_id:string;status:string}>(
  `SELECT id::text,company_id::text,status FROM support_tickets
    WHERE id=$1 AND ($2::uuid IS NULL OR company_id=$2)`,
  [id,portal?.companyId||null],
 );
 if(!ticket.rows[0]) return NextResponse.json({error:"Ticket not found."},{status:404});
 if(ticket.rows[0].status==="closed") return NextResponse.json({error:"This ticket is closed."},{status:409});
 const result=await query(
  `INSERT INTO support_ticket_messages (ticket_id,author_type,author_id,message)
   VALUES ($1,$2,$3,$4) RETURNING id,created_at`,
  [id,platform?"platform":"portal",platform?Number(platform.id):Number(portal!.id),message],
 );
 if(platform) {
  await query("UPDATE support_tickets SET status='waiting_customer',updated_at=NOW() WHERE id=$1 AND status<>'closed'",[id]);
 } else {
  await query("UPDATE support_tickets SET status='open',updated_at=NOW() WHERE id=$1 AND status='waiting_customer'",[id]);
 }
 return NextResponse.json({ok:true,message:result.rows[0]},{status:201,headers:{"Cache-Control":"no-store"}});
}
