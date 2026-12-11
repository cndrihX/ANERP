import { createHmac, randomUUID } from "node:crypto";
import { NextRequest, NextResponse } from "next/server";
import { query } from "@/lib/db";
import { getPlatformRuntimeSettings } from "@/lib/platform-settings";

export const runtime = "nodejs";
export const dynamic = "force-dynamic";

const VISITOR_COOKIE = "anerp_visitor";
const UUID_PATTERN = /^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;
const PUBLIC_PATHS = new Set(["/", "/about", "/signin"]);
const CTA_EVENTS = new Set([
  "workspace_open",
  "login_open",
  "platform_explore",
  "module_explore",
  "developer_contact",
  "developer_profile",
]);

type EventType = "page_view" | "heartbeat" | "cta_click";

function hashIdentifier(secret: string, kind: string, value: string) {
  return createHmac("sha256", secret).update(kind + ":" + value).digest("hex");
}

function parseExternalReferrer(value: unknown, currentHost: string): string | null {
  if (typeof value !== "string" || !value || value.length > 2048) return null;
  try {
    const parsed = new URL(value);
    if (!["http:", "https:"].includes(parsed.protocol)) return null;
    if (parsed.hostname.toLowerCase() === currentHost.toLowerCase()) return null;
    return parsed.hostname.toLowerCase().replace(/^www\./, "").slice(0, 255);
  } catch {
    return null;
  }
}

function noStore() {
  return { "Cache-Control": "private, no-store, max-age=0" };
}

export async function POST(request: NextRequest) {
  const runtimeSettings = await getPlatformRuntimeSettings();
  if (!runtimeSettings.website.analyticsEnabled) return NextResponse.json({ ok: true, recorded: false, disabled: true }, { headers: noStore() });
  const origin = request.headers.get("origin");
  const fetchSite = request.headers.get("sec-fetch-site");
  if ((origin && origin !== request.nextUrl.origin) || (!origin && fetchSite !== "same-origin")) {
    return NextResponse.json({ ok: false }, { status: 403, headers: noStore() });
  }

  const contentType = request.headers.get("content-type") || "";
  if (!contentType.toLowerCase().includes("application/json")) {
    return NextResponse.json({ ok: false }, { status: 415, headers: noStore() });
  }

  const secret = process.env.AUTH_SECRET || process.env.NEXTAUTH_SECRET;
  if (!secret) {
    return NextResponse.json({ ok: false }, { status: 503, headers: noStore() });
  }

  const parsedBody = await request.json().catch(() => null);
  if (!parsedBody || typeof parsedBody !== "object") {
    return NextResponse.json({ ok: false }, { status: 400, headers: noStore() });
  }

  const body = parsedBody as Record<string, unknown>;
  const eventType = body.eventType;
  if (eventType !== "page_view" && eventType !== "heartbeat" && eventType !== "cta_click") {
    return NextResponse.json({ ok: false }, { status: 400, headers: noStore() });
  }

  const sessionId = typeof body.sessionId === "string" ? body.sessionId : "";
  if (!UUID_PATTERN.test(sessionId)) {
    return NextResponse.json({ ok: false }, { status: 400, headers: noStore() });
  }

  const requestedPath = typeof body.path === "string" ? body.path : "";
  let pagePath = "";
  try {
    const normalized = new URL(requestedPath, request.nextUrl.origin);
    if (normalized.origin === request.nextUrl.origin) pagePath = normalized.pathname;
  } catch {
    pagePath = "";
  }
  if (!PUBLIC_PATHS.has(pagePath)) {
    return NextResponse.json({ ok: false }, { status: 400, headers: noStore() });
  }

  const eventName = typeof body.eventName === "string" ? body.eventName : "";
  if (eventType === "cta_click" && !CTA_EVENTS.has(eventName)) {
    return NextResponse.json({ ok: false }, { status: 400, headers: noStore() });
  }

  const existingVisitorId = request.cookies.get(VISITOR_COOKIE)?.value || "";
  const hasValidVisitorCookie = UUID_PATTERN.test(existingVisitorId);
  const visitorId = hasValidVisitorCookie ? existingVisitorId : randomUUID();
  const visitorHash = hashIdentifier(secret, "visitor", visitorId);
  const sessionHash = hashIdentifier(secret, "session", sessionId);
  const referrerHost = eventType === "page_view"
    ? parseExternalReferrer(body.referrer, request.nextUrl.hostname)
    : null;

  try {
    const inserted = await query<{ id: string }>(
      `INSERT INTO website_traffic_events
         (visitor_hash, session_hash, event_type, page_path, referrer_host, event_name)
       SELECT $1, $2, $3, $4, $5, $6
        WHERE (SELECT COUNT(*) FROM website_traffic_events recent
                WHERE recent.visitor_hash = $1
                  AND recent.created_at >= NOW() - INTERVAL '1 minute') < 120
          AND NOT EXISTS (
            SELECT 1 FROM website_traffic_events duplicate
             WHERE duplicate.visitor_hash = $1
               AND duplicate.session_hash = $2
               AND duplicate.event_type = $3
               AND duplicate.page_path = $4
               AND COALESCE(duplicate.event_name, '') = COALESCE($6, '')
               AND duplicate.created_at > NOW() - CASE
                 WHEN $3 = 'heartbeat' THEN INTERVAL '50 seconds'
                 WHEN $3 = 'page_view' THEN INTERVAL '5 seconds'
                 ELSE INTERVAL '2 seconds'
               END
          )
       RETURNING id::text`,
      [
        visitorHash,
        sessionHash,
        eventType,
        pagePath,
        referrerHost,
        eventType === "cta_click" ? eventName : null,
      ],
    );

    const id = inserted.rows[0]?.id;
    if (id && Number(id) % 250 === 0) {
      await query(
        `DELETE FROM website_traffic_events
          WHERE id IN (
            SELECT id FROM website_traffic_events
             WHERE created_at < NOW() - ($1::int * INTERVAL '1 day')
             ORDER BY created_at ASC
             LIMIT 500
          )`,
        [runtimeSettings.website.trafficRetentionDays],
      ).catch(() => undefined);
    }

    const response = NextResponse.json({ ok: true, recorded: Boolean(id) }, { headers: noStore() });
    if (!hasValidVisitorCookie) {
      response.cookies.set(VISITOR_COOKIE, visitorId, {
        httpOnly: true,
        secure: request.nextUrl.protocol === "https:",
        sameSite: "lax",
        path: "/",
        maxAge: 60 * 60 * 24 * 365,
      });
    }
    return response;
  } catch (error) {
    console.error("ANERP first-party traffic event could not be stored:", error);
    return NextResponse.json({ ok: false }, { status: 503, headers: noStore() });
  }
}

export async function GET(request: NextRequest) {
  const runtimeSettings = await getPlatformRuntimeSettings();
  if (!runtimeSettings.website.analyticsEnabled) return NextResponse.json({ status: "disabled" }, { headers: noStore() });
  const requestedDays = Number(request.nextUrl.searchParams.get("days") || 30);
  const days = [7, 30, 90].includes(requestedDays) ? requestedDays : 30;
  const since = new Date(Date.now() - days * 24 * 60 * 60 * 1000);

  try {
    const [summary, referrers, pages, events] = await Promise.all([
      query<{
        visitors: number;
        pageviews: number;
        sessions: number;
        active_visitors: number;
        cta_clicks: number;
        workspace_views: number;
      }>(
        `SELECT
           COUNT(DISTINCT visitor_hash) FILTER (WHERE event_type = 'page_view')::int AS visitors,
           COUNT(*) FILTER (WHERE event_type = 'page_view')::int AS pageviews,
           COUNT(DISTINCT session_hash) FILTER (WHERE event_type = 'page_view')::int AS sessions,
           COUNT(DISTINCT visitor_hash) FILTER (WHERE created_at >= NOW() - INTERVAL '5 minutes')::int AS active_visitors,
           COUNT(*) FILTER (WHERE event_type = 'cta_click')::int AS cta_clicks,
           COUNT(*) FILTER (WHERE event_type = 'page_view' AND page_path = '/signin')::int AS workspace_views
          FROM website_traffic_events
         WHERE created_at >= $1`,
        [since],
      ),
      query<{ name: string; visitors: number; pageviews: number }>(
        `SELECT referrer_host AS name,
                COUNT(DISTINCT visitor_hash)::int AS visitors,
                COUNT(*)::int AS pageviews
           FROM website_traffic_events
          WHERE event_type = 'page_view'
            AND created_at >= $1
            AND referrer_host IS NOT NULL
          GROUP BY referrer_host
          ORDER BY pageviews DESC, visitors DESC
          LIMIT 6`,
        [since],
      ),
      query<{ name: string; visitors: number; pageviews: number }>(
        `SELECT page_path AS name,
                COUNT(DISTINCT visitor_hash)::int AS visitors,
                COUNT(*)::int AS pageviews
           FROM website_traffic_events
          WHERE event_type = 'page_view' AND created_at >= $1
          GROUP BY page_path
          ORDER BY pageviews DESC, visitors DESC
          LIMIT 6`,
        [since],
      ),
      query<{ name: string; visitors: number; clicks: number }>(
        `SELECT event_name AS name,
                COUNT(DISTINCT visitor_hash)::int AS visitors,
                COUNT(*)::int AS clicks
           FROM website_traffic_events
          WHERE event_type = 'cta_click'
            AND created_at >= $1
            AND event_name IS NOT NULL
          GROUP BY event_name
          ORDER BY clicks DESC, visitors DESC
          LIMIT 6`,
        [since],
      ),
    ]);

    const totals = summary.rows[0];
    return NextResponse.json(
      {
        status: "ready",
        visitors: totals?.visitors ?? 0,
        pageviews: totals?.pageviews ?? 0,
        sessions: totals?.sessions ?? 0,
        activeVisitors: totals?.active_visitors ?? 0,
        ctaClicks: totals?.cta_clicks ?? 0,
        workspaceViews: totals?.workspace_views ?? 0,
        referrers: referrers.rows,
        pages: pages.rows,
        events: events.rows,
        days,
      },
      { headers: noStore() },
    );
  } catch (error) {
    console.error("ANERP first-party traffic report unavailable:", error);
    return NextResponse.json(
      { status: "analytics_unavailable" },
      { status: 503, headers: noStore() },
    );
  }
}
