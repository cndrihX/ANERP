import { NextResponse } from "next/server";
import { query } from "@/lib/db";

export const dynamic = "force-dynamic";

export async function GET() {
  try {
    const result = await query<{
      code: string; name: string; duration_months: number; description: string;
      price: string | null; currency: string; paypal_price: string | null; paypal_currency: string | null;
    }>(
      `SELECT code,name,duration_months,description,price::text,currency,
              paypal_price::text,paypal_currency
         FROM license_plans WHERE active=TRUE ORDER BY sort_order`,
    );
    return NextResponse.json({
      plans: result.rows.map((item) => ({
        code: item.code, name: item.name, durationMonths: item.duration_months,
        description: item.description, price: item.price === null ? null : Number(item.price),
        currency: item.currency, paypalPrice: item.paypal_price === null ? null : Number(item.paypal_price),
        paypalCurrency: item.paypal_currency,
      })),
      payments: {
        bankDeposit: true,
        stripe: Boolean(process.env.STRIPE_SECRET_KEY),
        paypal: Boolean(process.env.PAYPAL_CLIENT_ID && process.env.PAYPAL_CLIENT_SECRET && process.env.PAYPAL_WEBHOOK_ID),
      },
    }, { headers: { "Cache-Control": "public, max-age=60, stale-while-revalidate=300" } });
  } catch (error) {
    console.error("ANERP licence plans unavailable:", error);
    return NextResponse.json({ error: "Subscription plans are temporarily unavailable." }, { status: 503 });
  }
}
