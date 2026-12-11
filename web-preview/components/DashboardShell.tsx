"use client";

import { useState } from "react";
import Link from "next/link";
import Image from "next/image";
import { usePathname } from "next/navigation";
import {
  Activity, Boxes, Building2, ChevronDown, CircleHelp, ClipboardList, LogOut,
  FileBarChart2, LayoutDashboard, Menu, PackageSearch, ShoppingCart, Store, Users,
  Wallet, Warehouse, X, LockKeyhole,
} from "lucide-react";
import { signOut } from "next-auth/react";
import { DEMO_MODULES, getDemoRoleLabel, getDemoModuleAccess, canViewSensitiveDemoData } from "@/lib/access-control";

const iconByKey = {
  sales: ShoppingCart,
  inventory: Boxes,
  procurement: PackageSearch,
  finance: Wallet,
  people: Users,
  customers: Store,
  suppliers: ClipboardList,
  warehouses: Warehouse,
  reports: FileBarChart2,
} as const;

export function DashboardShell({ companyName, userName, roleCode, children }: {
  companyName: string;
  userName: string;
  roleCode: string;
  children: React.ReactNode;
}) {
  const pathname = usePathname();
  const [mobileOpen, setMobileOpen] = useState(false);
  const [accountOpen, setAccountOpen] = useState(false);
  const allowed = getDemoModuleAccess(roleCode);
  const roleLabel = getDemoRoleLabel(roleCode);
  const canViewSensitive = canViewSensitiveDemoData(roleCode);
  const currentLabel = pathname === "/dashboard"
    ? "Overview"
    : pathname === "/dashboard/access"
      ? "Demo access"
      : DEMO_MODULES.find((item) => item.href === pathname)?.label ?? "Workspace";

  const sidebar = (
    <div className="flex h-full flex-col">
      <div className="flex h-[72px] items-center gap-3 border-b border-slate-100 px-5">
        <Image src="/anerplogo.svg" alt="ANERP" width={36} height={36} priority className="h-9 w-9 shrink-0 object-contain" />
        <div className="min-w-0">
          <div className="font-semibold tracking-tight text-slate-900">ANERP</div>
          <div className="truncate text-[10px] font-medium uppercase tracking-[.15em] text-slate-400">Business platform</div>
        </div>
        <button aria-label="Close navigation" onClick={() => setMobileOpen(false)} className="ml-auto rounded-lg p-2 text-slate-400 hover:bg-slate-100 lg:hidden"><X className="h-4 w-4" /></button>
      </div>
      <div className="px-4 pt-5">
        <div className="rounded-xl bg-slate-50 p-3">
          <div className="text-[10px] font-semibold uppercase tracking-[.14em] text-slate-400">Workspace</div>
          <div className="mt-1 truncate text-sm font-semibold text-slate-800">{companyName}</div>
          <div className="mt-1 flex items-center gap-1.5 text-[11px] text-emerald-600"><span className="h-1.5 w-1.5 rounded-full bg-emerald-500" /> Synthetic demo company</div>
        </div>
      </div>
      <nav className="soft-scrollbar mt-6 flex-1 space-y-1 overflow-y-auto px-3">
        <div className="px-3 pb-2 text-[10px] font-semibold uppercase tracking-[.18em] text-slate-400">Workspace</div>
        <Link href="/dashboard" onClick={() => setMobileOpen(false)}
          className={`flex items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-medium transition ${pathname === "/dashboard" ? "bg-blue-50 text-blue-700" : "text-slate-600 hover:bg-slate-50"}`}>
          <LayoutDashboard className={`h-[17px] w-[17px] ${pathname === "/dashboard" ? "text-blue-600" : "text-slate-400"}`} />
          Overview
        </Link>
        <div className="px-3 pb-2 pt-5 text-[10px] font-semibold uppercase tracking-[.18em] text-slate-400">Modules</div>
        {DEMO_MODULES.filter((item) => allowed.includes(item.key)).map((item) => {
          const Icon = iconByKey[item.key];
          const active = pathname === item.href;
          return (
            <Link key={item.key} href={item.href} onClick={() => setMobileOpen(false)}
              className={`flex items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-medium transition ${active ? "bg-blue-50 text-blue-700" : "text-slate-600 hover:bg-slate-50 hover:text-slate-900"}`}>
              <Icon className={`h-[17px] w-[17px] ${active ? "text-blue-600" : "text-slate-400"}`} />
              <span className="min-w-0 flex-1 truncate">{item.label}</span>
            </Link>
          );
        })}
        <div className="px-3 pb-2 pt-6 text-[10px] font-semibold uppercase tracking-[.18em] text-slate-400">Account</div>
        <Link href="/dashboard/access" onClick={() => setMobileOpen(false)}
          className={`flex items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-medium transition ${pathname === "/dashboard/access" ? "bg-blue-50 text-blue-700" : "text-slate-600 hover:bg-slate-50"}`}>
          <LockKeyhole className="h-[17px] w-[17px] text-slate-400" /> Demo access & permissions
        </Link>
        <Link href="/" className="flex items-center gap-3 rounded-xl px-3 py-2.5 text-[13px] font-medium text-slate-600 hover:bg-slate-50">
          <CircleHelp className="h-[17px] w-[17px] text-slate-400" /> Public homepage
        </Link>
      </nav>
      <div className="border-t border-slate-100 p-4">
        <div className="flex items-center gap-3 rounded-xl px-2 py-2">
          <div className="dashboard-avatar grid h-9 w-9 shrink-0 place-items-center rounded-full bg-blue-100 text-xs font-bold text-blue-700">{userName.split(" ").map((n) => n[0]).slice(0,2).join("").toUpperCase()}</div>
          <div className="min-w-0 flex-1"><div className="truncate text-xs font-semibold text-slate-800">{userName}</div><div className="text-[10px] text-slate-400">{roleLabel} · Read only · {canViewSensitive ? "Full demo fields" : "Limited fields"}</div></div>
          <button type="button" onClick={() => void signOut({ callbackUrl: "/" })} title="Sign out" className="inline-flex shrink-0 items-center gap-2 rounded-lg px-3 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900">
            <LogOut className="h-4 w-4" />
            <span>Sign out</span>
          </button>
        </div>
      </div>
    </div>
  );

  return (
    <div id="dashboard-shell" className="dashboard-root min-h-screen bg-[#f5f7fb]">
      <aside className="fixed inset-y-0 left-0 z-30 hidden w-[258px] border-r border-slate-200/80 bg-white lg:block">{sidebar}</aside>
      {mobileOpen && <div className="fixed inset-0 z-40 lg:hidden"><button aria-label="Close menu" className="absolute inset-0 bg-slate-950/35" onClick={() => setMobileOpen(false)} /><aside className="absolute inset-y-0 left-0 w-[290px] bg-white shadow-2xl">{sidebar}</aside></div>}
      <div className="lg:pl-[258px]">
        <header className="sticky top-0 z-20 flex h-[68px] items-center justify-between border-b border-slate-200/80 bg-white/90 px-4 backdrop-blur-xl sm:px-7">
          <div className="flex min-w-0 items-center gap-3">
            <button aria-label="Open navigation" data-toolbar-control onClick={() => setMobileOpen(true)} className="rounded-xl p-2 text-slate-500 !shadow-none hover:bg-slate-100 hover:!shadow-none active:!shadow-none focus:!shadow-none focus-visible:!shadow-none focus-visible:ring-0 lg:hidden"><Menu className="h-5 w-5" /></button>
            <div className="flex items-center gap-2 lg:hidden">
              <Image src="/anerplogo.svg" alt="ANERP" width={26} height={26} priority className="h-[26px] w-[26px] shrink-0 object-contain" />
              <span className="text-xs font-semibold tracking-tight text-slate-800">ANERP</span>
              <span className="h-4 w-px bg-slate-200" />
              <span className="truncate text-xs font-semibold text-slate-700">{currentLabel}</span>
            </div>
            <div className="hidden items-center gap-2 text-xs text-slate-400 sm:flex"><Building2 className="h-4 w-4" /> Company workspace <span>/</span> <span className="truncate font-medium text-slate-700">{currentLabel}</span></div>
          </div>
          <div className="flex shrink-0 items-center gap-2 sm:gap-4">
            
            <div className="hidden items-center gap-2 rounded-full bg-blue-50 px-3 py-1.5 text-[11px] font-semibold text-blue-700 sm:flex"><LockKeyhole className="h-3.5 w-3.5" /> View only demo</div>
            <div className="h-8 w-px bg-slate-200" />
            <div className="relative">
              <button
                type="button"
                aria-label="Open account menu" data-toolbar-control
                aria-haspopup="menu"
                aria-expanded={accountOpen}
                onClick={() => setAccountOpen((open) => !open)}
                className="flex items-center gap-2 rounded-full p-1.5 text-left !shadow-none transition hover:bg-slate-100 hover:!shadow-none active:!shadow-none focus:outline-none focus:!shadow-none focus-visible:!shadow-none focus-visible:ring-0"
              >
                <div className="dashboard-avatar grid h-9 w-9 shrink-0 place-items-center rounded-full bg-blue-100 text-[11px] font-bold text-blue-700">{userName.split(" ").map((n) => n[0]).slice(0,2).join("").toUpperCase()}</div>
                <span className="hidden max-w-[140px] truncate text-xs font-semibold text-slate-700 sm:block">{userName}</span>
                <ChevronDown className={`h-3.5 w-3.5 text-slate-400 transition-transform ${accountOpen ? "rotate-180" : ""}`} />
              </button>
              {accountOpen && (
                <div role="menu" aria-label="Account options" className="absolute right-0 top-full z-[80] mt-2 w-60 overflow-hidden rounded-xl border border-slate-200 bg-white p-2 shadow-xl">
                  <div className="border-b border-slate-100 px-3 py-2.5">
                    <div className="truncate text-sm font-semibold text-slate-800">{userName}</div>
                    <div className="mt-0.5 text-xs text-slate-500">{roleLabel} · Read only · {canViewSensitive ? "Full demo fields" : "Sensitive fields hidden"}</div>
                  </div>
                  <button
                    type="button"
                    role="menuitem"
                    onClick={() => void signOut({ callbackUrl: "/" })}
                    className="mt-2 flex w-full items-center gap-2 rounded-lg px-3 py-2.5 text-left text-sm font-semibold text-red-600 transition hover:bg-slate-50"
                  >
                    <LogOut className="h-4 w-4" />
                    Sign out
                  </button>
                </div>
              )}
            </div>
          </div>
        </header>
        <main className="mx-auto max-w-[1500px] px-4 py-6 sm:px-7 sm:py-8">{children}</main>
      </div>
    </div>
  );
}
