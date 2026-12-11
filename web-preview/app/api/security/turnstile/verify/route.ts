import { createHmac } from "node:crypto";
import { NextRequest, NextResponse } from "next/server";
import { verifyTurnstile } from "@/lib/turnstile";
import { getPlatformRuntimeSettings } from "@/lib/platform-settings";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

export async function POST(request: NextRequest) {
  const body = await request.json().catch(() => null);
  const remoteIp =
    request.headers.get("cf-connecting-ip") ||
    request.headers.get("x-forwarded-for")?.split(",")[0]?.trim() ||
    null;

  const verification = (await getPlatformRuntimeSettings()).verification;
  if (!verification.enabled || !body || !(await verifyTurnstile(body.token, remoteIp))) {
    return NextResponse.json(
      { error: "Complete the security check and try again." },
      { status: 403, headers: { "Cache-Control": "no-store" } },
    );
  }

  const timestamp = Date.now().toString();
  const authSecret = process.env.AUTH_SECRET;
  if (!authSecret) {
    return NextResponse.json({ error: "Social sign-in security is not configured." }, { status: 503 });
  }
  const proof = createHmac("sha256", authSecret).update(timestamp).digest("base64url");
  const response = NextResponse.json({ ok: true }, { headers: { "Cache-Control": "no-store" } });
  response.cookies.set("anerp_oauth_captcha", timestamp + "." + proof, {
    httpOnly: true,
    secure: request.nextUrl.protocol === "https:",
    sameSite: "lax",
    path: "/",
    maxAge: 300,
  });
  return response;
}
