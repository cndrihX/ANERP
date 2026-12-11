"use client";
import { useState } from "react";
import { TurnstileWidget } from "@/components/TurnstileWidget";
export function DemoAccessRequestForm(){
 const [value,setValue]=useState({companyName:"",contactName:"",email:"",phone:"",requestedRole:"employee",message:"",website:""});
 const [busy,setBusy]=useState(false),[error,setError]=useState(""),[success,setSuccess]=useState("");
 const [captchaToken,setCaptchaToken]=useState("");const [captchaRequired,setCaptchaRequired]=useState(false);
 const [captchaResetKey,setCaptchaResetKey]=useState(0);
 function change(key:keyof typeof value,v:string){setValue(old=>({...old,[key]:v}));}
 async function submit(event:React.FormEvent<HTMLFormElement>){
  event.preventDefault();if(captchaRequired&&!captchaToken){setError("Complete the security check before submitting your request.");return;}setBusy(true);setError("");setSuccess("");
  try{
   const response=await fetch("/api/demo/access-request",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({...value,turnstileToken:captchaToken})});
   const data=await response.json();
   if(!response.ok)throw new Error(data.error||"Your request could not be submitted.");
   setSuccess(data.message||"Your request has been submitted.");
   setValue({companyName:"",contactName:"",email:"",phone:"",requestedRole:"employee",message:"",website:""});
  }catch(e){setError(e instanceof Error?e.message:"Request failed.");}
  finally{setBusy(false);setCaptchaToken("");setCaptchaResetKey(v=>v+1);}
 }
 return <form onSubmit={submit} className="space-y-4">
  <div className="grid gap-4 sm:grid-cols-2">
   <label className="block text-[11px] font-semibold text-slate-700">Company name<input required maxLength={200} value={value.companyName} onChange={e=>change("companyName",e.target.value)} className="mt-2 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-blue-500"/></label>
   <label className="block text-[11px] font-semibold text-slate-700">Contact name<input required maxLength={160} value={value.contactName} onChange={e=>change("contactName",e.target.value)} className="mt-2 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-blue-500"/></label>
   <label className="block text-[11px] font-semibold text-slate-700">Work email<input required type="email" value={value.email} onChange={e=>change("email",e.target.value)} className="mt-2 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-blue-500"/></label>
   <label className="block text-[11px] font-semibold text-slate-700">Phone (optional)<input value={value.phone} onChange={e=>change("phone",e.target.value)} className="mt-2 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-blue-500"/></label>
   <label className="block text-[11px] font-semibold text-slate-700 sm:col-span-2">Preferred evaluation role<select value={value.requestedRole} onChange={e=>change("requestedRole",e.target.value)} className="mt-2 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-blue-500"><option value="employee">Employee · standard module access</option><option value="viewer">Viewer · limited modules</option></select></label>
   <label className="block text-[11px] font-semibold text-slate-700 sm:col-span-2">What would you like to evaluate?<textarea rows={4} maxLength={1200} value={value.message} onChange={e=>change("message",e.target.value)} className="mt-2 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-blue-500"/></label>
   <label aria-hidden="true" className="hidden">Website<input tabIndex={-1} autoComplete="off" value={value.website} onChange={e=>change("website",e.target.value)}/></label>
  </div>
  <div className="rounded-xl border border-slate-200 bg-slate-50 p-3">
   <p className="mb-2 text-[11px] font-semibold text-slate-600">Security verification</p>
   <TurnstileWidget onToken={setCaptchaToken} onEnabledChange={setCaptchaRequired} resetKey={captchaResetKey}/>
  </div>
  {error&&<p role="alert" className="rounded-xl bg-rose-50 p-3 text-xs text-rose-700">{error}</p>}
  {success&&<p role="status" className="rounded-xl bg-blue-50 p-3 text-xs text-blue-700">{success}</p>}
  <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><p className="text-[10px] leading-5 text-slate-500">Evaluation access is reviewed by ANERP and is normally time-limited. The workspace uses synthetic data only.</p><button disabled={busy||Boolean(success)||(turnstileEnabled&&!captchaToken)} className="min-h-11 rounded-full bg-blue-600 px-6 text-xs font-semibold text-white disabled:opacity-50">{busy?"Submitting…":"Request evaluation access"}</button></div>
 </form>;
}
