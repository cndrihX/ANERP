import { LockKeyhole, ShieldCheck } from "lucide-react";
import type { DemoModuleData, DemoModuleTable } from "@/lib/dashboard-data";
import { formatDemoCell } from "@/lib/format";
import { canViewSensitiveDemoData } from "@/lib/access-control";

function StatusPill({ value }: { value: string }) {
  const normalized = value.toLowerCase();
  const style = normalized.includes("paid") || normalized.includes("active") || normalized.includes("delivered") || normalized.includes("approved")
    ? "bg-emerald-50 text-emerald-700"
    : normalized.includes("overdue") || normalized.includes("low") || normalized.includes("draft")
      ? "bg-amber-50 text-amber-700"
      : "bg-slate-100 text-slate-600";
  return <span className={`inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-[10px] font-semibold capitalize ${style}`}>{value}</span>;
}

function DataTable({ table }: { table: DemoModuleTable }) {
  return (
    <section className="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
      <div className="border-b border-slate-100 px-5 py-4">
        <h2 className="text-sm font-semibold text-slate-900">{table.title}</h2>
        <p className="mt-1 text-[11px] text-slate-500">{table.description}</p>
      </div>
      {table.rows.length === 0 ? (
        <div className="px-5 py-10 text-center text-sm text-slate-400">No synthetic records are available in this section yet.</div>
      ) : (
        <div className="soft-scrollbar overflow-x-auto">
          <table className="w-full min-w-[640px] text-left text-xs">
            <thead className="bg-slate-50/80 text-[10px] uppercase tracking-[.12em] text-slate-400">
              <tr>{table.columns.map((column) => <th key={column.key} className={`whitespace-nowrap px-5 py-3 font-semibold ${column.align === "right" ? "text-right" : ""}`}>{column.label}</th>)}</tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {table.rows.map((row, index) => (
                <tr key={String(row.id ?? row.ref ?? index)} className="transition hover:bg-slate-50/70">
                  {table.columns.map((column) => {
                    const raw = row[column.key];
                    const value = formatDemoCell(column.key, raw);
                    const isStatus = column.key.toLowerCase().includes("status");
                    return (
                      <td key={column.key} className={`whitespace-nowrap px-5 py-3.5 ${column.align === "right" ? "text-right" : ""} ${column.emphasis ? "font-semibold text-slate-900" : "text-slate-600"}`}>
                        {isStatus ? <StatusPill value={value} /> : value}
                      </td>
                    );
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      <div className="border-t border-slate-100 px-5 py-3 text-[10px] text-slate-400">{table.rows.length} synthetic record{table.rows.length === 1 ? "" : "s"} · read only</div>
    </section>
  );
}

export function DemoModuleView({ data, roleCode }: { data: DemoModuleData; roleCode: string }) {
  const canViewSensitive = canViewSensitiveDemoData(roleCode);
  return (
    <div className="animate-float-in">
      <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
          <div className="text-xs font-medium text-slate-400">Company workspace / {data.title}</div>
          <h1 className="mt-2 text-2xl font-semibold tracking-tight text-slate-900 sm:text-[28px]">{data.title}</h1>
          <p className="mt-1 max-w-2xl text-sm text-slate-500">{data.description}</p>
        </div>
        <span className="inline-flex items-center gap-2 rounded-full border border-blue-100 bg-blue-50 px-3 py-2 text-[10px] font-semibold text-blue-700"><LockKeyhole className="h-3.5 w-3.5" /> View only demo</span>
      </div>

      <div className="mb-6 flex flex-wrap items-center gap-2 rounded-xl border border-blue-100 bg-blue-50/70 px-4 py-3 text-xs text-blue-900">
        <ShieldCheck className="h-4 w-4 shrink-0 text-blue-600" />
        <span className="font-semibold">Synthetic test records</span>
        <span className="text-blue-700">· This account cannot create, edit, approve or delete ERP records.</span>
        {!canViewSensitive && <span className="font-semibold text-blue-800">Sensitive fields are hidden for this role.</span>}
      </div>

      <section className="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        {data.stats.map((stat) => (
          <div key={stat.label} className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
            <div className="text-xs font-medium text-slate-500">{stat.label}</div>
            <div className="mt-3 text-2xl font-semibold tracking-tight text-slate-900">{stat.value}</div>
            {stat.hint && <div className="mt-2 text-[10px] text-slate-400">{stat.hint}</div>}
          </div>
        ))}
      </section>

      <div className="space-y-5">
        {data.tables.map((table) => <DataTable key={table.title} table={table} />)}
      </div>
      <div className="mt-6 text-[10px] text-slate-400">Demo workspace data is stored separately from the ANERP production ERP database.</div>
    </div>
  );
}
