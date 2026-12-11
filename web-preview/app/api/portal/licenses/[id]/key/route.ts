import { NextResponse } from "next/server";
import { db } from "@/lib/db";
import { getPortalUser } from "@/lib/platform-auth";
import { decryptPlatformSecret } from "@/lib/platform-crypto";

export const dynamic = "force-dynamic";

export async function POST(_request: Request, context: { params: Promise<{ id: string }> }) {
  const user = await getPortalUser();
  if (!user || !["company_admin","billing"].includes(user.roleCode)) return NextResponse.json({ error: "Company billing administrator access is required." }, { status: 403 });
  const { id } = await context.params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) return NextResponse.json({ error: "Invalid licence identifier." }, { status: 400 });
  const client = await db.connect();
  try {
    await client.query("BEGIN");
    const result = await client.query(
      `SELECT id::text,key_ciphertext,key_revealed_at,status
         FROM licenses WHERE id=$1 AND company_id=$2 FOR UPDATE`,
      [id,user.companyId],
    );
    const license = result.rows[0];
    if (!license || !license.key_ciphertext) {
      await client.query("ROLLBACK");
      return NextResponse.json({ error: "Activation key is unavailable. Contact ANERP support." }, { status: 404 });
    }
    if (license.key_revealed_at) {
      await client.query("ROLLBACK");
      return NextResponse.json({ error: "This key has already been retrieved. Contact ANERP support for a secure re-issue if it was lost." }, { status: 409 });
    }
    const key = decryptPlatformSecret(license.key_ciphertext);
    await client.query("UPDATE licenses SET key_revealed_at=NOW(),updated_at=NOW() WHERE id=$1",[id]);
    await client.query("COMMIT");
    return NextResponse.json({ ok: true, licenseKey: key, warning: "This key is shown once. Store it in your company password vault." }, { headers: { "Cache-Control": "no-store" } });
  } catch (error) {
    await client.query("ROLLBACK").catch(()=>undefined);
    console.error("ANERP customer key retrieval failed:",error);
    return NextResponse.json({ error: "The key could not be retrieved." }, { status: 500 });
  } finally {
    client.release();
  }
}
