import { NextRequest, NextResponse } from "next/server";
import { getPlatformUser } from "@/lib/platform-auth";
import { sendPlatformTestEmail } from "@/lib/platform-mail";
import { query } from "@/lib/db";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

export async function POST(request: NextRequest) {
  const user = await getPlatformUser();
  if (!user || user.roleCode !== "super_admin") return NextResponse.json({ error: "Only the super-admin can test SMTP." }, { status: 403 });
  const body = await request.json().catch(() => null);
  const recipient = typeof body?.recipient === "string" ? body.recipient.trim().toLowerCase() : "";
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(recipient)) return NextResponse.json({ error: "Enter a valid test recipient address." }, { status: 422 });
  try {
    await sendPlatformTestEmail(recipient);
    await query(
      `INSERT INTO platform_audit_log(actor_platform_user_id,action,resource_type,details)
       VALUES($1,'PLATFORM_SMTP_TEST_SENT','platform_settings',$2::jsonb)`,
      [user.id, JSON.stringify({ recipient })],
    );
    return NextResponse.json({ ok: true, message: "Test email sent successfully." }, { headers: { "Cache-Control": "no-store" } });
  } catch (error) {
    const message = error instanceof Error ? error.message.slice(0, 300) : "SMTP test failed.";
    console.error("ANERP SMTP test failed:", error);
    return NextResponse.json({ error: message }, { status: 502, headers: { "Cache-Control": "no-store" } });
  }
}
