"use client";
import { useEffect,useState } from "react";
import { ExternalLink,RefreshCw } from "lucide-react";
type Payment={id:string;company_name:string;plan_name:string;provider:string;status:string;amount:string;currency:string;reference:string|null;receipt_filename:string|null;created_at:string;notes:string|null};
export function PaymentReviewPanel(){
 const [payments,setPayments]=useState<Payment[]>([]);const [error,setError]=useState("");const [busy,setBusy]=useState("");
 async function load(){const r=await fetch("/api/platform/payments",{cache:"no-store"});const d=await r.json();if(!r.ok)throw new Error(d.error||"Payment queue unavailable.");setPayments(d.payments||[]);}
 useEffect(()=>{load().catch(e=>setError(e.message));},[]);
 async function act(p:Payment,action:string){setBusy(p.id);setError("");try{const r=await fetch("/api/platform/payments/"+p.id,{method:"PATCH",headers:{"Content-Type":"application/json"},body:JSON.stringify({action})});const d=await r.json();if(!r.ok)throw new Error(d.error||"Payment action failed.");await load();}catch(e){setError(e instanceof Error?e.message:"Payment action failed.");}finally{setBusy("");}}
 return <div className="space-y-7"><div><p className="marketing-eyebrow">Revenue operations</p><h1 className="mt-3 text-2xl font-semibold text-white">Payment verification.</h1><p className="mt-2 text-xs leading-6 text-slate-400">Review bank deposit receipts and issue or renew one company-wide subscription only after payment verification. Stripe and PayPal payments arrive via signed webhooks.</p></div>
 {error&&<p className="rounded-xl bg-rose-500/10 p-3 text-xs text-rose-200">{error}</p>}
 <div className="platform-card"><div className="flex items-center justify-between"><h2 className="text-sm font-semibold text-white">Payment queue</h2><button onClick={()=>load().catch(e=>setError(e.message))} className="rounded-full border border-white/10 p-2 text-slate-400"><RefreshCw className="h-3.5 w-3.5"/></button></div>
 <div className="mt-4 space-y-3">{payments.map(p=><article key={p.id} className="platform-list-row flex-wrap items-start">
  <div className="min-w-0 flex-1"><b>{p.company_name} · {p.plan_name}</b><p>{p.provider.replace("_"," ")} · Company-wide subscription · {new Date(p.created_at).toLocaleString("en-PG")}</p>{p.reference&&<p>Reference: {p.reference}</p>}{p.receipt_filename&&<a href={"/api/platform/payments/"+p.id+"/receipt"} target="_blank" rel="noreferrer" className="mt-2 inline-flex items-center gap-1 text-[10px] font-semibold text-blue-400">View encrypted receipt <ExternalLink className="h-3 w-3"/></a>}</div>
  <div className="text-right"><b className="text-xs text-white">{new Intl.NumberFormat("en-PG",{style:"currency",currency:p.currency.trim()}).format(Number(p.amount))}</b><span className={"mt-1 block platform-badge "+(p.status==="paid"?"active":"")}>{p.status}</span>
  {["pending","pending_review"].includes(p.status)&&p.provider==="bank_deposit"&&<div className="mt-3 flex gap-2"><button disabled={busy===p.id} onClick={()=>void act(p,"approve")} className="rounded-full bg-blue-600 px-3 py-2 text-[10px] font-semibold text-white">Approve & issue</button><button disabled={busy===p.id} onClick={()=>void act(p,"reject")} className="rounded-full border border-white/10 px-3 py-2 text-[10px] text-slate-300">Reject</button></div>}</div>
 </article>)}{!payments.length&&<p className="text-xs text-slate-500">No payment records yet.</p>}</div></div></div>;
}
