import {
  createCipheriv,
  createDecipheriv,
  createHmac,
  createSign,
  randomBytes,
  randomUUID,
  timingSafeEqual,
} from "node:crypto";

function env(name: string): string {
  const value = process.env[name];
  if (!value) throw new Error(`${name} is not configured`);
  return value.replace(/\\n/g, "\n");
}

export function hashServerValue(purpose: string, value: string): string {
  return createHmac("sha256", env("ANERP_LICENSE_HASH_SECRET"))
    .update(purpose + ":" + value)
    .digest("hex");
}

export function safeHashEquals(expected: string, supplied: string): boolean {
  const left = Buffer.from(expected, "hex");
  const right = Buffer.from(supplied, "hex");
  return left.length === right.length && left.length > 0 && timingSafeEqual(left, right);
}

export function newLicenseKey(): string {
  const body = randomBytes(24).toString("hex").toUpperCase();
  return `ANERP-OVA-${body.match(/.{1,6}/g)?.join("-") || body}`;
}

export function newActivationSecret(): string {
  return randomBytes(48).toString("base64url");
}

export function encryptReceipt(value: string): Buffer {
  const key = Buffer.from(env("ANERP_RECEIPT_ENCRYPTION_KEY"), "hex");
  if (key.length !== 32) throw new Error("ANERP_RECEIPT_ENCRYPTION_KEY must be 32 bytes.");
  const iv = randomBytes(12);
  const cipher = createCipheriv("aes-256-gcm", key, iv);
  const encrypted = Buffer.concat([cipher.update(value, "utf8"), cipher.final()]);
  return Buffer.concat([Buffer.from([1]), iv, cipher.getAuthTag(), encrypted]);
}

export function decryptReceipt(value: Buffer): string {
  const key = Buffer.from(env("ANERP_RECEIPT_ENCRYPTION_KEY"), "hex");
  if (key.length !== 32 || value.length < 30 || value[0] !== 1) throw new Error("Encrypted receipt is invalid.");
  const decipher = createDecipheriv("aes-256-gcm", key, value.subarray(1, 13));
  decipher.setAuthTag(value.subarray(13, 29));
  return Buffer.concat([decipher.update(value.subarray(29)), decipher.final()]).toString("utf8");
}

export function encryptPlatformSecret(value: string): Buffer {
  const key = Buffer.from(env("ANERP_LICENSE_ENCRYPTION_KEY"), "hex");
  if (key.length !== 32) throw new Error("ANERP_LICENSE_ENCRYPTION_KEY must be 32 bytes.");
  const iv = randomBytes(12);
  const cipher = createCipheriv("aes-256-gcm", key, iv);
  const encrypted = Buffer.concat([cipher.update(value, "utf8"), cipher.final()]);
  return Buffer.concat([Buffer.from([1]), iv, cipher.getAuthTag(), encrypted]);
}

export function decryptPlatformSecret(value: Buffer): string {
  const key = Buffer.from(env("ANERP_LICENSE_ENCRYPTION_KEY"), "hex");
  if (key.length !== 32 || value.length < 30 || value[0] !== 1) throw new Error("Encrypted record is invalid.");
  const iv = value.subarray(1, 13);
  const tag = value.subarray(13, 29);
  const ciphertext = value.subarray(29);
  const decipher = createDecipheriv("aes-256-gcm", key, iv);
  decipher.setAuthTag(tag);
  return Buffer.concat([decipher.update(ciphertext), decipher.final()]).toString("utf8");
}

export type EntitlementClaims = {
  iss: string;
  aud: "anerp-ova";
  sub: string;
  companyId: string;
  companyName: string;
  operatingLocations?: { code: string; name: string; location: string | null }[];
  planCode: string;
  planName: string;
  installationId: string;
  fingerprintDigest: string;
  licenseExpiresAt: string;
  iat: number;
  exp: number;
};

export function signEntitlementToken(claims: EntitlementClaims): string {
  const privateKey = env("ANERP_LICENSE_PRIVATE_KEY");
  const header = Buffer.from(JSON.stringify({ alg: "RS256", typ: "JWT", kid: "anerp-license-v1" })).toString("base64url");
  const body = Buffer.from(JSON.stringify(claims)).toString("base64url");
  const input = header + "." + body;
  const signer = createSign("RSA-SHA256");
  signer.update(input);
  signer.end();
  return input + "." + signer.sign(privateKey).toString("base64url");
}

export function verifyWebhookSignature(payload: string, signature: string, secret: string, toleranceSeconds = 300): boolean {
  const parts = Object.fromEntries(signature.split(",").map((part) => {
    const [key, ...value] = part.split("=");
    return [key, value.join("=")];
  }));
  const timestamp = Number(parts.t);
  if (!Number.isFinite(timestamp) || Math.abs(Date.now() / 1000 - timestamp) > toleranceSeconds || !parts.v1) return false;
  const expected = createHmac("sha256", secret).update(`${timestamp}.${payload}`).digest();
  const actual = Buffer.from(parts.v1, "hex");
  return expected.length === actual.length && timingSafeEqual(expected, actual);
}

export function paymentAmountToMinor(amount: number): number {
  if (!Number.isFinite(amount) || amount < 0 || amount > 9_999_999_999) throw new Error("Invalid payment amount.");
  return Math.round(amount * 100);
}

export function newUuid(): string {
  return randomUUID();
}
