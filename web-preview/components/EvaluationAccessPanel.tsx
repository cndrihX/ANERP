"use client";
import { useEffect,useState } from "react";
import { Clock3,RefreshCw,ShieldCheck,UserRoundPlus } from "lucide-react";
type Request={id:string;company_name:string;contact_name:string;email:string;phone:string|null;requested_role:string;requested_days:number;message:string|null;status:string;requested_at:string;trial_expires_at:string|null;trial_user_name:string|null;reviewer_note:string|null};
type Credential={id:string;name:string;email:string;role:string;expiresAt:string;password:string};
const date=(v:string)=>new Date(v).toLocaleDateString("en-PG",{day:"numeric",month:"short",year:"numeric"});
export function EvaluationAccessPanel(){
 const [items,setItems]=useState<Request[]>([]);const [error,setError]=useState("");const [notice,setNotice]=useState("");const [loading,setLoading]=useState(true);const [busy,setBusy]=useState("");const [credentials,setCredentials]=useState<Credential|null>(null);
 const [choices,setChoices]=useState<Record<string,{role:string;days:string;note:string}>>({});
 async function load(){
  setLoading(true);setError("");
  try{const r=await fetch("/api/platform/evaluation-requests",{cache:"no-store"});const d=await r.json();if(!r.ok)throw new Error(d.error||"Evaluation requests unavailable.");setItems(d.requests||[]);setChoices(old=>{const next={...old};for(const x of d.requests||[])if(!next[x.id])next[x.id]={role:x.requested_role,days:String(x.requested_days||14),note:""};return next;});}
  catch(e){setError(e instanceof Error?e.message:"Could not load evaluation requests.");}
  finally{setLoading(false);}
 }
 useEffect(()=>{void load();},[]);
 async function decide(item:Request,action:"approve"|"decline"){
  setBusy(item.id);setError("");setNotice("");setCredentials(null);
  try{
   const choice=choices[item.id]||{role:item.requested_role,days:String(item.requested_days),note:""};
   const r=await fetch("/api/platform/evaluation-requests/"+item.id,{method:"PATCH",headers:{"Content-Type":"application/json"},body:JSON.stringify({action,role:choice.role,days:Number(choice.days),note:choice.note})});
   const d=await r.json();if(!r.ok)throw new Error(d.error||"The evaluation request could not be reviewed.");
   if(action==="approve")setCredentials({id:item.id,name:d.trialAccount.name,email:d.trialAccount.email,role:d.trialAccount.role,expiresAt:d.trialAccount.expiresAt,password:d.temporaryPassword});
   setNotice(action==="approve"?"Evaluation account created. Copy the temporary password and deliver it securely.":"Evaluation request declined.");
   await load();
  }catch(e){setError(e instanceof Error?e.message:"Review failed.");}
  finally{setBusy("");}
 }
 return <div className="space-y-7">
  <div><p className="marketing-eyebrow">Read-only product trials</p><h1 className="mt-3 text-2xl font-semibold text-white">Evaluation access.</h1><p className="mt-2 max-w-[720px] text-xs leading-6 text-slate-400">Approve selected prospects to enter the synthetic demonstration workspace. Every account is read-only, limited to the demo tenant and automatically expires after the selected period.</p></div>
  {error&&<p className="rounded-xl bg-rose-500/10 p-3 text-xs text-rose-200">{error}</p>}
  {notice&&<p className="rounded-xl bg-blue-500/10 p-3 text-xs text-blue-200">{notice}</p>}
  {credentials&&<div className="rounded-2xl border border-blue-400/20 bg-blue-500/10 p-5">
   <div className="flex items-center gap-2 text-sm font-semibold text-blue-100"><ShieldCheck className="h-4 w-4"/>Trial account provisioned</div>
   <div className="mt-3 grid gap-2 text-xs text-slate-200 sm:grid-cols-2"><p>Name: <b>{credentials.name}</b></p><p>Email: <b>{credentials.email}</b></p><p>Role: <b>{credentials.role}</b></p><p>Expires: <b>{date(credentials.expiresAt)}</b></p></div>
   <div className="mt-3 rounded-xl bg-black/30 p-3"><p className="text-[10px] font-semibold uppercase tracking-wider text-slate-400">Temporary password · shown once</p><code className="mt-2 block break-all text-sm text-white">{credentials.password}</code></div>
   <button onClick={()=>void navigator.clipboard.writeText("ANERP evaluation account\nEmail: "+credentials.email+"\nTemporary password: "+credentials.password+"\nSign in: "+window.location.origin+"/demo/signin\nExpires: "+credentials.expiresAt)} className="mt-3 rounded-full bg-blue-600 px-4 py-2 text-[10px] font-semibold text-white">Copy credentials securely</button>
  </div>}
  <div className="platform-card">
   <div className="mb-4 flex items-center justify-between"><div><h2 className="text-sm font-semibold text-white">Evaluation requests</h2><p className="mt-1 text-[10px] text-slate-500">Requests do not create an OVA licence or paid customer account.</p></div><button onClick={()=>void load()} className="rounded-full border border-white/10 p-2 text-slate-400"><RefreshCw className="h-3.5 w-3.5"/></button></div>
   {loading?<p className="text-xs text-slate-500">Loading requests…</p>:items.length?<div className="space-y-3">{items.map(item=>{
    const choice=choices[item.id]||{role:item.requested_role,days:String(item.requested_days||14),note:""};
    return <article key={item.id} className="rounded-xl border border-white/[.08] bg-white/[.02] p-4">
     <div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-0 flex-1"><b className="text-xs text-white">{item.company_name} · {item.contact_name}</b><p className="mt-1 text-[10px] text-slate-500">{item.email}{item.phone?" · "+item.phone:""} · received {date(item.requested_at)}</p>{item.message&&<p className="mt-3 whitespace-pre-wrap text-[11px] leading-5 text-slate-300">{item.message}</p>}</div><span className={"platform-badge "+(item.status==="approved"?"active":"")}>{item.status}</span></div>
     {item.status==="pending"?<div className="mt-4 grid gap-3 sm:grid-cols-[1fr_120px_1.3fr_auto_auto] sm:items-end">
      <label className="text-[10px] text-slate-400">Approved role<select value={choice.role} onChange={e=>setChoices(old=>({...old,[item.id]:{...choice,role:e.target.value}}))} className="platform-input mt-1"><option value="employee">Employee · limited fields</option><option value="viewer">Viewer · limited modules</option><option value="owner">Demo admin · sensitive demo fields</option></select></label>
      <label className="text-[10px] text-slate-400">Duration<select value={choice.days} onChange={e=>setChoices(old=>({...old,[item.id]:{...choice,days:e.target.value}}))} className="platform-input mt-1"><option value="7">7 days</option><option value="14">14 days</option><option value="30">30 days</option></select></label>
      <label className="text-[10px] text-slate-400">Review note<input value={choice.note} onChange={e=>setChoices(old=>({...old,[item.id]:{...choice,note:e.target.value}}))} className="platform-input mt-1" placeholder="Optional"/></label>
      <button disabled={busy===item.id} onClick={()=>void decide(item,"approve")} className="rounded-full bg-blue-600 px-4 py-2.5 text-[10px] font-semibold text-white disabled:opacity-50"><UserRoundPlus className="mr-1 inline h-3 w-3"/>Approve</button>
      <button disabled={busy===item.id} onClick={()=>void decide(item,"decline")} className="rounded-full border border-white/10 px-4 py-2.5 text-[10px] text-slate-300 disabled:opacity-50">Decline</button>
     </div>:<div className="mt-3 flex flex-wrap items-center gap-3 text-[10px] text-slate-500">{item.trial_user_name&&<span>Account: {item.trial_user_name}</span>}{item.trial_expires_at&&<span className="inline-flex items-center gap-1"><Clock3 className="h-3 w-3"/>Expires {date(item.trial_expires_at)}</span>}{item.reviewer_note&&<span>Note: {item.reviewer_note}</span>}</div>}
    </article>;
   })}</div>:<p className="text-xs text-slate-500">No evaluation requests have been submitted.</p>}
  </div>
 </div>;
}
