import { query } from "@/lib/db";
import { decryptPlatformSecret } from "@/lib/platform-crypto";

export type PlatformRuntimeSettings = {
  website: {
    siteName: string;
    announcementEnabled: boolean;
    announcementMessage: string;
    analyticsEnabled: boolean;
    trafficRetentionDays: number;
  };
  smtp: {
    enabled: boolean;
    host: string;
    port: number;
    secure: boolean;
    username: string;
    password: string;
    fromName: string;
    fromEmail: string;
  };
  auth: {
    credentialsEnabled: boolean;
    googleEnabled: boolean;
    linkedinEnabled: boolean;
    sessionMaxAgeHours: number;
  };
  verification: {
    enabled: boolean;
    provider: "cloudflare-turnstile";
    siteKey: string;
    secret: string;
    allowedHostnames: string[];
    failClosed: boolean;
  };
  payments: {
    stripeEnabled: boolean;
    stripeMode: "test" | "live";
    stripeSecretKey: string;
    stripeWebhookSecret: string;
    paypalEnabled: boolean;
    paypalMode: "sandbox" | "live";
    paypalClientId: string;
    paypalClientSecret: string;
    paypalWebhookId: string;
  };
  ova: {
    updateChannel: "stable" | "beta";
    latestVersion: string;
    releaseNotes: string;
    downloadUrl: string;
    sha256: string;
    updateCheckIntervalHours: number;
    noticeEnabled: boolean;
    noticeMessage: string;
  };
};

type Stored = Record<string, any>;

const defaults: PlatformRuntimeSettings = {
  website: {
    siteName: "ANERP",
    announcementEnabled: false,
    announcementMessage: "",
    analyticsEnabled: true,
    trafficRetentionDays: 180,
  },
  smtp: {
    enabled: Boolean(process.env.SMTP_HOST && (process.env.SMTP_FROM_EMAIL || process.env.SMTP_FROM) && process.env.SMTP_PASSWORD),
    host: process.env.SMTP_HOST || "",
    port: Number(process.env.SMTP_PORT) || 587,
    secure: process.env.SMTP_SECURE === "true" || process.env.SMTP_PORT === "465",
    username: process.env.SMTP_USERNAME || process.env.SMTP_USER || "",
    password: process.env.SMTP_PASSWORD || "",
    fromName: process.env.SMTP_FROM_NAME || "ANERP",
    fromEmail: process.env.SMTP_FROM_EMAIL || process.env.SMTP_FROM || "",
  },
  auth: {
    credentialsEnabled: true,
    googleEnabled: true,
    linkedinEnabled: true,
    sessionMaxAgeHours: 8,
  },
  verification: {
    enabled: Boolean(process.env.TURNSTILE_SECRET_KEY && process.env.NEXT_PUBLIC_TURNSTILE_SITE_KEY),
    provider: "cloudflare-turnstile",
    siteKey: process.env.NEXT_PUBLIC_TURNSTILE_SITE_KEY || "",
    secret: process.env.TURNSTILE_SECRET_KEY || "",
    allowedHostnames: (process.env.TURNSTILE_ALLOWED_HOSTNAMES || "").split(",").map((v) => v.trim().toLowerCase()).filter(Boolean),
    failClosed: true,
  },
  payments: {
    stripeEnabled: Boolean(process.env.STRIPE_SECRET_KEY && process.env.STRIPE_WEBHOOK_SECRET),
    stripeMode: process.env.STRIPE_SECRET_KEY?.startsWith("sk_live_") ? "live" : "test",
    stripeSecretKey: process.env.STRIPE_SECRET_KEY || "",
    stripeWebhookSecret: process.env.STRIPE_WEBHOOK_SECRET || "",
    paypalEnabled: Boolean(process.env.PAYPAL_CLIENT_ID && process.env.PAYPAL_CLIENT_SECRET && process.env.PAYPAL_WEBHOOK_ID),
    paypalMode: process.env.PAYPAL_MODE === "live" ? "live" : "sandbox",
    paypalClientId: process.env.PAYPAL_CLIENT_ID || "",
    paypalClientSecret: process.env.PAYPAL_CLIENT_SECRET || "",
    paypalWebhookId: process.env.PAYPAL_WEBHOOK_ID || "",
  },
  ova: {
    updateChannel: "stable",
    latestVersion: "",
    releaseNotes: "",
    downloadUrl: "",
    sha256: "",
    updateCheckIntervalHours: 24,
    noticeEnabled: false,
    noticeMessage: "",
  },
};

function record(value: unknown): Stored {
  return value && typeof value === "object" && !Array.isArray(value) ? value as Stored : {};
}

function decrypt(value: unknown): string {
  if (typeof value !== "string" || !value) return "";
  try {
    return decryptPlatformSecret(Buffer.from(value, "base64"));
  } catch {
    return "";
  }
}

export async function readStoredPlatformSettings(): Promise<Stored> {
  const result = await query<{ value: unknown }>(
    "SELECT value FROM platform_settings WHERE key='super_admin_system_settings' LIMIT 1",
  );
  return record(result.rows[0]?.value);
}

export async function getPlatformRuntimeSettings(): Promise<PlatformRuntimeSettings> {
  const stored = await readStoredPlatformSettings();
  const website = { ...defaults.website, ...record(stored.website) };
  const smtpStored = record(stored.smtp);
  const auth = { ...defaults.auth, ...record(stored.auth) };
  const verificationStored = record(stored.verification);
  const paymentsStored = record(stored.payments);
  const ova = { ...defaults.ova, ...record(stored.ova) };

  return {
    website: {
      siteName: String(website.siteName || defaults.website.siteName).slice(0, 100),
      announcementEnabled: Boolean(website.announcementEnabled),
      announcementMessage: String(website.announcementMessage || "").slice(0, 600),
      analyticsEnabled: website.analyticsEnabled !== false,
      trafficRetentionDays: [30, 90, 180, 365].includes(Number(website.trafficRetentionDays)) ? Number(website.trafficRetentionDays) : 180,
    },
    smtp: {
      enabled: smtpStored.enabled === undefined ? defaults.smtp.enabled : Boolean(smtpStored.enabled),
      host: String(smtpStored.host || defaults.smtp.host).slice(0, 255),
      port: Math.min(65535, Math.max(1, Number(smtpStored.port) || defaults.smtp.port)),
      secure: smtpStored.secure === undefined ? defaults.smtp.secure : Boolean(smtpStored.secure),
      username: String(smtpStored.username || defaults.smtp.username).slice(0, 255),
      password: decrypt(smtpStored.passwordEncrypted) || defaults.smtp.password,
      fromName: String(smtpStored.fromName || defaults.smtp.fromName).slice(0, 160),
      fromEmail: String(smtpStored.fromEmail || defaults.smtp.fromEmail).slice(0, 255),
    },
    auth: {
      credentialsEnabled: auth.credentialsEnabled !== false,
      googleEnabled: auth.googleEnabled !== false && Boolean(process.env.AUTH_GOOGLE_ID && process.env.AUTH_GOOGLE_SECRET),
      linkedinEnabled: auth.linkedinEnabled !== false && Boolean(process.env.AUTH_LINKEDIN_ID && process.env.AUTH_LINKEDIN_SECRET),
      sessionMaxAgeHours: Math.min(24, Math.max(1, Number(auth.sessionMaxAgeHours) || 8)),
    },
    verification: {
      enabled: verificationStored.enabled === undefined ? defaults.verification.enabled : Boolean(verificationStored.enabled),
      provider: "cloudflare-turnstile",
      siteKey: String(verificationStored.siteKey || defaults.verification.siteKey).slice(0, 255),
      secret: decrypt(verificationStored.secretEncrypted) || defaults.verification.secret,
      allowedHostnames: Array.isArray(verificationStored.allowedHostnames)
        ? verificationStored.allowedHostnames.filter((v: unknown): v is string => typeof v === "string").map((v: string) => v.toLowerCase()).slice(0, 25)
        : defaults.verification.allowedHostnames,
      failClosed: verificationStored.failClosed !== false,
    },
    payments: {
      stripeEnabled: paymentsStored.stripeEnabled === undefined ? defaults.payments.stripeEnabled : Boolean(paymentsStored.stripeEnabled),
      stripeMode: paymentsStored.stripeMode === undefined ? defaults.payments.stripeMode : paymentsStored.stripeMode === "live" ? "live" : "test",
      stripeSecretKey: decrypt(paymentsStored.stripeSecretKeyEncrypted) || defaults.payments.stripeSecretKey,
      stripeWebhookSecret: decrypt(paymentsStored.stripeWebhookSecretEncrypted) || defaults.payments.stripeWebhookSecret,
      paypalEnabled: paymentsStored.paypalEnabled === undefined ? defaults.payments.paypalEnabled : Boolean(paymentsStored.paypalEnabled),
      paypalMode: paymentsStored.paypalMode === "live" ? "live" : "sandbox",
      paypalClientId: String(paymentsStored.paypalClientId || defaults.payments.paypalClientId).slice(0, 255),
      paypalClientSecret: decrypt(paymentsStored.paypalClientSecretEncrypted) || defaults.payments.paypalClientSecret,
      paypalWebhookId: String(paymentsStored.paypalWebhookId || defaults.payments.paypalWebhookId).slice(0, 255),
    },
    ova: {
      updateChannel: ova.updateChannel === "beta" ? "beta" : "stable",
      latestVersion: String(ova.latestVersion || "").slice(0, 60),
      releaseNotes: String(ova.releaseNotes || "").slice(0, 2000),
      downloadUrl: String(ova.downloadUrl || "").slice(0, 1000),
      sha256: String(ova.sha256 || "").toLowerCase().slice(0, 64),
      updateCheckIntervalHours: Math.min(168, Math.max(1, Number(ova.updateCheckIntervalHours) || 24)),
      noticeEnabled: Boolean(ova.noticeEnabled),
      noticeMessage: String(ova.noticeMessage || "").slice(0, 600),
    },
  };
}

export async function getAdminSafePlatformSettings() {
  const stored = await readStoredPlatformSettings();
  const runtime = await getPlatformRuntimeSettings();
  const hasSecret = (group: string, field: string) => Boolean(record(stored[group])[field]);
  const env = {
    googleConfigured: Boolean(process.env.AUTH_GOOGLE_ID && process.env.AUTH_GOOGLE_SECRET),
    linkedinConfigured: Boolean(process.env.AUTH_LINKEDIN_ID && process.env.AUTH_LINKEDIN_SECRET),
    licenseSigningConfigured: Boolean(process.env.ANERP_LICENSE_PRIVATE_KEY),
    licenseHashConfigured: Boolean(process.env.ANERP_LICENSE_HASH_SECRET),
    platformEncryptionConfigured: Boolean(process.env.ANERP_LICENSE_ENCRYPTION_KEY),
    authSecretConfigured: Boolean(process.env.AUTH_SECRET),
  };
  return {
    website: runtime.website,
    smtp: { ...runtime.smtp, password: "", passwordConfigured: hasSecret("smtp", "passwordEncrypted") || Boolean(process.env.SMTP_PASSWORD) },
    auth: { ...runtime.auth, ...env },
    verification: { ...runtime.verification, secret: "", secretConfigured: hasSecret("verification", "secretEncrypted") || Boolean(process.env.TURNSTILE_SECRET_KEY) },
    payments: {
      stripeEnabled: runtime.payments.stripeEnabled,
      stripeMode: runtime.payments.stripeMode,
      stripeSecretConfigured: hasSecret("payments", "stripeSecretKeyEncrypted") || Boolean(process.env.STRIPE_SECRET_KEY),
      stripeWebhookSecretConfigured: hasSecret("payments", "stripeWebhookSecretEncrypted") || Boolean(process.env.STRIPE_WEBHOOK_SECRET),
      paypalEnabled: runtime.payments.paypalEnabled,
      paypalMode: runtime.payments.paypalMode,
      paypalClientId: runtime.payments.paypalClientId,
      paypalWebhookId: runtime.payments.paypalWebhookId,
      paypalClientIdConfigured: Boolean(runtime.payments.paypalClientId),
      paypalClientSecretConfigured: hasSecret("payments", "paypalClientSecretEncrypted") || Boolean(process.env.PAYPAL_CLIENT_SECRET),
      paypalWebhookIdConfigured: Boolean(runtime.payments.paypalWebhookId),
    },
    ova: runtime.ova,
  };
}
