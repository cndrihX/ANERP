"use client";

import { useEffect, useState } from "react";
import { Activity, ArrowUpRight, Eye, Globe2, MousePointerClick, Users, UserRoundCheck } from "lucide-react";

type MetricRow = { name: string; visitors: number; pageviews: number };
type EventRow = { name: string; visitors: number; clicks: number };
type TrafficResponse = {
  status: "ready" | "analytics_unavailable";
  visitors?: number;
  pageviews?: number;
  sessions?: number;
  activeVisitors?: number;
  ctaClicks?: number;
  workspaceViews?: number;
  referrers?: MetricRow[];
  pages?: MetricRow[];
  events?: EventRow[];
};
const periods = [7, 30, 90] as const;
const fmt = (value?: number) => typeof value === "number" ? value.toLocaleString() : "0";
const eventLabels: Record<string, string> = {
  workspace_open: "Open workspace",
  login_open: "Log in",
  platform_explore: "Explore platform",
  module_explore: "Explore module",
  developer_contact: "Contact developer",
  developer_profile: "Developer profile",
};

export function TrafficOverview() {
  const [days, setDays] = useState<(typeof periods)[number]>(30);
  const [data, setData] = useState<TrafficResponse | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    const controller = new AbortController();
    let active = true;
    setLoading(true);
    fetch("/api/traffic?days=" + days, {
      cache: "no-store",
      signal: controller.signal,
    })
      .then(async (response) => {
        if (!response.ok) throw new Error("Traffic report unavailable");
        return response.json() as Promise<TrafficResponse>;
      })
      .then((result) => {
        if (active) setData(result);
      })
      .catch((error: unknown) => {
        if (active && !(error instanceof Error && error.name === "AbortError")) {
          setData({ status: "analytics_unavailable" });
        }
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => {
      active = false;
      controller.abort();
    };
  }, [days]);

  const ready = !loading && data?.status === "ready";

  return (
    <section className="traffic-section relative px-5 py-16 sm:px-8 sm:py-20 lg:px-12">
      <div className="mx-auto max-w-[1180px]">
        <div className="traffic-overview-card overflow-hidden rounded-[26px] border p-6 sm:p-8">
          <div className="flex flex-col justify-between gap-5 sm:flex-row sm:items-center">
            <div>
              <p className="marketing-eyebrow">Website activity</p>
              <h2 className="marketing-section-title mt-3 text-[clamp(1.7rem,3.2vw,2.5rem)]">ANERP traffic overview</h2>
              <p className="mt-2 text-[12px] text-slate-400">First-party visitor activity across the public ANERP website.</p>
            </div>
            <div className="traffic-period-control inline-flex w-fit items-center gap-1 rounded-full border p-1">
              {periods.map((period) => (
                <button
                  key={period}
                  type="button"
                  onClick={() => setDays(period)}
                  aria-pressed={days === period}
                  className="rounded-full px-3 py-1.5 text-[10px] font-semibold transition"
                >
                  {period} days
                </button>
              ))}
            </div>
          </div>

          {ready ? (
            <>
              <div className="mt-7 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                <div className="traffic-stat-card">
                  <div className="flex items-center justify-between">
                    <span className="text-[10px] font-semibold uppercase tracking-[.13em] text-slate-500">Unique visitors</span>
                    <Users className="h-4 w-4 text-blue-400" />
                  </div>
                  <div className="mt-3 text-2xl font-semibold tracking-tight text-white">{fmt(data.visitors)}</div>
                  <p className="mt-1 text-[10px] text-slate-500">Anonymous browsers</p>
                </div>
                <div className="traffic-stat-card">
                  <div className="flex items-center justify-between">
                    <span className="text-[10px] font-semibold uppercase tracking-[.13em] text-slate-500">Page views</span>
                    <Eye className="h-4 w-4 text-blue-400" />
                  </div>
                  <div className="mt-3 text-2xl font-semibold tracking-tight text-white">{fmt(data.pageviews)}</div>
                  <p className="mt-1 text-[10px] text-slate-500">{fmt(data.sessions)} browsing sessions</p>
                </div>
                <div className="traffic-stat-card">
                  <div className="flex items-center justify-between">
                    <span className="text-[10px] font-semibold uppercase tracking-[.13em] text-slate-500">Active now</span>
                    <UserRoundCheck className="h-4 w-4 text-blue-400" />
                  </div>
                  <div className="mt-3 text-2xl font-semibold tracking-tight text-white">{fmt(data.activeVisitors)}</div>
                  <p className="mt-1 text-[10px] text-slate-500">Seen in the last 5 minutes</p>
                </div>
                <div className="traffic-stat-card">
                  <div className="flex items-center justify-between">
                    <span className="text-[10px] font-semibold uppercase tracking-[.13em] text-slate-500">CTA clicks</span>
                    <MousePointerClick className="h-4 w-4 text-blue-400" />
                  </div>
                  <div className="mt-3 text-2xl font-semibold tracking-tight text-white">{fmt(data.ctaClicks)}</div>
                  <p className="mt-1 text-[10px] text-slate-500">Tracked primary actions</p>
                </div>
                <div className="traffic-stat-card">
                  <div className="flex items-center justify-between">
                    <span className="text-[10px] font-semibold uppercase tracking-[.13em] text-slate-500">Workspace views</span>
                    <ArrowUpRight className="h-4 w-4 text-blue-400" />
                  </div>
                  <div className="mt-3 text-2xl font-semibold tracking-tight text-white">{fmt(data.workspaceViews)}</div>
                  <p className="mt-1 text-[10px] text-slate-500">Visits to the sign-in screen</p>
                </div>
              </div>

              <div className="mt-5 grid gap-4 lg:grid-cols-3">
                <div className="traffic-list-panel">
                  <div className="mb-3 flex items-center gap-2">
                    <Globe2 className="h-4 w-4 text-blue-400" />
                    <h3 className="text-[12px] font-semibold text-white">Referral sources</h3>
                  </div>
                  {data.referrers?.length ? data.referrers.map((row) => (
                    <div key={row.name} className="traffic-list-row">
                      <span className="min-w-0 flex-1 truncate text-[11px] text-slate-300">{row.name}</span>
                      <span className="text-[10px] tabular-nums text-slate-500">{fmt(row.visitors)} visitors</span>
                      <span className="w-14 text-right text-[10px] tabular-nums text-slate-500">{fmt(row.pageviews)} views</span>
                    </div>
                  )) : <p className="text-[11px] text-slate-500">No external referrals recorded yet.</p>}
                </div>

                <div className="traffic-list-panel">
                  <div className="mb-3 flex items-center gap-2">
                    <Activity className="h-4 w-4 text-blue-400" />
                    <h3 className="text-[12px] font-semibold text-white">Most visited pages</h3>
                  </div>
                  {data.pages?.length ? data.pages.map((row) => (
                    <div key={row.name} className="traffic-list-row">
                      <span className="min-w-0 flex-1 truncate text-[11px] text-slate-300">{row.name === "/" ? "Homepage" : row.name}</span>
                      <span className="text-[10px] tabular-nums text-slate-500">{fmt(row.visitors)} visitors</span>
                      <span className="w-14 text-right text-[10px] tabular-nums text-slate-500">{fmt(row.pageviews)} views</span>
                    </div>
                  )) : <p className="text-[11px] text-slate-500">No page views recorded yet.</p>}
                </div>

                <div className="traffic-list-panel">
                  <div className="mb-3 flex items-center gap-2">
                    <MousePointerClick className="h-4 w-4 text-blue-400" />
                    <h3 className="text-[12px] font-semibold text-white">Top CTA interactions</h3>
                  </div>
                  {data.events?.length ? data.events.map((row) => (
                    <div key={row.name} className="traffic-list-row">
                      <span className="min-w-0 flex-1 truncate text-[11px] text-slate-300">{eventLabels[row.name] || row.name}</span>
                      <span className="text-[10px] tabular-nums text-slate-500">{fmt(row.visitors)} visitors</span>
                      <span className="w-14 text-right text-[10px] tabular-nums text-slate-500">{fmt(row.clicks)} clicks</span>
                    </div>
                  )) : <p className="text-[11px] text-slate-500">No CTA interactions recorded yet.</p>}
                </div>
              </div>

              <p className="mt-4 text-[9px] leading-5 text-slate-500">
                First-party ANERP analytics. Visitor and session identifiers are stored only as keyed hashes. IP addresses and full referrer URLs are not stored; Do Not Track and Global Privacy Control are respected.
              </p>
            </>
          ) : (
            <div className="traffic-empty-state mt-7 flex items-start gap-3 rounded-2xl border p-5">
              <Activity className="mt-0.5 h-5 w-5 shrink-0 text-blue-400" />
              <div>
                <p className="text-[13px] font-semibold text-white">
                  {loading ? "Loading website activity…" : "Traffic data is temporarily unavailable"}
                </p>
                <p className="mt-1 max-w-[700px] text-[11px] leading-6 text-slate-400">
                  The overview uses anonymous, first-party events recorded by ANERP. It will not substitute sample values when tracking is unavailable.
                </p>
              </div>
            </div>
          )}
        </div>
      </div>
    </section>
  );
}
