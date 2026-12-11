import { NextRequest, NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPlatformUser } from "@/lib/platform-auth";
import { encryptPlatformSecret } from "@/lib/platform-crypto";
import { getAdminSafePlatformSettings, getPlatformRuntimeSettings, readStoredPlatformSettings } from "@/lib/platform-settings";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

function json(status: number, body: unknown) {
  return NextResponse.json(body, { status, headers: { "Cache-Control": "no-store, max-age=0" } });
}

function text(value: unknown, max: number, fallback = "") {
  return typeof value === "string" ? value.trim().slice(0, max) : fallback;
}

function bool(value: unknown, fallback = false) {
  return typeof value === "boolean" ? value : fallback;
}

function encrypt(value: unknown, current?: string) {
  if (typeof value !== "string" || !value.trim()) return current || "";
  return encryptPlatformSecret(value.trim()).toString("base64");
}

export async function GET() {
  const user = await getPlatformUser();
  if (!user || user.roleCode !== "super_admin") return json(403, { error: "Only the super-admin can manage system settings." });
  try {
    const [settings, keys, installations] = await Promise.all([
      getAdminSafePlatformSettings(),
      query<{ value: any }>("SELECT value FROM platform_settings WHERE key='super_admin_api_keys' LIMIT 1"),
      query(
        `SELECT la.installation_id::text, la.server_version, la.last_seen_at, la.deactivated_at,
                l.status AS license_status, c.display_name AS company_name
           FROM license_activations la
           JOIN licenses l ON l.id=la.license_id
           JOIN platform_companies c ON c.id=l.company_id
          ORDER BY la.last_seen_at DESC NULLS LAST LIMIT 100`,
      ),
    ]);
    const keyRows = Array.isArray(keys.rows[0]?.value) ? keys.rows[0].value : [];
    return json(200, { settings, apiKeys: keyRows.map((key: any) => ({ id: key.id, name: key.name, prefix: key.prefix, scopes: key.scopes, createdAt: key.createdAt, expiresAt: key.expiresAt, lastUsedAt: key.lastUsedAt, revokedAt: key.revokedAt })), installations: installations.rows });
  } catch (error) {
    console.error("ANERP super-admin settings read failed:", error);
    return json(503, { error: "System settings or installation records are unavailable. Confirm that the platform database migrations are current." });
  }
}

export async function PUT(request: NextRequest) {
  const user = await getPlatformUser();
  if (!user || user.roleCode !== "super_admin") return json(403, { error: "Only the super-admin can change system settings." });

  const body = await request.json().catch(() => null);
  const section = typeof body?.section === "string" ? body.section : "";
  const input = body?.settings && typeof body.settings === "object" && !Array.isArray(body.settings) ? body.settings : null;
  if (!input || !["website", "smtp", "auth", "verification", "payments", "ova"].includes(section)) {
    return json(400, { error: "Choose a supported settings section and provide its settings." });
  }

  try {
    const current = await readStoredPlatformSettings();
    const next: Record<string, any> = { ...current };
    const old = current[section] && typeof current[section] === "object" ? current[section] : {};
    const fields: string[] = [];

    if (section === "website") {
      const siteName = text(input.siteName, 100, "ANERP");
      const announcementMessage = text(input.announcementMessage, 600);
      if (!siteName) return json(422, { error: "Site name is required." });
      if (bool(input.announcementEnabled) && !announcementMessage) return json(422, { error: "Enter an announcement before enabling the site banner." });
      next.website = {
        siteName,
        announcementEnabled: bool(input.announcementEnabled),
        announcementMessage,
        analyticsEnabled: bool(input.analyticsEnabled, true),
        trafficRetentionDays: [30, 90, 180, 365].includes(Number(input.trafficRetentionDays)) ? Number(input.trafficRetentionDays) : 180,
      };
      fields.push("siteName", "announcementEnabled", "announcementMessage", "analyticsEnabled", "trafficRetentionDays");
    }

    if (section === "smtp") {
      const host = text(input.host, 255);
      const fromEmail = text(input.fromEmail, 255).toLowerCase();
      const port = Number(input.port);
      const username = text(input.username, 255);
      if (input.password && !process.env.ANERP_LICENSE_ENCRYPTION_KEY) return json(503, { error: "Configure the platform encryption key before storing an SMTP password." });
      const passwordEncrypted = encrypt(input.password, old.passwordEncrypted);
      const enabled = bool(input.enabled);
      if (!Number.isInteger(port) || port < 1 || port > 65535) return json(422, { error: "SMTP port must be between 1 and 65535." });
      if (fromEmail && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(fromEmail)) return json(422, { error: "Enter a valid sender email address." });
      if (enabled && (!host || !fromEmail || !(passwordEncrypted || process.env.SMTP_PASSWORD))) return json(422, { error: "SMTP requires a host, sender address and password before it can be enabled." });
      next.smtp = {
        enabled, host, port, secure: bool(input.secure), username, passwordEncrypted,
        fromName: text(input.fromName, 160, "ANERP") || "ANERP", fromEmail,
      };
      fields.push("enabled", "host", "port", "secure", "username", "passwordEncrypted", "fromName", "fromEmail");
    }

    if (section === "auth") {
      const sessionMaxAgeHours = Number(input.sessionMaxAgeHours);
      if (!Number.isFinite(sessionMaxAgeHours) || sessionMaxAgeHours < 1 || sessionMaxAgeHours > 24) return json(422, { error: "Session duration must be from 1 to 24 hours." });
      next.auth = {
        credentialsEnabled: bool(input.credentialsEnabled, true),
        googleEnabled: bool(input.googleEnabled, true),
        linkedinEnabled: bool(input.linkedinEnabled, true),
        sessionMaxAgeHours,
      };
      fields.push("credentialsEnabled", "googleEnabled", "linkedinEnabled", "sessionMaxAgeHours");
    }

    if (section === "verification") {
      const siteKey = text(input.siteKey, 255);
      if (input.secret && !process.env.ANERP_LICENSE_ENCRYPTION_KEY) return json(503, { error: "Configure the platform encryption key before storing a CAPTCHA secret." });
      const secretEncrypted = encrypt(input.secret, old.secretEncrypted);
      const enabled = bool(input.enabled);
      const allowedHostnames = (Array.isArray(input.allowedHostnames)
        ? input.allowedHostnames.filter((v: unknown): v is string => typeof v === "string")
        : text(input.allowedHostnames, 1000).split(","))
        .map((v: string) => v.trim().toLowerCase()).filter(Boolean).slice(0, 25);
      const secretReady = Boolean(secretEncrypted || process.env.TURNSTILE_SECRET_KEY);
      if (enabled && (!siteKey || !secretReady)) return json(422, { error: "To enable Turnstile, provide both the public site key and private secret key." });
      next.verification = {
        enabled, provider: "cloudflare-turnstile", siteKey,
        secretEncrypted, allowedHostnames, failClosed: bool(input.failClosed, true),
      };
      fields.push("enabled", "provider", "siteKey", "secretEncrypted", "allowedHostnames", "failClosed");
    }

    if (section === "payments") {
      if ((input.stripeSecretKey || input.stripeWebhookSecret || input.paypalClientSecret) && !process.env.ANERP_LICENSE_ENCRYPTION_KEY) return json(503, { error: "Configure the platform encryption key before storing payment secrets." });
      const stripeSecretKeyEncrypted = encrypt(input.stripeSecretKey, old.stripeSecretKeyEncrypted);
      const stripeWebhookSecretEncrypted = encrypt(input.stripeWebhookSecret, old.stripeWebhookSecretEncrypted);
      const paypalClientSecretEncrypted = encrypt(input.paypalClientSecret, old.paypalClientSecretEncrypted);
      const stripeMode = input.stripeMode === "live" ? "live" : "test";
      const paypalMode = input.paypalMode === "live" ? "live" : "sandbox";
      const stripeEnabled = bool(input.stripeEnabled);
      const paypalEnabled = bool(input.paypalEnabled);
      const stripeReady = Boolean(stripeSecretKeyEncrypted || process.env.STRIPE_SECRET_KEY) && Boolean(stripeWebhookSecretEncrypted || process.env.STRIPE_WEBHOOK_SECRET);
      const previousPayments = await getPlatformRuntimeSettings();
      const stripeSecretValue = text(input.stripeSecretKey, 255) || previousPayments.payments.stripeSecretKey;
      if (stripeEnabled && stripeMode === "live" && stripeSecretValue && !stripeSecretValue.startsWith("sk_live_")) return json(422, { error: "Live mode requires a Stripe live secret key beginning with sk_live_." });
      if (stripeEnabled && stripeMode === "test" && stripeSecretValue && !stripeSecretValue.startsWith("sk_test_")) return json(422, { error: "Test mode requires a Stripe test secret key beginning with sk_test_." });
      const paypalClientId = text(input.paypalClientId, 255);
      const paypalWebhookId = text(input.paypalWebhookId, 255);
      const paypalReady = Boolean(paypalClientId || process.env.PAYPAL_CLIENT_ID) &&
        Boolean(paypalClientSecretEncrypted || process.env.PAYPAL_CLIENT_SECRET) &&
        Boolean(paypalWebhookId || process.env.PAYPAL_WEBHOOK_ID);
      if (stripeEnabled && !stripeReady) return json(422, { error: "Stripe needs an API secret and webhook signing secret before it can be enabled." });

      if (paypalEnabled && !paypalReady) return json(422, { error: "PayPal needs a client ID, client secret and webhook ID before it can be enabled." });
      next.payments = {
        stripeEnabled, stripeMode, stripeSecretKeyEncrypted, stripeWebhookSecretEncrypted,
        paypalEnabled, paypalMode, paypalClientId, paypalClientSecretEncrypted, paypalWebhookId,
      };
      fields.push("stripeEnabled", "stripeMode", "stripeSecretKeyEncrypted", "stripeWebhookSecretEncrypted", "paypalEnabled", "paypalMode", "paypalClientId", "paypalClientSecretEncrypted", "paypalWebhookId");
    }

    if (section === "ova") {
      const downloadUrl = text(input.downloadUrl, 1000);
      const sha256 = text(input.sha256, 64).toLowerCase();
      const latestVersion = text(input.latestVersion, 60);
      if (downloadUrl && !/^https:\/\//i.test(downloadUrl)) return json(422, { error: "OVA release download links must use HTTPS." });
      if (sha256 && !/^[a-f0-9]{64}$/.test(sha256)) return json(422, { error: "Release SHA-256 must contain exactly 64 hexadecimal characters." });
      if (downloadUrl && !sha256) return json(422, { error: "A SHA-256 checksum is required whenever a release download link is published." });
      const updateCheckIntervalHours = Number(input.updateCheckIntervalHours);
      if (!Number.isFinite(updateCheckIntervalHours) || updateCheckIntervalHours < 1 || updateCheckIntervalHours > 168) return json(422, { error: "Update check interval must be from 1 to 168 hours." });
      const noticeMessage = text(input.noticeMessage, 600);
      if (bool(input.noticeEnabled) && !noticeMessage) return json(422, { error: "Enter an OVA notice before enabling it." });
      next.ova = {
        updateChannel: input.updateChannel === "beta" ? "beta" : "stable",
        latestVersion, releaseNotes: text(input.releaseNotes, 2000), downloadUrl, sha256,
        updateCheckIntervalHours, noticeEnabled: bool(input.noticeEnabled), noticeMessage,
      };
      fields.push("updateChannel", "latestVersion", "releaseNotes", "downloadUrl", "sha256", "updateCheckIntervalHours", "noticeEnabled", "noticeMessage");
    }

    await query(
      `INSERT INTO platform_settings (key,value,updated_by,updated_at)
       VALUES ('super_admin_system_settings',$1::jsonb,$2,NOW())
       ON CONFLICT (key) DO UPDATE SET value=EXCLUDED.value,updated_by=EXCLUDED.updated_by,updated_at=NOW()`,
      [JSON.stringify(next), user.id],
    );
    await query(
      `INSERT INTO platform_audit_log (actor_platform_user_id,action,resource_type,details)
       VALUES ($1,$2,'super_admin_system_settings',$3::jsonb)`,
      [user.id, "SYSTEM_SETTINGS_" + section.toUpperCase() + "_UPDATED", JSON.stringify({ section, fields })],
    );
    return json(200, { ok: true, settings: await getAdminSafePlatformSettings() });
  } catch (error) {
    console.error("ANERP super-admin settings update failed:", error);
    return json(500, { error: "The settings could not be saved. Confirm the platform encryption key is configured and try again." });
  }
}
