import Link from "next/link";
import { redirect } from "next/navigation";
import { auth } from "@/auth";
import { DashboardShell } from "@/components/DashboardShell";
import { MetricCard, ReceivablesCallout, RevenueChart } from "@/components/DashboardCharts";
import { getDashboardData } from "@/lib/dashboard-data";
import { canViewSensitiveDemoData } from "@/lib/access-control";
import { formatCurrency } from "@/lib/format";
import { Activity, ArrowUpRight, Boxes, ClipboardList, FileClock, PackageCheck, Users, Wallet, LockKeyhole, ShieldCheck } from "lucide-react";

const money = (value: number) => formatCurrency(value);

export const dynamic = "force-dynamic";
export const preferredRegion = "syd1";
export const metadata = { title: "Business overview" };

export default async function DashboardPage() {
  const session = await auth();
  if (!session?.user?.companyId) redirect("/signin");
  const roleCode = session.user.roleCode || "viewer";
  const canViewSensitive = canViewSensitiveDemoData(roleCode);
  const data = await getDashboardData(session.user.companyId, roleCode);
  const { metrics } = data;
  const shortDate = new Intl.DateTimeFormat("en-PG", { dateStyle: "medium" }).format(new Date());

  const operationalStats = [
    { label: "Product catalogue", value: metrics.activeProducts, icon: Boxes },
    { label: "Open purchase orders", value: metrics.openPurchaseOrders, icon: ClipboardList },
    { label: "Items at reorder point", value: metrics.lowStockItems, icon: PackageCheck },
    { label: "Operating branches", value: metrics.branches, icon: Activity },
    { label: "Active employees", value: metrics.activeEmployees, icon: Users },
  ];

  return (
    <DashboardShell companyName={data.company.name} userName={session.user.name || session.user.email || "Demo user"} roleCode={roleCode}>
      <div className="mb-7 flex flex-wrap items-end justify-between gap-4">
        <div>
          <div className="text-xs font-medium text-slate-400">Company workspace / Overview</div>
          <h1 className="mt-2 text-2xl font-semibold tracking-tight text-slate-900 sm:text-[28px]">Good morning, {session.user.name?.split(" ")[0] || "there"}</h1>
          <p className="mt-1 text-sm text-slate-500">Here’s what’s happening across your synthetic company workspace.</p>
        </div>
        <div className="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-medium text-slate-600"><FileClock className="h-4 w-4 text-slate-400" /> {shortDate}</div>
      </div>

      <div className="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-blue-100 bg-blue-50/80 px-4 py-3">
        <div className="flex items-center gap-2.5">
          <span className="grid h-7 w-7 place-items-center rounded-lg bg-blue-100 text-blue-700"><LockKeyhole className="h-4 w-4" /></span>
          <div>
            <div className="text-xs font-semibold text-blue-900">Read-only demonstration workspace</div>
            <div className="mt-0.5 text-[10px] text-blue-700">
              {canViewSensitive
                ? "All demo modules and their synthetic summary fields are available. No live company data or write operations are exposed."
                : "All demo modules are available. Financial values, payroll figures, employee names and private HR details are hidden for this role."}
            </div>
          </div>
        </div>
        <span className="rounded-full bg-white px-3 py-1 text-[10px] font-semibold text-blue-700">{session.user.roleLabel.toUpperCase()}</span>
      </div>

      {canViewSensitive ? (
        <>
          <section className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <MetricCard label="Revenue this month" value={money(metrics.monthRevenue ?? 0)} hint="Posted invoices · current month" icon={Wallet} tone="blue" />
            <MetricCard label="Open receivables" value={money(metrics.openReceivables ?? 0)} hint="Unpaid customer invoice balances" icon={ArrowUpRight} tone="violet" />
            <MetricCard label="Open payables" value={money(metrics.openPayables ?? 0)} hint="Unpaid supplier bills" icon={Wallet} tone="amber" />
            <MetricCard label="Inventory valuation" value={money(metrics.inventoryValue ?? 0)} hint="On-hand stock × average cost" icon={Boxes} tone="emerald" />
          </section>
          <section className="mt-5 grid gap-5 xl:grid-cols-[1.35fr_.65fr]">
            <RevenueChart points={data.revenue} />
            <div className="space-y-4">
              <ReceivablesCallout amount={metrics.openReceivables ?? 0} />
              <OperationsSnapshot items={operationalStats} />
            </div>
          </section>
        </>
      ) : (
        <section className="grid gap-5 xl:grid-cols-[1.2fr_.8fr]">
          <div className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:p-6">
            <div className="flex items-center gap-2"><ShieldCheck className="h-5 w-5 text-blue-600" /><h2 className="text-sm font-semibold text-slate-900">Operational overview</h2></div>
            <p className="mt-1 text-xs text-slate-500">Company activity and operating counts available to this test role.</p>
            <div className="mt-5 grid gap-3 sm:grid-cols-2">
              {operationalStats.map(({ label, value, icon: Icon }) => (
                <div key={label} className="flex items-center gap-3 rounded-xl bg-slate-50 p-3">
                  <span className="grid h-9 w-9 place-items-center rounded-xl bg-white text-slate-500"><Icon className="h-4 w-4" /></span>
                  <span className="min-w-0 flex-1 text-xs font-medium text-slate-600">{label}</span>
                  <span className="text-sm font-semibold text-slate-900">{value.toLocaleString()}</span>
                </div>
              ))}
            </div>
          </div>
          <div className="rounded-2xl border border-blue-100 bg-blue-50/70 p-5 sm:p-6">
            <div className="flex items-center gap-2 text-blue-900"><LockKeyhole className="h-4 w-4" /><h2 className="text-sm font-semibold">Sensitive details are hidden</h2></div>
            <p className="mt-3 text-xs leading-6 text-blue-800">You can browse Sales, Inventory, Procurement, Finance, People & Payroll, Customers, Suppliers, Warehouses and Reports. Monetary totals, unit costs, stock valuation, payroll amounts and employee names are not returned to this employee view.</p>
            <p className="mt-3 text-[11px] leading-5 text-blue-700">This is a read-only demonstration role. Live ERP permissions and employee access remain controlled separately by the Laravel application.</p>
            <Link href="/dashboard/access" className="mt-4 inline-flex items-center gap-1 text-xs font-semibold text-blue-700 hover:text-blue-900">View module access <ArrowUpRight className="h-3 w-3" /></Link>
          </div>
        </section>
      )}

      <section className="mt-5 grid gap-5 xl:grid-cols-[1.2fr_.8fr]">
        <div className="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
          <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <div>
              <h2 className="text-sm font-semibold text-slate-900">Recent customer invoices</h2>
              <p className="mt-1 text-[11px] text-slate-500">{canViewSensitive ? "Latest posted synthetic documents with account balances" : "Latest posted synthetic document references · amounts hidden"}</p>
            </div>
            <span className="rounded-lg bg-slate-50 px-2.5 py-1.5 text-[10px] font-semibold text-slate-500">DEMO LEDGER</span>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full min-w-[500px] text-left text-xs">
              <thead className="bg-slate-50/70 text-[10px] uppercase tracking-[.12em] text-slate-400">
                <tr>
                  <th className="px-5 py-3 font-semibold">Invoice</th>
                  <th className="px-4 py-3 font-semibold">Customer</th>
                  <th className="px-4 py-3 font-semibold">Date</th>
                  {canViewSensitive && <th className="px-4 py-3 text-right font-semibold">Balance</th>}
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {data.invoices.map((invoice) => (
                  <tr key={invoice.number} className="hover:bg-slate-50/60">
                    <td className="px-5 py-3.5 font-semibold text-blue-700">{invoice.number}</td>
                    <td className="max-w-[180px] truncate px-4 py-3.5 text-slate-600">{invoice.customer}</td>
                    <td className="px-4 py-3.5 text-slate-500">{invoice.date}</td>
                    {canViewSensitive && <td className="px-4 py-3.5 text-right font-semibold text-slate-800">{money(invoice.balance ?? 0)}</td>}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>

        <div className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
          <div className="flex items-center justify-between"><div><h2 className="text-sm font-semibold text-slate-900">Activity</h2><p className="mt-1 text-[11px] text-slate-500">Latest company events</p></div><Activity className="h-4 w-4 text-slate-400" /></div>
          <div className="mt-5 space-y-4">
            {data.activity.map((item) => (
              <div key={item.id} className="flex gap-3">
                <span className="mt-0.5 grid h-8 w-8 shrink-0 place-items-center rounded-xl bg-blue-50 text-blue-600"><Activity className="h-4 w-4" /></span>
                <div className="min-w-0 flex-1">
                  <div className="text-xs font-semibold text-slate-800">{item.title}</div>
                  <div className="mt-1 truncate text-[10px] text-slate-500">{item.detail || item.branchName || "Company activity"}</div>
                  <div className="mt-1 text-[10px] text-slate-400">{new Intl.DateTimeFormat("en-PG", { month: "short", day: "numeric", hour: "2-digit", minute: "2-digit" }).format(new Date(item.occurredAt))}</div>
                </div>
              </div>
            ))}
          </div>
        </div>
      </section>

      <div className="mt-7 flex flex-wrap items-center justify-between gap-2 text-[10px] text-slate-400">
        <span>Workspace: {data.company.name} · PGK · Papua New Guinea</span>
        <Link href="/dashboard/access" className="font-semibold text-blue-600 hover:text-blue-800">View demo access policy <ArrowUpRight className="inline h-3 w-3" /></Link>
      </div>
    </DashboardShell>
  );
}

function OperationsSnapshot({ items }: { items: { label: string; value: number; icon: React.ComponentType<{ className?: string }> }[] }) {
  return (
    <div className="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
      <p className="text-sm font-semibold text-slate-900">Operations snapshot</p><p className="mt-1 text-xs text-slate-500">Live counts from the synthetic company dataset</p>
      <div className="mt-5 space-y-4">
        {items.map(({ label, value, icon: Icon }) => (
          <div key={label} className="flex items-center gap-3">
            <span className="grid h-9 w-9 place-items-center rounded-xl bg-slate-50 text-slate-500"><Icon className="h-4 w-4" /></span>
            <span className="flex-1 text-xs font-medium text-slate-600">{label}</span>
            <span className="text-sm font-semibold text-slate-900">{value.toLocaleString()}</span>
          </div>
        ))}
      </div>
    </div>
  );
}
