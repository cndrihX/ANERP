import { createHash } from "node:crypto";
import { NextRequest, NextResponse } from "next/server";
import { db, query } from "@/lib/db";
import { getPortalUser } from "@/lib/platform-auth";
import { fulfilPaidPayment } from "@/lib/payments";
import { getPlatformRuntimeSettings } from "@/lib/platform-settings";

export const runtime="nodejs";
export const dynamic="force-dynamic";

async function getToken(base:string, clientId:string, clientSecret:string) {
 const auth=Buffer.from(clientId+":"+clientSecret).toString("base64");
 const r=await fetch(base+"/v1/oauth2/token",{method:"POST",headers:{Authorization:"Basic "+auth,"Content-Type":"application/x-www-form-urlencoded"},body:"grant_type=client_credentials",cache:"no-store"});
 if(!r.ok) throw new Error("PayPal authentication failed");
 return (await r.json() as {access_token:string}).access_token;
}

export async function POST(request:NextRequest) {
 const user=await getPortalUser();
 if(!user || !["company_admin","billing"].includes(user.roleCode)) return NextResponse.json({error:"Company billing administrator access is required."},{status:403});
 const payments=(await getPlatformRuntimeSettings()).payments;
 if(!payments.paypalEnabled || !payments.paypalClientId || !payments.paypalClientSecret) return NextResponse.json({error:"PayPal is not enabled by the ANERP platform administrator."},{status:503});
 const body=await request.json().catch(()=>null);
 const orderId=body && typeof body.orderId==="string" ? body.orderId : "";
 if(!/^[A-Z0-9-]{10,100}$/i.test(orderId)) return NextResponse.json({error:"Invalid PayPal order."},{status:400});
 const payment=await query<{id:string;status:string}>(
   "SELECT id::text,status FROM payment_records WHERE company_id=$1 AND provider='paypal' AND external_reference=$2",[user.companyId,orderId]);
 if(!payment.rows[0]) return NextResponse.json({error:"PayPal order not found for this company."},{status:404});
 if(payment.rows[0].status==="paid") return NextResponse.json({ok:true,status:"paid"},{headers:{"Cache-Control":"no-store"}});
 try {
   const base=payments.paypalMode==="live"?"https://api-m.paypal.com":"https://api-m.sandbox.paypal.com";
   const token=await getToken(base,payments.paypalClientId,payments.paypalClientSecret);
   const capture=await fetch(base+"/v2/checkout/orders/"+encodeURIComponent(orderId)+"/capture",{method:"POST",headers:{Authorization:"Bearer "+token,"Content-Type":"application/json","PayPal-Request-Id":"capture-"+payment.rows[0].id},body:"{}",cache:"no-store"});
   const result=await capture.json() as {status?:string;message?:string;purchase_units?:{payments?:{captures?:{status?:string;id?:string}[]}}[]};
   const completed=result.status==="COMPLETED" || result.purchase_units?.some(p=>p.payments?.captures?.some(c=>c.status==="COMPLETED"));
   if(!capture.ok || !completed) return NextResponse.json({error:"PayPal has not confirmed a completed capture.",providerStatus:result.status||"unknown"},{status:409});
   const client=await db.connect();
   try {
     await client.query("BEGIN");
     await client.query(
       `INSERT INTO payment_events (provider,event_id,event_type,payload_hash)
        VALUES ('paypal',$1,'ORDER.CAPTURE.CONFIRMED',$2)
        ON CONFLICT (provider,event_id) DO NOTHING`,
       [orderId,createHash('sha256').update(orderId).digest('hex')],
     );
     const fulfilment=await fulfilPaidPayment(client,payment.rows[0].id,null);
     await client.query("COMMIT");
     return NextResponse.json({ok:true,status:"paid",license:fulfilment.license},{headers:{"Cache-Control":"no-store"}});
   } catch(error) {
     await client.query("ROLLBACK").catch(()=>undefined);
     throw error;
   } finally {client.release();}
 } catch(error) {
   console.error("ANERP PayPal capture failed:",error);
   return NextResponse.json({error:"PayPal payment capture could not be confirmed."},{status:502});
 }
}
