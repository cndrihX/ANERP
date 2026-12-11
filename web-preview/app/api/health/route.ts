import { NextResponse } from "next/server";
import { query } from "@/lib/db";

export const dynamic = "force-dynamic";
export const preferredRegion = "syd1";
export const runtime = "nodejs";

export async function GET() {
  try {
    const result = await query<{ database_time: Date; demo_company: string }>(
      "SELECT NOW() AS database_time, name AS demo_company FROM companies WHERE slug=$1 AND is_demo=TRUE AND is_active=TRUE",
      [process.env.DEMO_COMPANY_SLUG || "kumul-trade-demo"],
    );
    if (!result.rows[0]) throw new Error("Demo company missing.");
    return NextResponse.json({
      ok: true,
      database: "connected",
      company: result.rows[0].demo_company,
      checkedAt: result.rows[0].database_time.toISOString(),
    }, { headers: { "Cache-Control": "no-store" } });
  } catch {
    return NextResponse.json({ ok: false, database: "unavailable" }, { status: 503 });
  }
}