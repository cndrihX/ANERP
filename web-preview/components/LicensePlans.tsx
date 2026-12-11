"use client";

import Link from "next/link";
import { useEffect,useState } from "react";
import { ArrowRight, Building2, Wallet } from "lucide-react";

type Plan={code:string;name:string;durationMonths:number;description:string;price:number|null;currency:string;paypalPrice:number|null;paypalCurrency:string|null};
type Data={plans:Plan[];payments:{bankDeposit:boolean;stripe:boolean;paypal:boolean}};

const fallback:Plan[]=[
 {code:"ova_quarterly",name:"ANERP OVA Quarterly",durationMonths:3,description:"Three months of on-premises ANERP for the whole company.",price:null,currency:"PGK",paypalPrice:null,paypalCurrency:"AUD"},
 {code:"ova_half_year",name:"ANERP OVA Half-Year",durationMonths:6,description:"Six months of on-premises ANERP for the whole company.",price:null,currency:"PGK",paypalPrice:null,paypalCurrency:"AUD"},
 {code:"ova_annual",name:"ANERP OVA Annual",durationMonths:12,description:"Twelve months of on-premises ANERP for the whole company.",price:null,currency:"PGK",paypalPrice:null,paypalCurrency:"AUD"},
];

export function LicensePlans(){
 const [data,setData]=useState<Data>({plans:fallback,payments:{bankDeposit:true,stripe:false,paypal:false}});
 useEffect(()=>{let live=true;fetch("/api/licensing/plans",{cache:"no-store"}).then(r=>r.ok?r.json():null).then((value)=>{if(live&&value?.plans?.length)setData(value);}).catch(()=>undefined);return()=>{live=false};},[]);
 return <section id="licenses" className="license-plans-section border-y border-white/[.08] bg-[#0b0c0e] px-5 py-20 sm:px-8 sm:py-24 lg:px-12">
  <div className="mx-auto max-w-[1180px]">
   <div className="max-w-[720px]"><p className="marketing-eyebrow">On-premises subscription</p><h2 className="marketing-section-title mt-5">ANERP OVA licence plans.</h2><p className="mt-5 text-[14px] leading-7 text-slate-400">One company subscription covers the entire business, including all of its operating branches. Install the ANERP OVA on your own ESXi infrastructure, then activate the company licence online before setup.</p></div>
   <div className="license-plans-deck mt-10" role="region" aria-label="ANERP OVA licence plans" tabIndex={0}>
    <div className="license-plans-track">
    {data.plans.map((plan,index)=><article key={plan.code} className="license-plan-card flex flex-col rounded-[22px] bg-[#101114] p-6 sm:p-7">
      <div className="flex items-center justify-between"><span className="grid h-10 w-10 place-items-center rounded-xl bg-blue-500/10 text-blue-300"><Building2 className="h-5 w-5"/></span><span className="license-plan-duration-chip rounded-full px-3 py-1.5 text-[10px] font-semibold uppercase tracking-[.16em] text-slate-300">{plan.durationMonths} months</span></div>
      <h3 className="mt-6 text-[18px] font-semibold tracking-tight text-white">{plan.name}</h3>
      <p className="mt-2 min-h-[54px] text-[12px] leading-6 text-slate-400">{plan.description}</p>
      <div className="mt-6 border-t border-white/[.08] pt-5"><p className="text-[10px] font-semibold uppercase tracking-[.14em] text-slate-500">Company-wide price</p><p className="mt-2 text-[25px] font-semibold tracking-tight text-white">{plan.price===null?"Contact ANERP":new Intl.NumberFormat("en-PG",{style:"currency",currency:plan.currency}).format(plan.price)}</p><p className="mt-1 text-[10px] text-slate-500">One subscription for the entire company</p></div>
      <div className="mt-auto pt-7"><Link href={"/request-access?plan="+encodeURIComponent(plan.code)} className="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full bg-blue-600 px-5 text-[12px] font-semibold text-white transition hover:bg-blue-500">Request this plan <ArrowRight className="h-4 w-4"/></Link></div>
    </article>)}
    </div>
   </div>
   <p className="license-plans-hint mt-2 text-center text-[10px] font-medium tracking-wide text-slate-500">Swipe or scroll to explore each company-wide plan <ArrowRight className="ml-1 inline h-3 w-3"/></p>
   <div className="mt-6 rounded-[20px] border border-white/[.09] bg-white/[.025] p-5 sm:p-6">
    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
      <div><h3 className="text-[13px] font-semibold text-white">Payment methods</h3><p className="mt-1 text-[11px] leading-5 text-slate-400">Payments are verified by ANERP before a new licence is activated or renewed.</p></div>
      <div className="flex flex-wrap gap-2">
       <span className={"license-method "+(data.payments.bankDeposit?"is-ready":"") }><Wallet className="h-4 w-4"/> Bank deposit</span>
       <span className={"license-method license-method--brand "+(data.payments.stripe?"is-ready":"") } aria-label={"Stripe "+(data.payments.stripe?"available":"not yet configured")}>
        <svg aria-hidden="true" viewBox="0 0 24 24" className="license-method-brand-mark"><path d="M13.976 9.15c-2.172-.806-3.356-1.426-3.356-2.409 0-.831.683-1.305 1.901-1.305 2.227 0 4.515.858 6.09 1.631l.89-5.494C18.252.975 15.697 0 12.165 0 9.667 0 7.589.654 6.104 1.872 4.56 3.147 3.757 4.992 3.757 7.218c0 4.039 2.467 5.76 6.476 7.219 2.585.92 3.445 1.574 3.445 2.583 0 .98-.84 1.545-2.354 1.545-1.875 0-4.965-.921-6.99-2.109l-.9 5.555C5.175 22.99 8.385 24 11.714 24c2.641 0 4.843-.624 6.328-1.813 1.664-1.305 2.525-3.236 2.525-5.732 0-4.128-2.524-5.851-6.594-7.305h.003z" fill="currentColor"/></svg>
        Stripe
       </span>
       <span className={"license-method license-method--brand "+(data.payments.paypal?"is-ready":"") } aria-label={"PayPal "+(data.payments.paypal?"available":"not yet configured")}>
        <svg aria-hidden="true" viewBox="0 0 24 24" className="license-method-brand-mark"><path d="M15.607 4.653H8.941L6.645 19.251H1.82L4.862 0h7.995c3.754 0 6.375 2.294 6.473 5.513-.648-.478-2.105-.86-3.722-.86m6.57 5.546c0 3.41-3.01 6.853-6.958 6.853h-2.493L11.595 24H6.74l1.845-11.538h3.592c4.208 0 7.346-3.634 7.153-6.949a5.24 5.24 0 0 1 2.848 4.686M9.653 5.546h6.408c.907 0 1.942.222 2.363.541-.195 2.741-2.655 5.483-6.441 5.483H8.714Z" fill="currentColor"/></svg>
        PayPal
       </span>
      </div>
    </div>
    {(!data.payments.stripe||!data.payments.paypal)&&<p className="mt-4 text-[10px] leading-5 text-slate-500">Stripe and PayPal checkout will appear in the customer portal once the corresponding ANERP payment accounts and webhook credentials are configured. Bank deposit receipts can be uploaded for manual verification.</p>}
   </div>
  </div>
 </section>;
}
