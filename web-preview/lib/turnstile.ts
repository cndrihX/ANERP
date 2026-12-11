import { getPlatformRuntimeSettings } from "@/lib/platform-settings";

export async function verifyTurnstile(token: unknown, remoteIp?: string | null): Promise<boolean> {
  const settings = await getPlatformRuntimeSettings();
  // When verification is deliberately disabled, preserve the existing non-blocking sign-in flow.
  if (!settings.verification.enabled) return true;
  const secret = settings.verification.secret;
  if (!secret) return !settings.verification.failClosed;
  if (typeof token !== "string" || token.length < 10 || token.length > 2048) return false;

  const payload = new URLSearchParams({ secret, response: token });
  if (remoteIp && remoteIp.length <= 64) payload.set("remoteip", remoteIp);

  try {
    const response = await fetch("https://challenges.cloudflare.com/turnstile/v0/siteverify", {
      method: "POST",
      headers: { "Content-Type": "application/x-www-form-urlencoded" },
      body: payload,
      cache: "no-store",
      signal: AbortSignal.timeout(5000),
    });
    if (!response.ok) return !settings.verification.failClosed;
    const result = await response.json() as { success?: boolean; action?: string; hostname?: string };
    if (result.success !== true || (result.action && result.action !== "anerp_form")) return false;
    const allowed = settings.verification.allowedHostnames;
    if (allowed.length > 0 && (!result.hostname || !allowed.includes(result.hostname.toLowerCase()))) return false;
    return true;
  } catch {
    return !settings.verification.failClosed;
  }
}
