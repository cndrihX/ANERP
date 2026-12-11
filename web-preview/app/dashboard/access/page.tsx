import Link from "next/link";
import { redirect } from "next/navigation";
import { auth } from "@/auth";
import { DashboardShell } from "@/components/DashboardShell";
import { DEMO_MODULES, getDemoModuleAccess, canViewSensitiveDemoData } from "@/lib/access-control";
import { Check, LockKeyhole, ShieldCheck } from "lucide-react";

export const dynamic = "force-dynamic";
export const metadata = { title: "Demo access & permissions" };

export default async function DemoAccessPage({ searchParams }: { searchParams: Promise<{ restricted?: string }> }) {
  const session = await auth();
  if (!session?.user?.companyId) redirect("/signin");
  const params = await searchParams;
  const allowed = getDemoModuleAccess(session.user.roleCode);
  const canViewSensitive = canViewSensitiveDemoData(session.user.roleCode);

  return (
    <DashboardShell companyName={session.user.companyName} userName={session.user.name || "Demo user"} roleCode={session.user.roleCode}>
      <div className="mb-7">
        <div className="text-xs font-medium text-slate-400">Company workspace / Account</div>
        <h1 className="mt-2 text-2xl font-semibold tracking-tight text-slate-900 sm:text-[28px]">Demo access & permissions</h1>
        <p className="mt-1 text-sm text-slate-500">A safe summary of this test account, not the real ERP's administration settings.</p>
      </div>
      {params.restricted === "1" && <div role="status" className="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">This route is outside the module views available to the current role. All modules are visible to the demo employee; sensitive fields remain hidden.</div>}
      <div className="grid gap-4 lg:grid-cols-2">
        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="flex items-center gap-3"><span className="grid h-10 w-10 place-items-center rounded-xl bg-blue-50 text-blue-600"><ShieldCheck className="h-5 w-5"/></span><div><div className="text-sm font-semibold text-slate-900">{session.user.roleLabel}</div><div className="mt-1 text-xs text-slate-500">{session.user.email}</div></div></div>
          <div className="mt-5 space-y-3 text-xs">
            <div className="flex justify-between gap-3"><span className="text-slate-500">Company</span><span className="text-right font-semibold text-slate-800">{session.user.companyName}</span></div>
            <div className="flex justify-between gap-3"><span className="text-slate-500">Environment</span><span className="font-semibold text-blue-700">Synthetic demo tenant</span></div>
            <div className="flex justify-between gap-3"><span className="text-slate-500">Write access</span><span className="font-semibold text-rose-600">Disabled</span></div>
            <div className="flex justify-between gap-3"><span className="text-slate-500">Admin settings</span><span className="font-semibold text-rose-600">Not exposed</span></div>
          </div>
        </section>
        <section className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="flex items-center gap-3"><span className="grid h-10 w-10 place-items-center rounded-xl bg-emerald-50 text-emerald-600"><LockKeyhole className="h-5 w-5"/></span><div><div className="text-sm font-semibold text-slate-900">Module access</div><div className="mt-1 text-xs text-slate-500">Allowed views for this test role</div></div></div>
          <div className="mt-5 space-y-2">
            <div className="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-700"><Check className="h-4 w-4 text-emerald-600"/> Overview</div>
            {DEMO_MODULES.map((module) => <div key={module.key} className={`flex items-center gap-2 rounded-lg px-3 py-2 text-xs ${allowed.includes(module.key) ? "bg-slate-50 text-slate-700" : "text-slate-400"}`}>
              {allowed.includes(module.key) ? <Check className="h-4 w-4 text-emerald-600"/> : <LockKeyhole className="h-4 w-4 text-slate-300"/>}
              <span className="flex-1">{module.label}</span><span className="text-[10px]">{allowed.includes(module.key) ? (canViewSensitive ? "View all fields" : "View · limited fields") : "Restricted"}</span>
            </div>)}
          </div>
        </section>
      </div>
      <div className="mt-5 rounded-2xl border border-blue-100 bg-blue-50/70 p-5">
        <div className="mb-3 text-xs font-semibold text-blue-950">{canViewSensitive ? "Administrator demo view" : "Employee demo view · sensitive fields hidden"}</div>
        <p className="mb-3 text-xs leading-5 text-blue-800">{canViewSensitive ? "The demo administrator can inspect every module and synthetic monetary summary." : "The employee can open every demo module, but amounts, unit costs, stock values, payroll figures, employee names and private HR details are withheld from the server response."}</p>
        <div className="text-sm font-semibold text-blue-950">Demo environment boundary</div>
        <p className="mt-2 text-xs leading-6 text-blue-800">This Vercel preview is backed by an isolated read-only PostgreSQL role and fictional test-company records. It does not authenticate against the ESXi Laravel ERP, expose the real administrator console, or write to production records. A real administrator's full live-data and write workflow requires a protected connection to the deployed Laravel ERP API; that backend is not connected to this demo preview.</p>
        <Link href="/" className="mt-4 inline-flex items-center text-xs font-semibold text-blue-700 hover:text-blue-900">Return to public homepage</Link>
      </div>
    </DashboardShell>
  );
}
