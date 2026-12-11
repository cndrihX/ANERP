import { NextRequest, NextResponse } from "next/server";
import { query } from "@/lib/db";
import { authenticatePlatformApiKey } from "@/lib/platform-api-keys";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

export async function GET(request: NextRequest) {
  try {
    const credential = await authenticatePlatformApiKey(request.headers.get("authorization"), "installations:read");
    if (!credential) return NextResponse.json({ error: "A valid, active API key with installations:read scope is required." }, { status: 401, headers: { "Cache-Control": "no-store" } });
    const result = await query(
      `SELECT la.installation_id::text AS installation_id, la.server_version,
              la.last_seen_at, la.deactivated_at, l.status AS license_status,
              c.display_name AS company_name, p.name AS plan_name
         FROM license_activations la
         JOIN licenses l ON l.id=la.license_id
         JOIN platform_companies c ON c.id=l.company_id
         JOIN license_plans p ON p.code=l.plan_code
        WHERE la.deactivated_at IS NULL
        ORDER BY la.last_seen_at DESC NULLS LAST LIMIT 500`,
    );
    return NextResponse.json({ ok: true, requestedBy: credential.name, installations: result.rows }, { headers: { "Cache-Control": "no-store" } });
  } catch (error) {
    console.error("ANERP integrations installation query failed:", error);
    return NextResponse.json({ error: "Installation status is temporarily unavailable." }, { status: 503, headers: { "Cache-Control": "no-store" } });
  }
}
