import { createHash } from "node:crypto";
import { NextRequest, NextResponse } from "next/server";
import { db, query } from "@/lib/db";
import { hashServerValue, newActivationSecret, safeHashEquals } from "@/lib/platform-crypto";
import { signLicenseEntitlement, type LicenseRow } from "@/lib/licensing";
import { getOvaControlPolicy } from "@/lib/ova-control-policy";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

const REQUIRED_TERMS = ["ova-eula", "service-terms", "privacy-policy"];
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
const MAX_BODY_BYTES = 12_000;

function response(status: number, body: Record<string, unknown>) {
  return NextResponse.json(body, { status, headers: { "Cache-Control": "no-store" } });
}

export async function POST(request: NextRequest) {
  const length = Number(request.headers.get("content-length") || "0");
  if (length > MAX_BODY_BYTES) return response(413, { ok: false, error: "Activation request is too large." });
  const bodyValue = await request.json().catch(() => null);
  if (!bodyValue || typeof bodyValue !== "object") return response(400, { ok: false, error: "Invalid activation request." });
  const body = bodyValue as Record<string, unknown>;

  const licenseKey = typeof body.licenseKey === "string" ? body.licenseKey.trim().toUpperCase() : "";
  const installationId = typeof body.installationId === "string" ? body.installationId : "";
  const fingerprint = typeof body.fingerprint === "string" ? body.fingerprint.trim() : "";
  const acceptedBy = typeof body.acceptedBy === "string" ? body.acceptedBy.trim().slice(0, 160) : "";
  const serverVersion = typeof body.serverVersion === "string" ? body.serverVersion.trim().slice(0, 60) : null;
  const termsVersion = typeof body.termsVersion === "string" ? body.termsVersion : "";
  const acceptedDocuments = Array.isArray(body.acceptedDocuments)
    ? body.acceptedDocuments.filter((item): item is string => typeof item === "string")
    : [];

  if (!/^ANERP-OVA-(?:[A-F0-9]{6}-){7}[A-F0-9]{6}$/.test(licenseKey) ||
      !UUID.test(installationId) || fingerprint.length < 32 || fingerprint.length > 512 ||
      !acceptedBy || acceptedDocuments.length > 10) {
    return response(400, { ok: false, error: "Provide a valid licence key, installation identifier, hardware fingerprint and installer contact." });
  }

  const hashSecret = process.env.ANERP_LICENSE_HASH_SECRET;
  if (!hashSecret) return response(503, { ok: false, error: "The licensing service is not configured." });

  const forwarded = request.headers.get("x-forwarded-for")?.split(",")[0]?.trim() || "unknown";
  const ipHash = hashServerValue("activation-ip", forwarded);
  try {
    const attempts = await query<{ total: number }>(
      `SELECT COUNT(*)::int AS total FROM license_activation_attempts
        WHERE ip_hash=$1 AND created_at > NOW() - INTERVAL '10 minutes'`,
      [ipHash],
    );
    if ((attempts.rows[0]?.total || 0) >= 15) {
      return response(429, { ok: false, error: "Too many activation attempts. Please wait before retrying." });
    }
    await query("INSERT INTO license_activation_attempts (ip_hash,succeeded) VALUES ($1,FALSE)", [ipHash]);

    const keyHash = hashServerValue("license-key", licenseKey);
    const fingerprintHash = hashServerValue("installation-fingerprint", fingerprint);
    const client = await db.connect();
    let license: LicenseRow;
    let activationSecret = "";
    let entitlementToken = "";
    try {
      await client.query("BEGIN");
      const found = await client.query<LicenseRow>(
        `SELECT l.id::text,l.company_id::text,pc.display_name AS company_name,pc.status AS company_status,
                l.plan_code,lp.name AS plan_name,lp.duration_months,l.status,l.starts_at,l.expires_at,
                l.installation_id::text,l.fingerprint_hash,l.activation_secret_hash,l.metadata
           FROM licenses l
           JOIN platform_companies pc ON pc.id=l.company_id
           JOIN license_plans lp ON lp.code=l.plan_code AND lp.active=TRUE
          WHERE l.key_hash=$1
          FOR UPDATE OF l`,
        [keyHash],
      );
      const row = found.rows[0];
      if (!row) {
        await client.query("COMMIT");
        await query("UPDATE license_activation_attempts SET succeeded=FALSE WHERE ip_hash=$1 AND id=(SELECT MAX(id) FROM license_activation_attempts WHERE ip_hash=$1)", [ipHash]);
        return response(404, { ok: false, error: "Licence key not recognised." });
      }
      if (row.company_status !== "active" || row.status !== "active") {
        await client.query("COMMIT");
        return response(403, { ok: false, error: "This company subscription is not active. Contact ANERP support." });
      }
      if (new Date(row.starts_at).getTime() > Date.now()) {
        await client.query("COMMIT");
        return response(403, { ok: false, error: "This licence has not reached its start date." });
      }
      if (new Date(row.expires_at).getTime() <= Date.now()) {
        await client.query("UPDATE licenses SET status='expired',updated_at=NOW() WHERE id=$1", [row.id]);
        await client.query("COMMIT");
        return response(402, { ok: false, error: "This licence has expired. Renew the subscription before installing ANERP." });
      }
      if (row.installation_id || row.activation_secret_hash) {
        await client.query("COMMIT");
        return response(409, { ok: false, error: "This licence is already activated. Use the existing installation's validation command, or request an activation reset from ANERP support." });
      }

      const docsResult = await client.query<{ code: string; version: string }>(
        `SELECT DISTINCT ON (code) code,version
           FROM terms_documents WHERE published=TRUE
          ORDER BY code,published_at DESC`,
      );
      const currentTerms = new Map(docsResult.rows.map((document) => [document.code, document.version]));
      const acceptedMap = new Map(acceptedDocuments.map((item) => {
        const [code, version] = item.split(":");
        return [code, version];
      }));
      const missing = REQUIRED_TERMS.filter((code) => !currentTerms.has(code) || acceptedMap.get(code) !== currentTerms.get(code));
      if (termsVersion !== "2026-12-09" || missing.length) {
        await client.query("COMMIT");
        return response(422, { ok: false, error: "You must accept the current End User Licence, Service Terms and Privacy Policy before activation.", missing });
      }

      activationSecret = newActivationSecret();
      const activationSecretHash = hashServerValue("activation-secret", activationSecret);
      await client.query(
        `UPDATE licenses SET installation_id=$2,fingerprint_hash=$3,activation_secret_hash=$4,
                activated_at=NOW(),last_validated_at=NOW(),updated_at=NOW()
          WHERE id=$1 AND installation_id IS NULL AND activation_secret_hash IS NULL`,
        [row.id, installationId, fingerprintHash, activationSecretHash],
      );
      await client.query(
        `INSERT INTO license_activations
          (license_id,installation_id,fingerprint_hash,server_version,accepted_terms_version,accepted_documents,accepted_at,accepted_ip_hash)
         VALUES ($1,$2,$3,$4,$5,$6::jsonb,NOW(),$7)`,
        [row.id, installationId, fingerprintHash, serverVersion, termsVersion,
          JSON.stringify(REQUIRED_TERMS.map((code) => ({ code, version: currentTerms.get(code) }))), ipHash],
      );
      await client.query(
        `INSERT INTO terms_acceptances
          (license_id,company_id,installation_id,accepted_by,accepted_documents,accepted_ip_hash)
         VALUES ($1,$2,$3,$4,$5::jsonb,$6)`,
        [row.id,row.company_id,installationId,acceptedBy,
          JSON.stringify(REQUIRED_TERMS.map((code) => ({ code, version: currentTerms.get(code) }))),ipHash],
      );
      license = { ...row, installation_id: installationId, fingerprint_hash: fingerprintHash };
      // Sign before commit: a missing/invalid signing key must never leave a bound licence
      // whose installer did not receive the signed entitlement and activation secret.
      entitlementToken = signLicenseEntitlement(license, installationId, createHash('sha256').update(fingerprint).digest('hex'));
      await client.query("UPDATE license_activation_attempts SET succeeded=TRUE WHERE ip_hash=$1 AND id=(SELECT MAX(id) FROM license_activation_attempts WHERE ip_hash=$1)",[ipHash]);
      await client.query("COMMIT");
    } catch (error) {
      await client.query("ROLLBACK").catch(() => undefined);
      throw error;
    } finally {
      client.release();
    }

    const controlPolicy = await getOvaControlPolicy();
    return response(200, {
      ok: true,
      entitlementToken,
      activationSecret,
      company: { id: license.company_id, name: license.company_name },
      plan: { code: license.plan_code, name: license.plan_name, months: license.duration_months },
      expiresAt: new Date(license.expires_at).toISOString(),
      controlPolicy,
    });
  } catch (error) {
    console.error("ANERP OVA activation failed:", error);
    return response(503, { ok: false, error: "The licensing service could not complete activation. No ERP data was changed." });
  }
}
