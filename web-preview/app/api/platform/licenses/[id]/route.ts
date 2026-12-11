import { NextRequest, NextResponse } from "next/server";
import { db, query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";

export const dynamic = "force-dynamic";

export async function PATCH(request: NextRequest, context: { params: Promise<{ id: string }> }) {
  const user = await getPlatformUser("licenses.manage");
  if (!user || user.roleCode !== "super_admin") return NextResponse.json({ error: "Only the platform super-admin may change licences." }, { status: 403 });
  const { id } = await context.params;
  if (!/^[0-9a-f-]{36}$/i.test(id)) return NextResponse.json({ error: "Invalid licence identifier." }, { status: 400 });
  const bodyValue = await request.json().catch(()=>null);
  if (!bodyValue || typeof bodyValue !== "object") return NextResponse.json({ error: "Invalid licence action." }, { status: 400 });
  const body = bodyValue as Record<string,unknown>;
  const action = String(body.action || "");
  const client = await db.connect();
  try {
    await client.query("BEGIN");
    const found = await client.query(
      "SELECT id::text,status,expires_at FROM licenses WHERE id=$1 FOR UPDATE",
      [id],
    );
    if (!found.rows[0]) {
      await client.query("ROLLBACK");
      return NextResponse.json({ error: "Licence not found." }, { status: 404 });
    }
    if (action === "suspend" || action === "revoke" || action === "activate") {
      const status = action === "suspend" ? "suspended" : action === "revoke" ? "revoked" : "active";
      const result = await client.query(
        "UPDATE licenses SET status=$2,updated_by=$3,updated_at=NOW() WHERE id=$1 RETURNING status",
        [id,status,user.id],
      );
      if (action === "activate" && new Date(found.rows[0].expires_at).getTime() <= Date.now()) {
        await client.query("ROLLBACK");
        return NextResponse.json({ error: "Expired licences must be renewed, not simply reactivated." }, { status: 409 });
      }
      await client.query(
        `INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,resource_id,details)
         VALUES ($1,$2,'licenses',$3,'{}'::jsonb)`,
        [user.id,"LICENSE_"+action.toUpperCase(),id],
      );
      await client.query("COMMIT");
      return NextResponse.json({ ok: true, status: result.rows[0].status }, { headers: { "Cache-Control": "no-store" } });
    }
    if (action === "extend") {
      const months = Number(body.months);
      if (!Number.isInteger(months) || months < 1 || months > 24) {
        await client.query("ROLLBACK");
        return NextResponse.json({ error: "Renewal must be between 1 and 24 months." }, { status: 422 });
      }
      const result = await client.query(
        `UPDATE licenses
            SET expires_at=GREATEST(expires_at,NOW())+make_interval(months=>$2),
                status='active',updated_by=$3,updated_at=NOW()
          WHERE id=$1 RETURNING expires_at,status`,
        [id,months,user.id],
      );
      await client.query(
        `INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,resource_id,details)
         VALUES ($1,'LICENSE_RENEWED','licenses',$2,$3::jsonb)`,
        [user.id,id,JSON.stringify({months})],
      );
      await client.query("COMMIT");
      return NextResponse.json({ ok: true, license: result.rows[0] }, { headers: { "Cache-Control": "no-store" } });
    }
    if (action === "reset_activation") {
      await client.query(
        `UPDATE license_activations SET deactivated_at=NOW()
          WHERE license_id=$1 AND deactivated_at IS NULL`,
        [id],
      );
      await client.query(
        `UPDATE licenses SET installation_id=NULL,fingerprint_hash=NULL,activation_secret_hash=NULL,
                activated_at=NULL,last_validated_at=NULL,updated_by=$2,updated_at=NOW()
          WHERE id=$1`,
        [id,user.id],
      );
      await client.query(
        `INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,resource_id,details)
         VALUES ($1,'LICENSE_ACTIVATION_RESET','licenses',$2,'{}'::jsonb)`,
        [user.id,id],
      );
      await client.query("COMMIT");
      return NextResponse.json({ ok: true, message: "Installation binding has been reset. The customer must activate again and accept the current terms." }, { headers: { "Cache-Control": "no-store" } });
    }
    await client.query("ROLLBACK");
    return NextResponse.json({ error: "Unsupported licence action." }, { status: 422 });
  } catch (error) {
    await client.query("ROLLBACK").catch(()=>undefined);
    console.error("ANERP licence management failed:",error);
    return NextResponse.json({ error: "The licence could not be updated." }, { status: 500 });
  } finally {
    client.release();
  }
}
