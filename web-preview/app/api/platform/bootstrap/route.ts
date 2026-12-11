import { createHash } from "node:crypto";
import { NextRequest, NextResponse } from "next/server";
import { db } from "@/lib/db";
import { hashPassword } from "@/lib/password";
import { verifyTurnstile } from "@/lib/turnstile";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

type BootstrapOutcome = {
  status: "created" | "already_created" | "invalid_invitation";
  user?: {
    id: number | string;
    email: string;
    display_name: string;
    role_code: string;
  };
};

export async function POST(request: NextRequest) {
  const bodyValue = await request.json().catch(() => null);
  if (!bodyValue || typeof bodyValue !== "object") {
    return NextResponse.json({ error: "Invalid setup request." }, { status: 400 });
  }

  const body = bodyValue as Record<string, unknown>;
  const token = typeof body.token === "string" ? body.token : "";
  const name = typeof body.name === "string" ? body.name.trim() : "";
  const email = typeof body.email === "string" ? body.email.trim().toLowerCase() : "";
  const password = typeof body.password === "string" ? body.password : "";

  if (
    token.length < 40 ||
    token.length > 180 ||
    !name ||
    name.length > 160 ||
    !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) ||
    password.length < 14 ||
    password.length > 200
  ) {
    return NextResponse.json(
      { error: "Enter your authorised email, full name, and a unique password of at least 14 characters." },
      { status: 422 },
    );
  }

  const remoteIp =
    request.headers.get("cf-connecting-ip") ||
    request.headers.get("x-forwarded-for")?.split(",")[0]?.trim() ||
    null;
  if (!(await verifyTurnstile(body.turnstileToken, remoteIp))) {
    return NextResponse.json(
      { error: "Complete the security check before creating the administrator account." },
      { status: 403, headers: { "Cache-Control": "no-store" } },
    );
  }

  const tokenHash = createHash("sha256").update(token).digest("hex");
  const client = await db.connect();

  try {
    const result = await client.query<{ result: BootstrapOutcome }>(
      "SELECT public.bootstrap_initial_platform_admin($1, $2, $3, $4) AS result",
      [tokenHash, email, name, hashPassword(password)],
    );
    const outcome = result.rows[0]?.result;

    if (!outcome) {
      throw new Error("The platform bootstrap function returned no result.");
    }

    if (outcome.status === "already_created") {
      return NextResponse.json(
        { error: "The initial platform administrator has already been created. Sign in instead." },
        { status: 409, headers: { "Cache-Control": "no-store" } },
      );
    }

    if (outcome.status === "invalid_invitation") {
      return NextResponse.json(
        { error: "This administrator setup link is invalid, expired or already used." },
        { status: 403, headers: { "Cache-Control": "no-store" } },
      );
    }

    if (outcome.status !== "created" || !outcome.user) {
      throw new Error("The platform bootstrap function returned an invalid result.");
    }

    return NextResponse.json(
      { ok: true, user: outcome.user },
      { status: 201, headers: { "Cache-Control": "no-store" } },
    );
  } catch (error) {
    console.error("ANERP platform bootstrap failed:", error);
    return NextResponse.json(
      { error: "The initial administrator account could not be created." },
      { status: 500, headers: { "Cache-Control": "no-store" } },
    );
  } finally {
    client.release();
  }
}
