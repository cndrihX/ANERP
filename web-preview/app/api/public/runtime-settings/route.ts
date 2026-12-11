import { NextResponse } from "next/server";
import { getPlatformRuntimeSettings } from "@/lib/platform-settings";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

export async function GET() {
  try {
    const settings = await getPlatformRuntimeSettings();
    return NextResponse.json({
      website: {
        siteName: settings.website.siteName,
        announcementEnabled: settings.website.announcementEnabled,
        announcementMessage: settings.website.announcementMessage,
        analyticsEnabled: settings.website.analyticsEnabled,
      },
      auth: {
        credentialsEnabled: settings.auth.credentialsEnabled,
        googleEnabled: settings.auth.googleEnabled,
        linkedinEnabled: settings.auth.linkedinEnabled,
      },
      verification: {
        enabled: settings.verification.enabled,
        siteKey: settings.verification.enabled ? settings.verification.siteKey : "",
      },
    }, { headers: { "Cache-Control": "no-store, max-age=0" } });
  } catch (error) {
    console.error("ANERP public runtime settings unavailable:", error);
    return NextResponse.json({
      website: { siteName: "ANERP", announcementEnabled: false, announcementMessage: "", analyticsEnabled: true },
      auth: { credentialsEnabled: true, googleEnabled: false, linkedinEnabled: false },
      verification: { enabled: Boolean(process.env.TURNSTILE_SECRET_KEY && process.env.NEXT_PUBLIC_TURNSTILE_SITE_KEY), siteKey: process.env.NEXT_PUBLIC_TURNSTILE_SITE_KEY || "" },
    }, { headers: { "Cache-Control": "no-store, max-age=0" } });
  }
}
