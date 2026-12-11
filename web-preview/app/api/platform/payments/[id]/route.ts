import { NextRequest, NextResponse } from "next/server";
import { db } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";
import { fulfilPaidPayment } from "@/lib/payments";

export const dynamic = "force-dynamic";

export async function PATCH(request:NextRequest,context:{params:Promise<{id:string}>}) {
  const user=await getPlatformUser("payments.review");
  if(!user || user.roleCode!=="super_admin") return NextResponse.json({error:"Only the platform super-admin may approve subscription payments."},{status:403});
  const {id}=await context.params;
  if(!/^[0-9a-f-]{36}$/i.test(id)) return NextResponse.json({error:"Invalid payment identifier."},{status:400});
  const bodyValue=await request.json().catch(()=>null);
  if(!bodyValue || typeof bodyValue!=="object") return NextResponse.json({error:"Invalid payment decision."},{status:400});
  const action=String((bodyValue as Record<string,unknown>).action||"");
  const note=typeof (bodyValue as Record<string,unknown>).note==="string" ? String((bodyValue as Record<string,unknown>).note).slice(0,1000) : null;
  const client=await db.connect();
  try {
    await client.query("BEGIN");
    const record=await client.query("SELECT id::text,status FROM payment_records WHERE id=$1 FOR UPDATE",[id]);
    if(!record.rows[0]) {
      await client.query("ROLLBACK");
      return NextResponse.json({error:"Payment record not found."},{status:404});
    }
    if(action==="approve") {
      const result=await fulfilPaidPayment(client,id,Number(user.id));
      await client.query(
        `INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,resource_id,details)
         VALUES ($1,'BANK_DEPOSIT_RECEIPT_APPROVED','payment_records',$2,$3::jsonb)`,
        [user.id,id,JSON.stringify({license:result.license})],
      );
      await client.query("COMMIT");
      return NextResponse.json({ok:true,paymentId:id,license:result.license},{headers:{"Cache-Control":"no-store"}});
    }
    if(action==="reject") {
      if(!["pending","pending_review"].includes(record.rows[0].status)) {
        await client.query("ROLLBACK");
        return NextResponse.json({error:"Only pending payments can be rejected."},{status:409});
      }
      await client.query(
        "UPDATE payment_records SET status='rejected',reviewed_by=$2,reviewed_at=NOW(),notes=concat_ws(E'\\n',notes,$3),updated_at=NOW() WHERE id=$1",
        [id,user.id,note||"Rejected by ANERP billing review"],
      );
      await client.query(
        `INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,resource_id,details)
         VALUES ($1,'BANK_DEPOSIT_RECEIPT_REJECTED','payment_records',$2,$3::jsonb)`,
        [user.id,id,JSON.stringify({note})],
      );
      await client.query("COMMIT");
      return NextResponse.json({ok:true,status:"rejected"},{headers:{"Cache-Control":"no-store"}});
    }
    await client.query("ROLLBACK");
    return NextResponse.json({error:"Decision must be approve or reject."},{status:422});
  } catch(error) {
    await client.query("ROLLBACK").catch(()=>undefined);
    console.error("ANERP payment review failed:",error);
    return NextResponse.json({error:"Payment review could not be completed."},{status:500});
  } finally { client.release(); }
}
