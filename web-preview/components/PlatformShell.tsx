"use client";
import Link from "next/link";
import { signOut } from "next-auth/react";
import { usePathname } from "next/navigation";
import { Building2,ClipboardList,CreditCard,FileKey,LifeBuoy,LogOut,Settings,Users } from "lucide-react";
const nav=[
 {href:"/platform",label:"Overview",icon:Building2,admin:true},
 {href:"/platform/companies",label:"Companies",icon:Building2,admin:true},
 {href:"/platform/evaluation",label:"Evaluation access",icon:ClipboardList,admin:true},
 {href:"/platform/licenses",label:"Licences",icon:FileKey,admin:true},
 {href:"/platform/payments",label:"Payments",icon:CreditCard,admin:true},
 {href:"/platform/plans",label:"Plans & rates",icon:Settings,admin:true},
 {href:"/platform/support",label:"Support tickets",icon:LifeBuoy,admin:false},
 {href:"/platform/team",label:"Sub-admins",icon:Users,admin:true},
 {href:"/platform/settings",label:"System settings",icon:Settings,admin:true},
];
export function PlatformShell({children,roleCode}:{children:React.ReactNode;roleCode:string}){
 const path=usePathname();
 const isAdmin=roleCode==="super_admin";
 return <div className="platform-root min-h-screen bg-[#070809] text-white">
  <header className="border-b border-white/10 bg-[#0b0c0e]"><div className="mx-auto flex max-w-[1440px] items-center justify-between gap-4 px-5 py-4 sm:px-8">
   <Link href="/platform" className="flex items-center gap-3"><span className="grid h-10 w-10 place-items-center rounded-xl bg-blue-600/15 text-blue-300"><Building2 className="h-5 w-5"/></span><span><b className="block text-[13px]">ANERP Platform Console</b><small className="text-[10px] text-slate-500">{isAdmin?"Super administrator":"Support sub-admin"}</small></span></Link>
   <div className="flex shrink-0 items-center gap-2"><button onClick={()=>void signOut({callbackUrl:"/"})} className="inline-flex items-center gap-2 rounded-full border border-white/10 px-3 py-2 text-[11px] font-semibold text-slate-300"><LogOut className="h-3.5 w-3.5"/><span className="hidden sm:inline">Sign out</span></button></div>
  </div></header>
  <div className="mx-auto grid max-w-[1440px] gap-6 px-5 py-7 sm:px-8 lg:grid-cols-[220px_minmax(0,1fr)]">
   <aside className="platform-nav flex gap-2 overflow-x-auto lg:flex-col lg:overflow-visible">{nav.filter(item=>isAdmin||!item.admin).map(({href,label,icon:Icon})=><Link key={href} href={href} className={"inline-flex shrink-0 items-center gap-3 rounded-xl px-3 py-3 text-[11px] font-semibold transition "+(path===href?"bg-blue-600 text-white":"text-slate-400 hover:bg-white/[.05] hover:text-white")}><Icon className="h-4 w-4"/>{label}</Link>)}</aside>
   <main className="min-w-0">{children}</main>
  </div>
 </div>;
}
