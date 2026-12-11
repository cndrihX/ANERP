import { NextRequest, NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";

export const dynamic = "force-dynamic";

export async function GET() {
  const user = await getPlatformUser("plans.manage");
  if (!user || user.roleCode !== "super_admin") return NextResponse.json({ error: "Forbidden" }, { status: 403 });
  const result = await query(
    `SELECT code,name,duration_months,description,price::text,currency,
            paypal_price::text,paypal_currency,active,sort_order
       FROM license_plans ORDER BY sort_order`,
  );
  return NextResponse.json({ plans: result.rows }, { headers: { "Cache-Control": "no-store" } });
}

export async function PATCH(request: NextRequest) {
  const user = await getPlatformUser("plans.manage");
  if (!user || user.roleCode !== "super_admin") return NextResponse.json({ error: "Forbidden" }, { status: 403 });
  const bodyValue = await request.json().catch(() => null);
  if (!bodyValue || typeof bodyValue !== "object") return NextResponse.json({ error: "Invalid plan update." }, { status: 400 });
  const body = bodyValue as Record<string, unknown>;
  const code = String(body.code || "");
  const price = body.price === null || body.price === "" ? null : Number(body.price);
  const currency = typeof body.currency === "string" ? body.currency.trim().toUpperCase() : "PGK";
  const paypalPrice = body.paypalPrice === null || body.paypalPrice === "" ? null : Number(body.paypalPrice);
  const paypalCurrency = typeof body.paypalCurrency === "string" ? body.paypalCurrency.trim().toUpperCase() : null;
  const active = Boolean(body.active);
  if (!["ova_quarterly","ova_half_year","ova_annual"].includes(code) ||
      (price !== null && (!Number.isFinite(price) || price < 0)) ||
      (paypalPrice !== null && (!Number.isFinite(paypalPrice) || paypalPrice < 0)) ||
      !/^[A-Z]{3}$/.test(currency) ||
      (paypalCurrency !== null && !/^[A-Z]{3}$/.test(paypalCurrency))) {
    return NextResponse.json({ error: "Set a valid plan price and ISO currency code." }, { status: 422 });
  }
  const updated = await query(
    `UPDATE license_plans SET price=$2,currency=$3,paypal_price=$4,paypal_currency=$5,
            active=$6,updated_at=NOW()
      WHERE code=$1 RETURNING code,name,duration_months,price::text,currency,paypal_price::text,paypal_currency,active`,
    [code,price,currency,paypalPrice,paypalCurrency,active],
  );
  if (!updated.rowCount) return NextResponse.json({ error: "Plan not found." }, { status: 404 });
  await query(
    `INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,resource_id,details)
     VALUES ($1,'LICENCE_PLAN_UPDATED','license_plans',$2,$3::jsonb)`,
    [user.id,code,JSON.stringify({price,currency,paypalPrice,paypalCurrency,active})],
  );
  return NextResponse.json({ ok: true, plan: updated.rows[0] }, { headers: { "Cache-Control": "no-store" } });
}
