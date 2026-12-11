import { pbkdf2Sync, randomBytes, timingSafeEqual } from "node:crypto";

const ITERATIONS = 310_000;
const KEY_LENGTH = 64;

export function hashPassword(password: string): string {
  const salt = randomBytes(18).toString("base64url");
  const derived = pbkdf2Sync(password, salt, ITERATIONS, KEY_LENGTH, "sha512").toString("hex");
  return `pbkdf2$${ITERATIONS}$${salt}$${derived}`;
}

export function verifyPassword(password: string, encoded: string): boolean {
  if (!encoded || typeof encoded !== "string") return false;
  const [scheme, roundsText, salt, expectedHex] = encoded.split("$");
  if (scheme !== "pbkdf2" || !roundsText || !salt || !expectedHex) return false;
  const rounds = Number(roundsText);
  if (!Number.isInteger(rounds) || rounds < 100_000 || rounds > 1_000_000) return false;
  const expected = Buffer.from(expectedHex, "hex");
  if (expected.length !== KEY_LENGTH) return false;
  const actual = pbkdf2Sync(password, salt, rounds, expected.length, "sha512");
  return timingSafeEqual(actual, expected);
}
