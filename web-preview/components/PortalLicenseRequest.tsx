"use client";
import { useState } from "react";
import Link from "next/link";
import { ArrowLeft,Building2,CheckCircle2,Plus,Send,Trash2 } from "lucide-react";

type Company={display_name:string;legal_name:string;contact_name:string|null;contact_email:string;contact_phone:string|null};
type Branch={id:string;branch_code:string;name:string;location:string|null};
type Plan={code:string;name:string;duration_months:number};
export function PortalLicenseRequest({company,branches,plans,initialPlan,requesterName,requesterEmail}:{company:Company;branches:Branch[];plans:Plan[];initialPlan:string;requesterName:string;requesterEmail:string}) {
 const [planCode,setPlanCode]=useState(plans.some(p=>p.code===initialPlan)?initialPlan:"ova_annual");
 const [locations,setLocations]=useState<string[]>(branches.map(b=>b.name));
 const [message,setMessage]=useState("");
 const [busy,setBusy]=useState(false);
 const [error,setError]=useState("");
 const [submitted,setSubmitted]=useState<{requestId:string;message:string}|null>(null);
 function updateLocation(index:number,value:string){setLocations(old=>old.map((item,i)=>i===index?value:item));}
 async function submit(event:React.FormEvent<HTMLFormElement>){
  event.preventDefault();setBusy(true);setError("");setSubmitted(null);
  try{
   const response=await fetch("/api/portal/license-requests",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({planCode,operatingLocations:locations,message})});
   const data=await response.json();
   if(!response.ok)throw new Error(data.error||"Your company licence request could not be submitted.");
   setSubmitted({requestId:data.request.id,message:data.message});
  }catch(e){setError(e instanceof Error?e.message:"Your request could not be submitted.");}
  finally{setBusy(false);}
 }
 const panelStyle={backgroundColor:"#ffffff",borderColor:"#e4e7ec",color:"#101828",boxShadow:"0 1px 2px rgba(16,24,40,.04)"};
 const inputStyle={backgroundColor:"#ffffff",borderColor:"#d0d5dd",color:"#101828",colorScheme:"light" as const};
 return <main className="portal-root min-h-screen bg-slate-100 text-slate-900" style={{backgroundColor:"#f2f4f7",color:"#101828",colorScheme:"light"}}>
  <header className="border-b border-slate-200 bg-white" style={{backgroundColor:"#ffffff",borderColor:"#e4e7ec",boxShadow:"0 1px 2px rgba(16,24,40,.06)"}}>
   <div className="mx-auto flex max-w-[1000px] items-center justify-between gap-4 px-5 py-4 sm:px-8">
    <div className="flex min-w-0 items-center gap-3"><div className="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-blue-50 text-blue-600"><Building2 className="h-5 w-5"/></div><div className="min-w-0"><p className="text-[13px] font-semibold text-slate-900">ANERP Customer Portal</p><p className="truncate text-[10px] text-slate-500">{company.display_name}</p></div></div>
    <Link href="/portal" className="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-slate-200 bg-white px-3 py-2 text-[11px] font-semibold text-slate-700"><ArrowLeft className="h-3.5 w-3.5"/> Portal</Link>
   </div>
  </header>
  <div className="mx-auto max-w-[1000px] space-y-6 px-5 py-8 sm:px-8 sm:py-10">
   <div><p className="text-[10px] font-semibold uppercase tracking-[.18em] text-blue-600">Company subscription</p><h1 className="mt-3 text-3xl font-semibold tracking-tight text-slate-900">Request a company licence.</h1><p className="mt-3 max-w-[720px] text-sm leading-7 text-slate-600">Submit one licence request for your company. The subscription covers every operating location listed below; there is one company fee and one OVA activation.</p></div>
   {submitted?<section className="space-y-4 rounded-2xl border p-5 sm:p-6" style={panelStyle}>
    <div className="flex items-start gap-3"><div className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-blue-50 text-blue-600"><CheckCircle2 className="h-5 w-5"/></div><div><h2 className="text-base font-semibold text-slate-900">Request submitted</h2><p className="mt-2 text-sm leading-6 text-slate-600">{submitted.message}</p><p className="mt-3 text-[11px] text-slate-500">Reference: {submitted.requestId}</p><Link href="/portal" className="mt-5 inline-flex min-h-10 items-center rounded-full bg-blue-600 px-5 text-xs font-semibold text-white">Return to customer portal</Link></div></div>
   </section>:<form onSubmit={submit} className="space-y-5">
    {error&&<p role="alert" className="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-700">{error}</p>}
    <section className="space-y-4 rounded-2xl border p-5 sm:p-6" style={panelStyle}>
     <div><h2 className="text-sm font-semibold text-slate-900">Company details</h2><p className="mt-1 text-[11px] text-slate-500">These details come from your customer account.</p></div>
     <div className="grid gap-3 sm:grid-cols-2">
      <div><span className="block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Registered company</span><p className="mt-1 text-[13px] font-medium text-slate-900">{company.legal_name}</p></div>
      <div><span className="block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Company display name</span><p className="mt-1 text-[13px] font-medium text-slate-900">{company.display_name}</p></div>
      <div><span className="block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Requested by</span><p className="mt-1 text-[13px] font-medium text-slate-900">{requesterName}</p></div>
      <div><span className="block text-[10px] font-semibold uppercase tracking-wider text-slate-500">Account email</span><p className="mt-1 text-[13px] font-medium text-slate-900">{requesterEmail}</p></div>
     </div>
    </section>
    <section className="space-y-4 rounded-2xl border p-5 sm:p-6" style={panelStyle}>
     <div><h2 className="text-sm font-semibold text-slate-900">Operating locations covered</h2><p className="mt-1 text-[11px] leading-5 text-slate-600">List every branch or operating location belonging to your company. All locations are covered by this single company subscription.</p></div>
     <div className="space-y-2">
      {locations.map((name,index)=><div key={index} className="flex items-center gap-2">
       <input required maxLength={160} value={name} onChange={e=>updateLocation(index,e.target.value)} placeholder={"Operating location "+(index+1)} aria-label={"Operating location "+(index+1)} className="min-h-10 min-w-0 flex-1 rounded-xl border px-3 text-[13px] outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" style={inputStyle}/>
       <button type="button" onClick={()=>setLocations(old=>old.filter((_,i)=>i!==index))} disabled={locations.length===1} aria-label="Remove operating location" className="grid h-10 w-10 shrink-0 place-items-center rounded-xl border border-slate-200 text-slate-500 hover:bg-slate-50 hover:text-rose-600 disabled:opacity-30"><Trash2 className="h-4 w-4"/></button>
      </div>)}
     </div>
     <button type="button" onClick={()=>setLocations(old=>[...old,""])} className="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-4 py-2 text-[11px] font-semibold text-blue-600 hover:bg-blue-50"><Plus className="h-3.5 w-3.5"/> Add operating location</button>
    </section>
    <section className="space-y-4 rounded-2xl border p-5 sm:p-6" style={panelStyle}>
     <div><h2 className="text-sm font-semibold text-slate-900">Subscription details</h2><p className="mt-1 text-[11px] text-slate-600">Choose the subscription term for your whole company.</p></div>
     <label className="block max-w-[440px] text-[11px] font-semibold text-slate-700">Subscription term<select value={planCode} onChange={e=>setPlanCode(e.target.value)} required className="mt-2 min-h-11 w-full rounded-xl border px-3 text-[13px] outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" style={inputStyle}>{plans.map(p=><option key={p.code} value={p.code}>{p.name} · {p.duration_months} months</option>)}</select></label>
     <label className="block text-[11px] font-semibold text-slate-700">Additional information<textarea value={message} onChange={e=>setMessage(e.target.value)} maxLength={1500} rows={3} className="mt-2 w-full rounded-xl border px-3 py-2 text-[13px] outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100" style={inputStyle} placeholder="Tell us about your installation or subscription requirements."/></label>
     <div className="rounded-xl bg-blue-50 p-3 text-[11px] leading-5 text-blue-800">One company licence covers all {locations.filter(x=>x.trim()).length} listed operating location(s). No separate branch licences are created. Submitting this request does not charge your company.</div>
     <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><p className="text-[10px] leading-5 text-slate-500">Your request will be reviewed by ANERP. You can then complete payment from the customer portal.</p><button disabled={busy||!planCode||!locations.some(x=>x.trim())} className="inline-flex min-h-11 items-center justify-center gap-2 rounded-full bg-blue-600 px-6 text-xs font-semibold text-white disabled:opacity-50">{busy?"Submitting…":"Submit company licence request"}<Send className="h-3.5 w-3.5"/></button></div>
    </section>
   </form>}
  </div>
 </main>;
}
