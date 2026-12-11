"use client";
import Link from "next/link";
import { useEffect,useState } from "react";
import { ArrowRight,Building2,CreditCard,FileKey,LifeBuoy,Users } from "lucide-react";

export function PlatformHome(){
 const [counts,setCounts]=useState({companies:0,licenses:0,pendingPayments:0,openTickets:0});
 useEffect(()=>{let live=true;Promise.all([
  fetch("/api/platform/companies").then(r=>r.ok?r.json():{companies:[]}),
  fetch("/api/platform/licenses").then(r=>r.ok?r.json():{licenses:[]}),
  fetch("/api/platform/payments").then(r=>r.ok?r.json():{payments:[]}),
  fetch("/api/support/tickets").then(r=>r.ok?r.json():{tickets:[]})
 ]).then(([c,l,p,t])=>{if(live)setCounts({companies:c.companies?.length||0,licenses:l.licenses?.length||0,pendingPayments:(p.payments||[]).filter((x:any)=>["pending","pending_review"].includes(x.status)).length,openTickets:(t.tickets||[]).filter((x:any)=>!["resolved","closed"].includes(x.status)).length});}).catch(()=>undefined);return()=>{live=false};},[]);
 const cards=[
  {href:"/platform/companies",label:"Companies",value:counts.companies,description:"Registered companies and their operating locations",icon:Building2},
  {href:"/platform/licenses",label:"Company subscriptions",value:counts.licenses,description:"Issue, renew, suspend and reset company activation",icon:FileKey},
  {href:"/platform/payments",label:"Pending payments",value:counts.pendingPayments,description:"Deposit receipts and confirmed checkout",icon:CreditCard},
  {href:"/platform/support",label:"Open tickets",value:counts.openTickets,description:"Assign requests and record hourly support",icon:LifeBuoy}
 ];
 return <div className="space-y-7">
  <div><p className="marketing-eyebrow">Platform control</p><h1 className="mt-3 text-2xl font-semibold tracking-tight text-white">ANERP administration.</h1><p className="mt-2 max-w-[680px] text-[12px] leading-6 text-slate-400">Control OVA subscriptions per branch, customer accounts, payment verification and technical support from the central service.</p></div>
  <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">{cards.map(({href,label,value,description,icon:Icon})=><Link key={href} href={href} className="platform-card"><div className="flex items-center justify-between"><span className="text-[10px] font-semibold uppercase tracking-[.14em] text-slate-500">{label}</span><Icon className="h-4 w-4 text-blue-400"/></div><strong className="mt-4 block text-3xl font-semibold text-white">{value.toLocaleString()}</strong><p className="mt-2 text-[10px] text-slate-500">{description}</p><span className="mt-4 inline-flex items-center gap-1 text-[10px] font-semibold text-blue-400">Open <ArrowRight className="h-3 w-3"/></span></Link>)}</div>
  <div className="platform-note"><h2 className="text-[13px] font-semibold text-white">Licence policy</h2><p className="mt-2 text-[11px] leading-6 text-slate-400">Each company branch must have its own active licence. The OVA must activate online before server preconfiguration. Expired, suspended or revoked licences lock operational modules on that appliance. Renewal reactivates the same branch licence after payment verification.</p></div>
 </div>;
}
