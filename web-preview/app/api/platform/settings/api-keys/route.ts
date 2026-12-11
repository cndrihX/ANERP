import { randomBytes, randomUUID } from "node:crypto";
import { NextRequest, NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";
import { hashServerValue } from "@/lib/platform-crypto";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";
const allowedScopes = new Set(["installations:read"]);

function json(status: number, body: unknown) {
  return NextResponse.json(body, { status, headers: { "Cache-Control": "no-store" } });
}

export async function GET() {
  const user = await getPlatformUser();
  if (!user || user.roleCode !== "super_admin") return json(403, { error: "Forbidden." });
  const result = await query<{ value: any }>("SELECT value FROM platform_settings WHERE key='super_admin_api_keys' LIMIT 1");
  const rows = Array.isArray(result.rows[0]?.value) ? result.rows[0].value : [];
  return json(200, { keys: rows.map((key: any) => ({
    id: key.id, name: key.name, prefix: key.prefix, scopes: key.scopes,
    createdAt: key.createdAt, expiresAt: key.expiresAt, lastUsedAt: key.lastUsedAt, revokedAt: key.revokedAt,
  })) });
}

export async function POST(request: NextRequest) {
  const user = await getPlatformUser();
  if (!user || user.roleCode !== "super_admin") return json(403, { error: "Only the super-admin can generate API keys." });
  const body = await request.json().catch(() => null);
  const name = typeof body?.name === "string" ? body.name.trim().slice(0, 100) : "";
  const scopes = Array.isArray(body?.scopes) ? body.scopes.filter((v: unknown): v is string => typeof v === "string" && allowedScopes.has(v)) : [];
  const expiryDays = Number(body?.expiryDays);
  if (!name || !scopes.length || ![30, 90, 365].includes(expiryDays)) {
    return json(422, { error: "Provide a key name, read-only installation scope and a 30, 90 or 365 day expiry." });
  }

  if (!process.env.ANERP_LICENSE_HASH_SECRET) return json(503, { error: "API key generation is unavailable because the platform hashing secret is not configured." });

  const raw = "anerp_live_" + randomBytes(32).toString("base64url");
  const entry = {
    id: randomUUID(),
    name,
    prefix: raw.slice(0, 18),
    hash: hashServerValue("platform-api-key", raw),
    scopes,
    createdAt: new Date().toISOString(),
    expiresAt: new Date(Date.now() + expiryDays * 86400000).toISOString(),
    lastUsedAt: null,
    revokedAt: null,
    createdBy: user.id,
  };

  const client = await (await import("@/lib/db")).db.connect();
  try {
    await client.query("BEGIN");
    const found = await client.query<{ value: any }>("SELECT value FROM platform_settings WHERE key='super_admin_api_keys' FOR UPDATE");
    const rows = Array.isArray(found.rows[0]?.value) ? found.rows[0].value : [];
    if (rows.length >= 100) {
      await client.query("ROLLBACK");
      return json(409, { error: "The API key registry is full. Revoke unused keys before generating another." });
    }
    rows.push(entry);
    await client.query(
      `INSERT INTO platform_settings (key,value,updated_by,updated_at)
       VALUES ('super_admin_api_keys',$1::jsonb,$2,NOW())
       ON CONFLICT (key) DO UPDATE SET value=EXCLUDED.value,updated_by=EXCLUDED.updated_by,updated_at=NOW()`,
      [JSON.stringify(rows), user.id],
    );
    await client.query(
      `INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,resource_id,details)
       VALUES ($1,'PLATFORM_API_KEY_CREATED','platform_api_keys',$2,$3::jsonb)`,
      [user.id, entry.id, JSON.stringify({ name, scopes, expiryDays })],
    );
    await client.query("COMMIT");
    return json(201, { ok: true, key: { id: entry.id, name, prefix: entry.prefix, scopes, expiresAt: entry.expiresAt }, secret: raw, warning: "Copy this secret now. It is shown only once." });
  } catch (error) {
    await client.query("ROLLBACK").catch(() => undefined);
    console.error("ANERP platform API key creation failed:", error);
    return json(500, { error: "The API key could not be generated." });
  } finally {
    client.release();
  }
}
