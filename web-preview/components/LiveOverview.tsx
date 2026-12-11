"use client";

import { useEffect, useState } from "react";
import { Activity, Boxes, Building2, CircleDollarSign, Package, ShoppingCart, Users, Wallet } from "lucide-react";
import { formatCurrency } from "@/lib/format";

type Overview = {
  companyName: string; currency: string; branches: number; activeEmployees: number;
  activeProducts: number; monthRevenue: number; openReceivables: number; openPayables: number;
  inventoryValue: number; openPurchaseOrders: number; customerCount: number; supplierCount: number;
  warehouseCount: number; salesOrderCount: number; invoiceCount: number;
  branchesPreview: { name: string; province: string | null; people: number; stockValue: number }[];
  recentActivity: { id: string; title: string; detail: string | null; occurredAt: string; branch: string | null }[];
  recentInvoices: { number: string; customer: string; date: string; total: number; balance: number }[];
};

const money = (value: number, currency = "PGK") => formatCurrency(value, currency);

function SkeletonCard() {
  return <div className="rounded-2xl border border-white/10 bg-white/[.065] p-5">
    <div className="skeleton-shimmer skeleton-dark h-3 w-28 rounded-full" />
    <div className="skeleton-shimmer skeleton-dark mt-5 h-8 w-36 rounded-lg" />
    <div className="skeleton-shimmer skeleton-dark mt-3 h-3 w-24 rounded-full" />
  </div>;
}

export function LiveOverview() {
  const [data, setData] = useState<Overview | null>(null);
  const [unavailable, setUnavailable] = useState(false);

  useEffect(() => {
    let mounted = true;
    let timer: ReturnType<typeof setInterval> | undefined;
    const refresh = async () => {
      try {
        const response = await fetch("/api/public/overview", { cache: "no-store" });
        if (!response.ok) throw new Error("Live data is unavailable");
        const body = await response.json();
        if (mounted && body.ok) { setData(body.data); setUnavailable(false); }
        else if (mounted) setUnavailable(true);
      } catch {
        if (mounted) setUnavailable(true);
      }
    };
    void refresh();
    timer = setInterval(() => void refresh(), 60_000);
    return () => { mounted = false; if (timer) clearInterval(timer); };
  }, []);

  const cards = data ? [
    { label: "Revenue this month", value: money(data.monthRevenue, data.currency), icon: Wallet },
    { label: "Open receivables", value: money(data.openReceivables, data.currency), icon: CircleDollarSign },
    { label: "Open payables", value: money(data.openPayables, data.currency), icon: Activity },
    { label: "Inventory valuation", value: money(data.inventoryValue, data.currency), icon: Boxes },
    { label: "Active employees", value: data.activeEmployees.toLocaleString(), icon: Users },
    { label: "Products in catalogue", value: data.activeProducts.toLocaleString(), icon: Package },
    { label: "Operating branches", value: data.branches.toLocaleString(), icon: Building2 },
    { label: "Open purchase orders", value: data.openPurchaseOrders.toLocaleString(), icon: ShoppingCart },
  ] : [];

  return (
    <section className="relative z-10 mx-auto mt-12 max-w-6xl px-5 pb-8 sm:px-8 sm:mt-16">
      <div className="mb-4 flex flex-wrap items-end justify-between gap-3 text-white">
        <div>
          <p className="text-xs font-semibold uppercase tracking-[.22em] text-blue-300">Live demo workspace</p>
          <h2 className="mt-2 text-xl font-semibold tracking-tight sm:text-2xl">{data?.companyName ?? "Loading company overview"}</h2>
        </div>
        <div className="flex items-center gap-2 text-xs text-slate-400">
          <span className={`h-2 w-2 rounded-full ${data && !unavailable ? "bg-emerald-400" : "bg-amber-400"}`} />
          {unavailable ? "Live metrics temporarily unavailable" : data ? "PostgreSQL connected · refreshing every minute" : "Connecting to live company records…"}
        </div>
      </div>

      <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {!data && !unavailable && Array.from({length:8}).map((_,i)=><SkeletonCard key={i}/>)}
        {data && cards.map(({ label, value, icon: Icon }) => (
          <div key={label} className="rounded-2xl border border-white/10 bg-white/[.065] p-5 backdrop-blur-xl">
            <div className="flex items-center justify-between text-sm text-slate-300"><span>{label}</span><Icon className="h-4 w-4 text-blue-300" /></div>
            <div className="mt-5 text-2xl font-semibold tracking-tight text-white">{value}</div>
            <div className="mt-2 text-[11px] text-slate-400">Fetched from the demo ERP database</div>
          </div>
        ))}
        {unavailable && <div className="rounded-2xl border border-amber-200/20 bg-amber-300/10 p-5 text-sm text-amber-100">Live demo data is unavailable. No sample figures are substituted.</div>}
      </div>

      {data && <div className="mt-5 grid gap-4 lg:grid-cols-[.9fr_1.1fr]">
        <div className="rounded-2xl border border-white/10 bg-white/[.055] p-5">
          <div className="text-sm font-semibold text-white">Branch snapshot</div>
          <div className="mt-1 text-[11px] text-slate-400">People and stock value by location</div>
          <div className="mt-4 space-y-3">
            {data.branchesPreview.map((branch)=><div key={branch.name} className="flex items-center gap-3 border-b border-white/5 pb-3 last:border-0 last:pb-0">
              <div className="grid h-9 w-9 place-items-center rounded-xl bg-blue-400/10 text-blue-200"><Building2 className="h-4 w-4"/></div>
              <div className="min-w-0 flex-1"><div className="truncate text-xs font-semibold text-white">{branch.name}</div><div className="text-[10px] text-slate-400">{branch.province || "Papua New Guinea"} · {branch.people} staff</div></div>
              <div className="text-right text-xs font-semibold text-slate-200">{money(branch.stockValue,data.currency)}</div>
            </div>)}
          </div>
        </div>
        <div className="rounded-2xl border border-white/10 bg-white/[.055] p-5">
          <div className="text-sm font-semibold text-white">Recent business activity</div>
          <div className="mt-1 text-[11px] text-slate-400">Latest sample events from the ERP activity log</div>
          <div className="mt-4 space-y-3">
            {data.recentActivity.map((item)=><div key={item.id} className="flex gap-3">
              <span className="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-xl bg-sky-400/10 text-sky-200"><Activity className="h-4 w-4"/></span>
              <div className="min-w-0 flex-1"><div className="text-xs font-semibold text-white">{item.title}</div><div className="mt-1 truncate text-[10px] text-slate-400">{item.detail || item.branch || "Company activity"}{item.branch ? ` · ${item.branch}` : ""}</div></div>
              <time className="shrink-0 text-[10px] text-slate-500">{new Date(item.occurredAt).toLocaleDateString("en-PG",{month:"short",day:"numeric"})}</time>
            </div>)}
          </div>
        </div>
      </div>}

      {data && <div className="mt-4 overflow-hidden rounded-2xl border border-white/10 bg-white/[.055]">
        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-white/10 px-5 py-4">
          <div><div className="text-sm font-semibold text-white">Recent customer invoices</div><div className="mt-1 text-[11px] text-slate-400">Latest documents from the demo sales ledger</div></div>
          <div className="text-[10px] text-slate-400">{data.invoiceCount} invoices · {data.salesOrderCount} sales orders</div>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full min-w-[560px] text-left text-xs">
            <thead className="text-[10px] uppercase tracking-[.12em] text-slate-500"><tr><th className="px-5 py-3">Invoice</th><th className="px-4 py-3">Customer</th><th className="px-4 py-3">Date</th><th className="px-5 py-3 text-right">Balance</th></tr></thead>
            <tbody className="divide-y divide-white/5">{data.recentInvoices.map((invoice)=><tr key={invoice.number}><td className="px-5 py-3 font-semibold text-blue-200">{invoice.number}</td><td className="px-4 py-3 text-slate-300">{invoice.customer}</td><td className="px-4 py-3 text-slate-400">{invoice.date}</td><td className="px-5 py-3 text-right font-semibold text-white">{money(invoice.balance,data.currency)}</td></tr>)}</tbody>
          </table>
        </div>
      </div>}
    </section>
  );
}
