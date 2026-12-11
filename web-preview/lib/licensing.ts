import { signEntitlementToken, type EntitlementClaims } from "@/lib/platform-crypto";

export type OperatingLocation = { code: string; name: string; location: string | null };
export type LicenseRow = {
  id: string;
  company_id: string;
  company_name: string;
  company_status: string;
  plan_code: string;
  plan_name: string;
  duration_months: number;
  status: string;
  starts_at: Date;
  expires_at: Date;
  installation_id: string | null;
  fingerprint_hash: string | null;
  activation_secret_hash: string | null;
  metadata: { operatingLocations?: OperatingLocation[] } | null;
};

export function signLicenseEntitlement(license: LicenseRow, installationId: string, fingerprintDigest: string) {
  const issuedAt = Math.floor(Date.now() / 1000);
  const expirySeconds = Math.floor(new Date(license.expires_at).getTime() / 1000);
  const exp = Math.min(expirySeconds, issuedAt + 72 * 60 * 60);
  const claims: EntitlementClaims = {
    iss: (process.env.NEXT_PUBLIC_SITE_URL || "https://anerp-preview.vercel.app").replace(/\/+$/, ""),
    aud: "anerp-ova",
    sub: license.id,
    companyId: license.company_id,
    companyName: license.company_name,
    operatingLocations: Array.isArray(license.metadata?.operatingLocations) ? license.metadata!.operatingLocations! : [],
    planCode: license.plan_code,
    planName: license.plan_name,
    installationId,
    fingerprintDigest,
    licenseExpiresAt: new Date(license.expires_at).toISOString(),
    iat: issuedAt,
    exp,
  };
  return signEntitlementToken(claims);
}
