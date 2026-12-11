import { NextRequest, NextResponse } from "next/server";
import { randomUUID } from "node:crypto";
import { query } from "@/lib/db";
import { getPortalUser } from "@/lib/platform-auth";
import { paymentAmountToMinor } from "@/lib/platform-crypto";
import { getPlatformRuntimeSettings } from "@/lib/platform-settings";

export const runtime="nodejs";
export const dynamic="force-dynamic";

async function paypalAccessToken(base:string, clientId:string, secret:string) {
  const auth=Buffer.from(clientId+":"+secret).toString("base64");
  const r=await fetch(base+"/v1/oauth2/token",{method:"POST",headers:{Authorization:"Basic "+auth,"Content-Type":"application/x-www-form-urlencoded"},body:"grant_type=client_credentials",cache:"no-store"});
  if(!r.ok) throw new Error("PayPal authentication failed");
  const json=await r.json() as {access_token:string};
  return json.access_token;
}

export async function POST(request:NextRequest) {
  const user=await getPortalUser();
  if(!user || !["company_admin","billing"].includes(user.roleCode)) return NextResponse.json({error:"Company billing administrator access is required."},{status:403});
  const platformSettings=await getPlatformRuntimeSettings();
  const payments=platformSettings.payments;
  const bodyValue=await request.json().catch(()=>null);
  if(!bodyValue || typeof bodyValue!=="object") return NextResponse.json({error:"Invalid checkout request."},{status:400});
  const body=bodyValue as Record<string,unknown>;
  const planCode=String(body.planCode||"");
  const provider=String(body.provider||"");
  if(!["stripe","paypal"].includes(provider) || !["ova_quarterly","ova_half_year","ova_annual"].includes(planCode)) {
    return NextResponse.json({error:"Choose a valid company subscription plan and payment provider."},{status:422});
  }
  const plan=await query<{name:string;duration_months:number;price:string|null;currency:string;paypal_price:string|null;paypal_currency:string|null;active:boolean}>(
    "SELECT name,duration_months,price::text,currency,paypal_price::text,paypal_currency,active FROM license_plans WHERE code=$1",[planCode]);
  const selected=plan.rows[0];
  if(!selected?.active) return NextResponse.json({error:"This subscription plan is not available."},{status:422});
  const amount=provider==="stripe" ? (selected.price===null?null:Number(selected.price)) : (selected.paypal_price===null?null:Number(selected.paypal_price));
  const currency=(provider==="stripe"?selected.currency:selected.paypal_currency||"").toLowerCase();
  if(amount===null || amount<=0 || !/^[a-z]{3}$/.test(currency)) return NextResponse.json({error:"The selected payment currency and plan price have not been configured yet."},{status:409});
  if(provider==="stripe" && (!payments.stripeEnabled || !payments.stripeSecretKey)) return NextResponse.json({error:"Stripe has not been connected by ANERP yet."},{status:503});
  if(provider==="paypal" && (!payments.paypalEnabled || !(payments.paypalClientId && payments.paypalClientSecret && payments.paypalWebhookId))) return NextResponse.json({error:"PayPal has not been connected by ANERP yet."},{status:503});

  const pending=await query<{id:string}>(
    "SELECT id::text FROM payment_records WHERE company_id=$1 AND status IN ('pending','pending_review') ORDER BY created_at DESC LIMIT 1",
    [user.companyId],
  );
  if(pending.rows[0]) return NextResponse.json({error:"Your company already has a pending subscription payment. Wait for it to be reviewed before submitting another."},{status:409});

  const paymentId=randomUUID();
  const total=Number(amount.toFixed(2));
  await query(
    `INSERT INTO payment_records (id,company_id,plan_code,provider,status,amount,currency,created_by_portal_user)
     VALUES ($1,$2,$3,$4,'pending',$5,$6,$7)`,
    [paymentId,user.companyId,planCode,provider,total,currency.toUpperCase(),user.id],
  );
  const origin=(process.env.NEXT_PUBLIC_SITE_URL||request.nextUrl.origin).replace(/\/+$/,"");
  try {
    if(provider==="stripe") {
      const params=new URLSearchParams();
      params.set("mode","payment");
      params.set("success_url",origin+"/portal?checkout=stripe-success&payment_id="+paymentId);
      params.set("cancel_url",origin+"/portal?checkout=cancelled");
      params.set("client_reference_id",paymentId);
      params.set("customer_email",user.email||"");
      params.set("line_items[0][quantity]","1");
      params.set("line_items[0][price_data][currency]",currency);
      params.set("line_items[0][price_data][unit_amount]",String(paymentAmountToMinor(total)));
      params.set("line_items[0][price_data][product_data][name]",selected.name+" — company-wide subscription");
      params.set("line_items[0][price_data][product_data][description]",selected.duration_months+" months of ANERP OVA coverage for the whole company");
      params.set("metadata[payment_id]",paymentId);
      params.set("payment_intent_data[metadata][payment_id]",paymentId);
      const created=await fetch("https://api.stripe.com/v1/checkout/sessions",{method:"POST",headers:{Authorization:"Bearer "+payments.stripeSecretKey,"Content-Type":"application/x-www-form-urlencoded"},body:params.toString(),cache:"no-store"});
      const session=await created.json() as {id?:string;url?:string;error?:{message?:string}};
      if(!created.ok || !session.id || !session.url) throw new Error(session.error?.message||"Stripe checkout could not be created.");
      await query("UPDATE payment_records SET external_reference=$2,checkout_url=$3,updated_at=NOW() WHERE id=$1",[paymentId,session.id,session.url]);
      return NextResponse.json({ok:true,paymentId,provider,checkoutUrl:session.url},{headers:{"Cache-Control":"no-store"}});
    }
    const mode=payments.paypalMode;
    const base=mode==="live"?"https://api-m.paypal.com":"https://api-m.sandbox.paypal.com";
    const token=await paypalAccessToken(base,payments.paypalClientId,payments.paypalClientSecret);
    const orderResponse=await fetch(base+"/v2/checkout/orders",{
      method:"POST",
      headers:{Authorization:"Bearer "+token,"Content-Type":"application/json","PayPal-Request-Id":paymentId},
      body:JSON.stringify({
        intent:"CAPTURE",
        purchase_units:[{reference_id:paymentId,custom_id:paymentId,description:selected.name+" — company-wide subscription",amount:{currency_code:currency.toUpperCase(),value:total.toFixed(2)}}],
        application_context:{brand_name:"ANERP",user_action:"PAY_NOW",return_url:origin+"/portal/paypal-return?payment_id="+paymentId,cancel_url:origin+"/portal?checkout=cancelled"}
      }),
      cache:"no-store"
    });
    const order=await orderResponse.json() as {id?:string;links?:{rel:string;href:string}[];message?:string};
    const approval=order.links?.find(link=>link.rel==="approve")?.href;
    if(!orderResponse.ok || !order.id || !approval) throw new Error(order.message||"PayPal order could not be created.");
    await query("UPDATE payment_records SET external_reference=$2,checkout_url=$3,updated_at=NOW() WHERE id=$1",[paymentId,order.id,approval]);
    return NextResponse.json({ok:true,paymentId,provider,checkoutUrl:approval},{headers:{"Cache-Control":"no-store"}});
  } catch(error) {
    await query("UPDATE payment_records SET status='failed',notes=$2,updated_at=NOW() WHERE id=$1",[paymentId,String(error).slice(0,900)]).catch(()=>undefined);
    console.error("ANERP checkout creation failed:",error);
    return NextResponse.json({error:"The payment provider could not create a checkout session."},{status:502});
  }
}
