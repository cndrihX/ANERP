import { createHash } from "node:crypto";
import { NextRequest, NextResponse } from "next/server";
import { db, query } from "@/lib/db";
import { verifyWebhookSignature } from "@/lib/platform-crypto";
import { fulfilPaidPayment } from "@/lib/payments";
import { getPlatformRuntimeSettings } from "@/lib/platform-settings";

export const runtime="nodejs";
export const dynamic="force-dynamic";

export async function POST(request:NextRequest) {
 const raw=await request.text();
 const signature=request.headers.get("stripe-signature")||"";
 const secret=(await getPlatformRuntimeSettings()).payments.stripeWebhookSecret;
 if(!secret || !verifyWebhookSignature(raw,signature,secret,300)) return NextResponse.json({error:"Invalid Stripe signature."},{status:400});
 let event:any;
 try {event=JSON.parse(raw);} catch {return NextResponse.json({error:"Invalid event body."},{status:400});}
 if(!event?.id || typeof event.id!=="string") return NextResponse.json({error:"Stripe event identifier missing."},{status:400});
 const paidTypes=new Set(["checkout.session.completed","checkout.session.async_payment_succeeded"]);
 if(!paidTypes.has(event.type)) return NextResponse.json({received:true,ignored:true});
 const object=event.data?.object||{};
 const paymentId=String(object.metadata?.payment_id||object.client_reference_id||"");
 if(!/^[0-9a-f-]{36}$/i.test(paymentId) || object.payment_status!=="paid" && event.type==="checkout.session.completed") {
   return NextResponse.json({error:"Paid Stripe checkout metadata is invalid."},{status:422});
 }
 const client=await db.connect();
 try {
  await client.query("BEGIN");
  const payloadHash=createHash("sha256").update(raw).digest("hex");
  const inserted=await client.query(
   `INSERT INTO payment_events (provider,event_id,event_type,payload_hash)
    VALUES ('stripe',$1,$2,$3) ON CONFLICT (provider,event_id) DO NOTHING RETURNING id`,
   [event.id,event.type,payloadHash],
  );
  if(!inserted.rowCount) {await client.query("COMMIT");return NextResponse.json({received:true,duplicate:true});}
  await client.query(
   `UPDATE payment_records SET external_reference=COALESCE(external_reference,$2),updated_at=NOW()
     WHERE id=$1 AND provider='stripe'`,
   [paymentId,String(object.id||"")],
  );
  const result=await fulfilPaidPayment(client,paymentId,null);
  await client.query("COMMIT");
  return NextResponse.json({received:true,processed:true,licenseIssued:Boolean(result.license)});
 } catch(error) {
  await client.query("ROLLBACK").catch(()=>undefined);
  console.error("ANERP Stripe webhook processing failed:",error);
  return NextResponse.json({error:"Payment event processing failed."},{status:500});
 } finally {client.release();}
}
