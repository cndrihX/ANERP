"use client";
import { useEffect,useMemo,useState } from "react";
import { Copy,FileKey,RefreshCw,ShieldCheck,CheckCircle2,XCircle } from "lucide-react";

type Company={id:string;display_name:string};
type Plan={code:string;name:string;duration_months:number};
type Location={code:string;name:string;location:string|null};
type License={id:string;status:string;expires_at:string;company_name:string;company_id:string;operating_locations:Location[];plan_name:string;plan_code:string;installation_id:string|null;last_validated_at:string|null};
type LicenseRequest={id:string;company_id:string;company_name:string;legal_name:string;contact_name:string|null;contact_email:string;requester_name:string|null;requester_email:string|null;plan_code:string;plan_name:string;duration_months:number;operating_locations:Location[];message:string|null;status:string;review_notes:string|null;created_at:string;reviewed_at:string|null};
export function LicenseAdminPanel(){
 const [companies,setCompanies]=useState<Company[]>([]);const [plans,setPlans]=useState<Plan[]>([]);
 const [licenses,setLicenses]=useState<License[]>([]);const [requests,setRequests]=useState<LicenseRequest[]>([]);
 const [companyId,setCompanyId]=useState("");const [planCode,setPlanCode]=useState("ova_annual");const [notes,setNotes]=useState("");
 const [issuedKey,setIssuedKey]=useState("");const [error,setError]=useState("");const [notice,setNotice]=useState("");const [busy,setBusy]=useState(false);
 async function load(){
  const [c,l,p,r]=await Promise.all([
   fetch("/api/platform/companies",{cache:"no-store"}),
   fetch("/api/platform/licenses",{cache:"no-store"}),
   fetch("/api/licensing/plans",{cache:"no-store"}),
   fetch("/api/platform/license-requests",{cache:"no-store"})
  ]);
  const [cd,ld,pd,rd]=await Promise.all([c.json(),l.json(),p.json(),r.json()]);
  if(!c.ok||!l.ok||!p.ok||!r.ok)throw new Error("Subscription administration data could not be loaded.");
  setCompanies(cd.companies||[]);setLicenses(ld.licenses||[]);setRequests(rd.requests||[]);
  setPlans((pd.plans||[]).map((x:any)=>({code:x.code,name:x.name,duration_months:x.durationMonths})));
  if(!companyId&&cd.companies?.[0])setCompanyId(cd.companies[0].id);
 }
 useEffect(()=>{load().catch(e=>setError(e.message));},[]);
 async function create(e:React.FormEvent){
  e.preventDefault();setBusy(true);setError("");setNotice("");setIssuedKey("");
  try{
   const r=await fetch("/api/platform/licenses",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({companyId,planCode,notes})});
   const d=await r.json();if(!r.ok)throw new Error(d.error||"Company subscription could not be issued.");
   setIssuedKey(d.licenseKey||"");setNotice(d.renewed?"Company-wide subscription renewed for "+d.company.display_name+".":"Company-wide subscription issued for "+d.company.display_name+".");
   setNotes("");await load();
  }catch(e){setError(e instanceof Error?e.message:"Subscription issue failed.");}
  finally{setBusy(false);}
 }
 async function action(lic:License,action:string,months?:number){
  setError("");setNotice("");
  try{
   const r=await fetch("/api/platform/licenses/"+lic.id,{method:"PATCH",headers:{"Content-Type":"application/json"},body:JSON.stringify({action,months})});
   const d=await r.json();if(!r.ok)throw new Error(d.error||"Subscription action failed.");
   setNotice(action==="extend"?"Company subscription renewed.":action==="reset_activation"?"Company activation binding reset.":"Company subscription status updated.");
   await load();
  }catch(e){setError(e instanceof Error?e.message:"Subscription action failed.");}
 }
 async function review(request:LicenseRequest,status:"reviewed"|"declined"){
  setError("");setNotice("");
  try{
   const r=await fetch("/api/platform/license-requests/"+request.id,{method:"PATCH",headers:{"Content-Type":"application/json"},body:JSON.stringify({status})});
   const d=await r.json();if(!r.ok)throw new Error(d.error||"Request review could not be saved.");
   setNotice(status==="reviewed"?"Company licence request marked as reviewed.":"Company licence request declined.");
   await load();
  }catch(e){setError(e instanceof Error?e.message:"Request review failed.");}
 }
 const available=useMemo(()=>licenses.filter(l=>l.status==="active"&&new Date(l.expires_at)>new Date()).length,[licenses]);
 const pendingCount=requests.filter(r=>r.status==="pending").length;
 return <div className="space-y-7">
  <div><p className="marketing-eyebrow">Subscription control</p><h1 className="mt-3 text-2xl font-semibold text-white">Company subscriptions.</h1><p className="mt-2 text-xs leading-6 text-slate-400">Each company has one subscription and one OVA activation. Its registered operating locations are all covered by that company licence.</p></div>
  <div className="grid gap-3 sm:grid-cols-3"><div className="platform-stat"><span>Company subscriptions</span><b>{licenses.length}</b></div><div className="platform-stat"><span>Currently active</span><b>{available}</b></div><div className="platform-stat"><span>Requests awaiting review</span><b>{pendingCount}</b></div></div>
  {error&&<p className="rounded-xl bg-rose-500/10 p-3 text-xs text-rose-200">{error}</p>}
  {notice&&<p className="rounded-xl bg-blue-500/10 p-3 text-xs text-blue-200">{notice}</p>}
  <section className="platform-card space-y-4">
   <div className="flex items-center justify-between gap-3"><div><h2 className="text-sm font-semibold text-white">Customer company licence requests</h2><p className="mt-1 text-[10px] text-slate-500">Requests submitted from authenticated customer portals.</p></div><button onClick={()=>load().catch(e=>setError(e.message))} aria-label="Refresh licence requests" className="rounded-full border border-white/10 p-2 text-slate-400"><RefreshCw className="h-3.5 w-3.5"/></button></div>
   <div className="space-y-3">{requests.map(r=><article key={r.id} className="rounded-xl border border-white/10 p-4">
    <div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-0"><div className="flex flex-wrap items-center gap-2"><b className="text-sm text-white">{r.company_name}</b><span className={"platform-badge "+(r.status==="pending"?"active":"")}>{r.status}</span></div><p className="mt-1 text-[10px] text-slate-400">{r.legal_name} · {r.contact_email}</p><p className="mt-1 text-[10px] text-slate-500">Requested by {r.requester_name||r.contact_name||"Company user"} · {new Date(r.created_at).toLocaleDateString("en-PG")}</p></div><div className="text-right"><b className="text-xs text-white">{r.plan_name}</b><p className="text-[10px] text-slate-500">{r.duration_months} months · one company licence</p></div></div>
    <div className="mt-3"><p className="text-[10px] font-semibold uppercase tracking-wider text-slate-500">Operating locations covered</p><div className="mt-2 flex flex-wrap gap-1.5">{(r.operating_locations||[]).map((x,i)=><span key={i} className="rounded-full bg-white/5 px-2.5 py-1 text-[10px] text-slate-300">{x.name}{x.location?" · "+x.location:""}</span>)}</div></div>
    {r.message&&<p className="mt-3 whitespace-pre-wrap text-[11px] leading-5 text-slate-400">{r.message}</p>}
    {r.review_notes&&<p className="mt-2 text-[10px] text-slate-500">Review note: {r.review_notes}</p>}
    {r.status==="pending"&&<div className="mt-4 flex flex-wrap gap-2"><button onClick={()=>review(r,"reviewed")} className="inline-flex items-center gap-1.5 rounded-full bg-blue-600 px-3.5 py-2 text-[10px] font-semibold text-white"><CheckCircle2 className="h-3.5 w-3.5"/> Mark reviewed</button><button onClick={()=>review(r,"declined")} className="inline-flex items-center gap-1.5 rounded-full border border-white/10 px-3.5 py-2 text-[10px] font-semibold text-slate-300"><XCircle className="h-3.5 w-3.5"/> Decline request</button></div>}
   </article>)}{!requests.length&&<p className="text-xs text-slate-500">No company licence requests have been submitted.</p>}</div>
  </section>
  <form onSubmit={create} className="platform-card space-y-4">
   <div className="flex items-center gap-2"><FileKey className="h-4 w-4 text-blue-400"/><h2 className="text-sm font-semibold text-white">Issue or renew a company-wide licence</h2></div>
   <div className="grid gap-3 sm:grid-cols-2">
    <label className="text-[10px] font-semibold text-slate-400">Company<select required value={companyId} onChange={e=>setCompanyId(e.target.value)} className="platform-input mt-2"><option value="">Select company</option>{companies.map(c=><option key={c.id} value={c.id}>{c.display_name}</option>)}</select></label>
    <label className="text-[10px] font-semibold text-slate-400">Subscription term<select value={planCode} onChange={e=>setPlanCode(e.target.value)} className="platform-input mt-2">{plans.map(p=><option key={p.code} value={p.code}>{p.name} ({p.duration_months} months)</option>)}</select></label>
   </div>
   <label className="block text-[10px] font-semibold text-slate-400">Internal notes<textarea value={notes} onChange={e=>setNotes(e.target.value)} rows={2} className="platform-input mt-2"/></label>
   <button disabled={busy||!companyId} className="min-h-11 rounded-full bg-blue-600 px-5 text-xs font-semibold text-white disabled:opacity-50">{busy?"Issuing…":"Issue / renew company licence"}</button>
   {issuedKey&&<div className="rounded-xl border border-blue-400/20 bg-blue-500/10 p-4"><div className="flex items-center gap-2 text-xs font-semibold text-blue-200"><ShieldCheck className="h-4 w-4"/> Company activation key</div><code className="mt-3 block break-all rounded-lg bg-black/30 p-3 text-sm text-white">{issuedKey}</code><button type="button" onClick={()=>void navigator.clipboard.writeText(issuedKey)} className="mt-3 inline-flex items-center gap-2 text-[10px] font-semibold text-blue-300"><Copy className="h-3.5 w-3.5"/> Copy key</button><p className="mt-2 text-[10px] leading-5 text-slate-400">This one activation covers every registered operating location for the company.</p></div>}
  </form>
  <div className="platform-card"><div className="flex items-center justify-between"><h2 className="text-sm font-semibold text-white">Company licence register</h2><button onClick={()=>load().catch(e=>setError(e.message))} className="rounded-full border border-white/10 p-2 text-slate-400"><RefreshCw className="h-3.5 w-3.5"/></button></div>
   <div className="mt-4 space-y-2">{licenses.map(l=><article key={l.id} className="platform-list-row flex-wrap">
    <div className="min-w-0 flex-1"><b>{l.company_name}</b><p>{l.plan_name} · {l.operating_locations?.length||0} operating locations · expires {new Date(l.expires_at).toLocaleDateString("en-PG")} · {l.installation_id?"OVA activated":"Awaiting activation"}</p></div>
    <span className={"platform-badge "+(l.status==="active"?"active":"")}>{l.status}</span>
    <div className="flex flex-wrap gap-1">
     <button onClick={()=>action(l,"extend",l.plan_code==="ova_annual"?12:l.plan_code==="ova_half_year"?6:3)} className="platform-mini-btn">Renew</button>
     <button onClick={()=>action(l,l.status==="suspended"?"activate":"suspend")} className="platform-mini-btn">{l.status==="suspended"?"Activate":"Suspend"}</button>
     <button onClick={()=>action(l,"reset_activation")} className="platform-mini-btn">Reset OVA binding</button>
    </div>
   </article>)}{!licenses.length&&<p className="text-xs text-slate-500">No company subscriptions have been issued yet.</p>}</div>
  </div>
 </div>;
}
