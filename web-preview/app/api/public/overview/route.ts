import { NextResponse } from "next/server";
import { getPublicOverview } from "@/lib/dashboard-data";

export const dynamic = "force-dynamic";
export const revalidate = 0;
export const preferredRegion = "syd1";
export const runtime = "nodejs";

export async function GET() {
  try {
    const overview = await getPublicOverview();
    return NextResponse.json({ ok: true, data: overview }, {
      headers: { "Cache-Control": "no-store, max-age=0" },
    });
  } catch (error) {
    console.error("ANERP live overview unavailable:", error);
    return NextResponse.json(
      { ok: false, error: "Live company metrics are temporarily unavailable." },
      { status: 503, headers: { "Cache-Control": "no-store" } },
    );
  }
}