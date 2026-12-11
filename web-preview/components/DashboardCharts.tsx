import { ArrowDownRight, ArrowUpRight, CircleDollarSign } from "lucide-react";
import type { RevenuePoint } from "@/lib/dashboard-data";
import { formatCurrency } from "@/lib/format";

const money = (value: number) => formatCurrency(value);

export function RevenueChart({ points }: { points: RevenuePoint[] }) {
  const max = Math.max(1, ...points.map((p) => p.amount));
  return (
    <div className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-6">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div><p className="text-sm font-semibold text-slate-900">Revenue overview</p><p className="mt-1 text-xs text-slate-500">Posted customer invoices · last six months</p></div>
        <div className="rounded-lg bg-blue-50 px-2.5 py-1.5 text-[10px] font-semibold text-blue-700">PGK · LIVE</div>
      </div>
      <div className="mt-7 flex h-[210px] items-end gap-2 sm:gap-4">
        {points.map((point) => {
          const height = Math.max(8, (point.amount / max) * 155);
          const isCurrent = point.month === new Date().toLocaleString("en-US", { month: "short" });
          return <div key={point.month} className="flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-2">
            <div className="flex w-full items-end rounded-t-lg bg-slate-100" style={{ height: 155 }}>
              <div className={`w-full rounded-t-lg ${isCurrent ? "bg-blue-600" : "bg-blue-300"}`} style={{ height }} />
            </div>
            <span className={`text-[10px] font-medium ${isCurrent ? "text-blue-700" : "text-slate-400"}`}>{point.month}</span>
          </div>;
        })}
      </div>
      <div className="mt-5 flex items-center justify-between border-t border-slate-100 pt-4 text-xs text-slate-500">
        <span>Source: live ERP invoice ledger</span><span>{points.length} monthly periods</span>
      </div>
    </div>
  );
}

export function MetricCard({ label, value, hint, icon: Icon, tone = "blue" }: {
  label: string; value: string; hint: string; icon: React.ComponentType<{ className?: string }>; tone?: "blue" | "violet" | "amber" | "emerald";
}) {
  const tones = {
    blue: "bg-blue-50 text-blue-600",
    violet: "bg-violet-50 text-violet-600",
    amber: "bg-amber-50 text-amber-600",
    emerald: "bg-emerald-50 text-emerald-600",
  };
  return (
    <div className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-soft">
      <div className="flex items-center justify-between gap-3">
        <span className="text-xs font-medium text-slate-500">{label}</span>
        <span className={`grid h-9 w-9 place-items-center rounded-xl ${tones[tone]}`}><Icon className="h-[18px] w-[18px]" /></span>
      </div>
      <div className="mt-4 text-[25px] font-semibold tracking-tight text-slate-900">{value}</div>
      <div className="mt-2 flex items-center gap-1.5 text-[11px] text-slate-500">{hint}</div>
    </div>
  );
}

export function ReceivablesCallout({ amount }: { amount: number }) {
  return <div className="flex items-center gap-3 rounded-2xl bg-blue-600 p-4 text-white shadow-lg shadow-blue-600/15">
    <span className="grid h-10 w-10 place-items-center rounded-xl bg-white/15"><CircleDollarSign className="h-5 w-5" /></span>
    <div className="min-w-0 flex-1"><p className="text-xs text-blue-100">Open customer balances</p><p className="mt-0.5 text-lg font-semibold">{money(amount)}</p></div>
    <div className="rounded-lg bg-white/15 px-2 py-1 text-[10px] font-semibold">AR</div>
  </div>;
}