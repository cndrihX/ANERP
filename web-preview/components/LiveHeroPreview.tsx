"use client";

import { useEffect, useState } from "react";
import { Activity, Boxes, Users, Wallet } from "lucide-react";
import { formatCurrency } from "@/lib/format";

type PreviewData = {
  companyName: string; currency: string; activeEmployees: number; activeProducts: number;
  monthRevenue: number; inventoryValue: number; branches: number; revenueTrend: {month:string;amount:number}[];
};

const money = (value: number, currency: string) => formatCurrency(value, currency);

export function LiveHeroPreview() {
  const [data, setData] = useState<PreviewData | null>(null);
  useEffect(() => {
    let active = true;
    fetch("/api/public/overview", { cache: "no-store" })
      .then((response) => { if (!response.ok) throw new Error("Overview unavailable"); return response.json(); })
      .then((body) => { if (active && body.ok) setData(body.data); })
      .catch(() => { if (active) setData(null); });
    return () => { active = false; };
  }, []);

  const max = Math.max(1, ...(data?.revenueTrend.map((point) => point.amount) ?? [1]));
  const stats = [
    { label: "Revenue this month", value: data ? money(data.monthRevenue, data.currency) : null, icon: Wallet },
    { label: "Inventory valuation", value: data ? money(data.inventoryValue, data.currency) : null, icon: Boxes },
    { label: "Active team", value: data ? String(data.activeEmployees) : null, icon: Users },
  ];

  return (
    <div className="relative z-10 animate-float-in [animation-delay:120ms]">
      <div className="absolute -inset-5 rounded-[32px] bg-blue-500/10 blur-3xl" />
      <div className="relative overflow-hidden rounded-[26px] border border-white/10 bg-[#111927]/95 p-3 shadow-panel sm:p-4">
        <div className="flex items-center justify-between border-b border-white/10 px-3 pb-4 pt-2">
          <div className="flex items-center gap-2"><div className="grid h-7 w-7 place-items-center rounded-lg bg-blue-600 text-[10px] font-bold">A</div><span className="text-xs font-semibold text-white">ANERP / Live overview</span></div>
          <div className="flex items-center gap-1.5"><span className={`h-1.5 w-1.5 rounded-full ${data ? "bg-emerald-400" : "bg-amber-400"}`} /><span className="text-[10px] text-slate-400">{data ? "PostgreSQL connected" : "Connecting to database"}</span></div>
        </div>
        <div className="px-3 pt-4">
          <div className="text-[10px] text-slate-400">Company workspace</div>
          {data ? <div className="mt-1 truncate text-lg font-semibold text-white">{data.companyName}</div> : <div className="skeleton-shimmer skeleton-dark mt-2 h-6 w-56 max-w-full rounded-lg" />}
          <div className="mt-1 text-[10px] text-slate-500">{data ? `${data.branches} branches · ${data.currency} · live company data` : "Loading company data from ERP database"}</div>
        </div>
        <div className="mt-4 grid grid-cols-3 gap-2 px-2">
          {stats.map(({label,value,icon:Icon})=><div key={label} className="rounded-xl border border-white/5 bg-white/[.045] p-3"><Icon className="h-4 w-4 text-blue-300" />{value ? <div className="mt-3 truncate text-sm font-semibold text-white">{value}</div> : <div className="skeleton-shimmer skeleton-dark mt-3 h-5 w-16 rounded-md" />}<div className="mt-1 text-[9px] leading-4 text-slate-400">{label}</div></div>)}
        </div>
        <div className="mx-2 mt-3 rounded-2xl border border-white/5 bg-[#0c1421] p-4">
          <div className="flex items-center justify-between"><div><div className="text-xs font-semibold text-white">Revenue trend</div><div className="mt-1 text-[9px] text-slate-500">Posted invoice totals · last six months</div></div><Activity className="h-4 w-4 text-blue-300" /></div>
          <div className="mt-5 flex h-28 items-end gap-2">
            {data ? data.revenueTrend.map((point) => <div key={point.month} className="flex h-full min-w-0 flex-1 flex-col justify-end gap-1"><div className="flex h-[88px] items-end rounded-t-md bg-white/[.04]"><div className="w-full rounded-t-md bg-gradient-to-t from-blue-700 to-sky-300" style={{height:`${Math.max(5,(point.amount/max)*88)}px`}} /></div><div className="text-center text-[9px] text-slate-500">{point.month}</div></div>) : <div className="flex w-full items-end gap-2">{[30,52,38,66,48,76].map((v,i)=><div key={i} className="skeleton-shimmer skeleton-dark h-20 flex-1 rounded-t-md" style={{height:`${v}px`}} />)}</div>}
          </div>
        </div>
        <div className="flex items-center justify-between px-3 pb-1 pt-4 text-[9px] text-slate-500"><span>Aggregates queried from PostgreSQL</span><span>Refresh on open</span></div>
      </div>
    </div>
  );
}
