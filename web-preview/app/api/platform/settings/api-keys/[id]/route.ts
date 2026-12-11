import { NextRequest, NextResponse } from "next/server";
import { db, query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

export async function PATCH(request: NextRequest, context: { params: Promise<{ id: string }> }) {
  const user = await getPlatformUser();
  if (!user || user.roleCode !== "super_admin") return NextResponse.json({ error: "Forbidden." }, { status: 403 });
  const { id } = await context.params;
  const body = await request.json().catch(() => null);
  const action = body?.action === "revoke" ? "revoke" : "";
  if (!/^[0-9a-f-]{36}$/i.test(id) || !action) return NextResponse.json({ error: "Invalid API key action." }, { status: 400 });

  const client = await db.connect();
  try {
    await client.query("BEGIN");
    const found = await client.query<{ value: any }>("SELECT value FROM platform_settings WHERE key='super_admin_api_keys' FOR UPDATE");
    const rows = Array.isArray(found.rows[0]?.value) ? found.rows[0].value : [];
    const key = rows.find((entry: any) => entry.id === id);
    if (!key) {
      await client.query("ROLLBACK");
      return NextResponse.json({ error: "API key not found." }, { status: 404 });
    }
    if (!key.revokedAt) key.revokedAt = new Date().toISOString();
    await client.query(
      `UPDATE platform_settings SET value=$1::jsonb,updated_by=$2,updated_at=NOW()
        WHERE key='super_admin_api_keys'`,
      [JSON.stringify(rows), user.id],
    );
    await client.query(
      `INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,resource_id,details)
       VALUES ($1,'PLATFORM_API_KEY_REVOKED','platform_api_keys',$2,$3::jsonb)`,
      [user.id, id, JSON.stringify({ name: key.name })],
    );
    await client.query("COMMIT");
    return NextResponse.json({ ok: true }, { headers: { "Cache-Control": "no-store" } });
  } catch (error) {
    await client.query("ROLLBACK").catch(() => undefined);
    console.error("ANERP platform API key revocation failed:", error);
    return NextResponse.json({ error: "The API key could not be revoked." }, { status: 500 });
  } finally {
    client.release();
  }
}
