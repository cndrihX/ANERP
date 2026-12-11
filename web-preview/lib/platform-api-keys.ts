import { db } from "@/lib/db";
import { hashServerValue, safeHashEquals } from "@/lib/platform-crypto";

export async function authenticatePlatformApiKey(
  authorization: string | null,
  requiredScope: string,
): Promise<{ id: string; name: string; scopes: string[] } | null> {
  const match = authorization?.match(/^Bearer\s+(anerp_live_[A-Za-z0-9_-]{32,100})$/i);
  if (!match) return null;
  const supplied = match[1];
  const prefix = supplied.slice(0, 18);
  const client = await db.connect();
  try {
    await client.query("BEGIN");
    const result = await client.query<{ value: any }>(
      "SELECT value FROM platform_settings WHERE key='super_admin_api_keys' FOR UPDATE",
    );
    const rows = Array.isArray(result.rows[0]?.value) ? result.rows[0].value : [];
    const entry = rows.find((key: any) => key.prefix === prefix);
    if (!entry || entry.revokedAt || new Date(entry.expiresAt).getTime() <= Date.now()) {
      await client.query("ROLLBACK");
      return null;
    }
    const expected = hashServerValue("platform-api-key", supplied);
    if (!safeHashEquals(String(entry.hash || ""), expected) || !Array.isArray(entry.scopes) || !entry.scopes.includes(requiredScope)) {
      await client.query("ROLLBACK");
      return null;
    }
    entry.lastUsedAt = new Date().toISOString();
    await client.query(
      "UPDATE platform_settings SET value=$1::jsonb,updated_at=NOW() WHERE key='super_admin_api_keys'",
      [JSON.stringify(rows)],
    );
    await client.query("COMMIT");
    return { id: String(entry.id), name: String(entry.name), scopes: entry.scopes };
  } catch (error) {
    await client.query("ROLLBACK").catch(() => undefined);
    throw error;
  } finally {
    client.release();
  }
}
