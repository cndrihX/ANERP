import { NextResponse } from "next/server";
import { query } from "@/lib/db";

export const dynamic = "force-dynamic";

export async function GET() {
  try {
    const result = await query<{ code: string; version: string; title: string; body: string; published_at: Date }>(
      `SELECT DISTINCT ON (code) code,version,title,body,published_at
         FROM terms_documents WHERE published=TRUE ORDER BY code,published_at DESC`,
    );
    return NextResponse.json({
      termsVersion: "2026-12-09",
      documents: result.rows,
      required: ["ova-eula","service-terms","privacy-policy"],
    }, { headers: { "Cache-Control": "public, max-age=300" } });
  } catch (error) {
    console.error("ANERP legal documents unavailable:", error);
    return NextResponse.json({ error: "Licence terms are temporarily unavailable." }, { status: 503 });
  }
}
