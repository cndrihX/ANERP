import { createHash } from "node:crypto";
import { NextRequest, NextResponse } from "next/server";
import { query } from "@/lib/db";
import { hashServerValue, safeHashEquals } from "@/lib/platform-crypto";
import { signLicenseEntitlement, type LicenseRow } from "@/lib/licensing";
import { getOvaControlPolicy } from "@/lib/ova-control-policy";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

export async function POST(request: NextRequest) {
  const bodyValue = await request.json().catch(() => null);
  if (!bodyValue || typeof bodyValue !== "object") return NextResponse.json({ ok: false, error: "Invalid validation request." }, { status: 400 });
  const body = bodyValue as Record<string, unknown>;
  const licenseId = typeof body.licenseId === "string" ? body.licenseId : "";
  const installationId = typeof body.installationId === "string" ? body.installationId : "";
  const fingerprint = typeof body.fingerprint === "string" ? body.fingerprint.trim() : "";
  const activationSecret = typeof body.activationSecret === "string" ? body.activationSecret : "";
  if (!UUID.test(licenseId) || !UUID.test(installationId) || fingerprint.length < 32 || fingerprint.length > 512 || activationSecret.length < 40 || activationSecret.length > 200) {
    return NextResponse.json({ ok: false, error: "Invalid installation credentials." }, { status: 400, headers: { "Cache-Control": "no-store" } });
  }

  try {
    const result = await query<LicenseRow & { activation_id: string }>(
      `SELECT l.id::text,l.company_id::text,pc.display_name AS company_name,pc.status AS company_status,
              l.plan_code,lp.name AS plan_name,lp.duration_months,l.status,l.starts_at,l.expires_at,
              l.installation_id::text,l.fingerprint_hash,l.activation_secret_hash,l.metadata,
              la.id::text AS activation_id
         FROM licenses l
         JOIN platform_companies pc ON pc.id=l.company_id
         JOIN license_plans lp ON lp.code=l.plan_code AND lp.active=TRUE
         JOIN license_activations la ON la.license_id=l.id AND la.installation_id=$2 AND la.deactivated_at IS NULL
        WHERE l.id=$1 AND l.installation_id=$2`,
      [licenseId,installationId],
    );
    const license = result.rows[0];
    if (!license || license.company_status !== "active" || license.status !== "active") {
      return NextResponse.json({ ok: false, status: "locked", error: "This company subscription has been suspended or revoked." }, { status: 403, headers: { "Cache-Control": "no-store" } });
    }
    if (new Date(license.expires_at).getTime() <= Date.now()) {
      await query("UPDATE licenses SET status='expired',updated_at=NOW() WHERE id=$1 AND status='active'", [license.id]);
      return NextResponse.json({ ok: false, status: "expired", error: "The company subscription has expired. Renew the company licence to unlock ERP modules." }, { status: 402, headers: { "Cache-Control": "no-store" } });
    }

    const expectedSecret = hashServerValue("activation-secret", activationSecret);
    const expectedFingerprint = hashServerValue("installation-fingerprint", fingerprint);
    if (!license.activation_secret_hash || !safeHashEquals(license.activation_secret_hash, expectedSecret) ||
        !license.fingerprint_hash || !safeHashEquals(license.fingerprint_hash, expectedFingerprint)) {
      return NextResponse.json({ ok: false, status: "locked", error: "Installation credentials do not match this licence." }, { status: 403, headers: { "Cache-Control": "no-store" } });
    }

    await query(
      `UPDATE licenses SET last_validated_at=NOW(),updated_at=NOW()
        WHERE id=$1 AND installation_id=$2`,
      [license.id,installationId],
    );
    await query(
      `UPDATE license_activations SET last_seen_at=NOW()
        WHERE license_id=$1 AND installation_id=$2 AND deactivated_at IS NULL`,
      [license.id,installationId],
    );

    const entitlementToken = signLicenseEntitlement(license, installationId, createHash('sha256').update(fingerprint).digest('hex'));
    const controlPolicy = await getOvaControlPolicy();
    return NextResponse.json({
      ok: true,
      entitlementToken,
      company: { id: license.company_id, name: license.company_name },
      plan: { code: license.plan_code, name: license.plan_name, months: license.duration_months },
      expiresAt: new Date(license.expires_at).toISOString(),
      controlPolicy,
    }, { headers: { "Cache-Control": "no-store" } });
  } catch (error) {
    console.error("ANERP OVA validation failed:", error);
    return NextResponse.json({ ok: false, status: "unavailable", error: "The ANERP licensing server is temporarily unavailable." }, { status: 503, headers: { "Cache-Control": "no-store" } });
  }
}
