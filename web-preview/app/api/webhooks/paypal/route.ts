import { createHash } from "node:crypto";
import { NextRequest, NextResponse } from "next/server";
import { db } from "@/lib/db";
import { fulfilPaidPayment } from "@/lib/payments";
import { getPlatformRuntimeSettings } from "@/lib/platform-settings";

export const runtime="nodejs";
export const dynamic="force-dynamic";

function paypalBase(mode:"sandbox"|"live") {
 return mode==="live"?"https://api-m.paypal.com":"https://api-m.sandbox.paypal.com";
}

async function accessToken(base:string, clientId:string, clientSecret:string) {
 const auth=Buffer.from(clientId+":"+clientSecret).toString("base64");
 const result=await fetch(base+"/v1/oauth2/token",{method:"POST",headers:{Authorization:"Basic "+auth,"Content-Type":"application/x-www-form-urlencoded"},body:"grant_type=client_credentials",cache:"no-store"});
 if(!result.ok) throw new Error("PayPal OAuth failed");
 return (await result.json() as {access_token:string}).access_token;
}

export async function POST(request:NextRequest) {
 const payments=(await getPlatformRuntimeSettings()).payments;
 const webhookId=payments.paypalWebhookId;
 if(!payments.paypalEnabled || !webhookId || !payments.paypalClientId || !payments.paypalClientSecret) {
  return NextResponse.json({error:"PayPal webhook is not configured."},{status:503});
 }
 const raw=await request.text();
 let event:any;
 try {event=JSON.parse(raw);} catch {return NextResponse.json({error:"Invalid webhook payload."},{status:400});}
 const headers={
  "auth_algo":request.headers.get("paypal-auth-algo")||"",
  "cert_url":request.headers.get("paypal-cert-url")||"",
  "transmission_id":request.headers.get("paypal-transmission-id")||"",
  "transmission_sig":request.headers.get("paypal-transmission-sig")||"",
  "transmission_time":request.headers.get("paypal-transmission-time")||"",
  "webhook_id":webhookId,
  "webhook_event":event
 };
 try {
  const base=paypalBase(payments.paypalMode);
  const token=await accessToken(base,payments.paypalClientId,payments.paypalClientSecret);
  const verification=await fetch(base+"/v1/notifications/verify-webhook-signature",{
   method:"POST",
   headers:{Authorization:"Bearer "+token,"Content-Type":"application/json"},
   body:JSON.stringify(headers),
   cache:"no-store"
  });
  const verified=await verification.json() as {verification_status?:string};
  if(!verification.ok || verified.verification_status!=="SUCCESS") return NextResponse.json({error:"PayPal webhook signature verification failed."},{status:400});
  if(event.event_type!=="PAYMENT.CAPTURE.COMPLETED") return NextResponse.json({received:true,ignored:true});
  const resource=event.resource||{};
  const orderId=resource.supplementary_data?.related_ids?.order_id || resource.invoice_id || null;
  const customPaymentId=resource.custom_id || resource.purchase_units?.[0]?.custom_id || null;
  if(typeof event.id!=="string" || (typeof orderId!=="string" && typeof customPaymentId!=="string")) return NextResponse.json({error:"PayPal event references are missing."},{status:422});
  const client=await db.connect();
  try {
   await client.query("BEGIN");
   const payment=await client.query(
    `SELECT id::text FROM payment_records
      WHERE provider='paypal' AND (
        ($1::text IS NOT NULL AND external_reference=$1)
        OR ($2::uuid IS NOT NULL AND id=$2::uuid)
      ) LIMIT 1`,
    [orderId, typeof customPaymentId==="string" && /^[0-9a-f-]{36}$/i.test(customPaymentId) ? customPaymentId : null],
   );
   if(!payment.rows[0]) {
    await client.query("COMMIT");
    return NextResponse.json({received:true,unmatched:true});
   }
   const inserted=await client.query(
    `INSERT INTO payment_events (provider,event_id,event_type,payload_hash)
     VALUES ('paypal',$1,$2,$3) ON CONFLICT (provider,event_id) DO NOTHING RETURNING id`,
    [event.id,event.event_type,createHash("sha256").update(raw).digest("hex")],
   );
   if(!inserted.rowCount) {
    await client.query("COMMIT");
    return NextResponse.json({received:true,duplicate:true});
   }
   const result=await fulfilPaidPayment(client,payment.rows[0].id,null);
   await client.query("COMMIT");
   return NextResponse.json({received:true,processed:true,licenseIssued:Boolean(result.license)});
  } catch(error) {
   await client.query("ROLLBACK").catch(()=>undefined);
   throw error;
  } finally {client.release();}
 } catch(error) {
  console.error("ANERP PayPal webhook processing failed:",error);
  return NextResponse.json({error:"PayPal webhook processing failed."},{status:500});
 }
}
