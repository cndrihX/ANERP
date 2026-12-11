import Image from "next/image";
import Link from "next/link";
import { ArrowLeft, Building2, ClipboardCheck, ShieldCheck } from "lucide-react";
import { SignInForm, type SignInAudience } from "@/components/SignInForm";

const copy:Record<SignInAudience,{eyebrow:string;title:string;subtitle:string;description:string;icon:"demo"|"portal"|"platform"}>={
 demo:{
  eyebrow:"Read-only product evaluation",
  title:"Explore the ANERP OVA experience.",
  subtitle:"Evaluation workspace sign-in",
  description:"This online workspace is a guided preview using synthetic demonstration data. It is not a hosted or cloud ERP deployment and it cannot store or change customer operational records.",
  icon:"demo",
 },
 portal:{
  eyebrow:"Licensed customer services",
  title:"Manage your ANERP subscription.",
  subtitle:"Customer portal sign-in",
  description:"Company billing and authorised portal users can manage the company-wide subscription, review payments, upload deposit receipts and follow support tickets. Your ERP itself runs on your own on-premises OVA.",
  icon:"portal",
 },
 platform:{
  eyebrow:"Restricted platform operations",
  title:"ANERP platform administration.",
  subtitle:"Super-admin and delegated support sign-in",
  description:"This separate console is reserved for ANERP platform super-admins and specifically authorised support sub-admins. It is not a company ERP login.",
  icon:"platform",
 },
};

export function SignInPageShell({audience,googleEnabled=false,linkedinEnabled=false}:{audience:SignInAudience;googleEnabled?:boolean;linkedinEnabled?:boolean}){
 const c=copy[audience];
 const Icon=audience==="demo"?ClipboardCheck:audience==="portal"?Building2:ShieldCheck;
 return <main className="auth-root grid min-h-screen bg-white lg:grid-cols-[1.05fr_.95fr]">
  <section className="relative hidden overflow-hidden bg-[#090e19] px-12 py-12 text-white lg:flex lg:flex-col lg:justify-between xl:px-20">
   <div className="absolute inset-0 bg-[radial-gradient(ellipse_at_38%_34%,rgba(37,99,235,.28),transparent_48%)]"/>
   <div className="absolute inset-0 app-grid opacity-20"/>
   <Link href="/" className="relative z-10 flex items-center gap-3"><Image src="/anerplogo.svg" alt="ANERP" width={40} height={40} priority className="h-10 w-10 object-contain brightness-0 invert"/><span className="font-semibold tracking-tight">ANERP</span></Link>
   <div className="relative z-10 max-w-xl pb-12">
    <p className="text-xs font-semibold uppercase tracking-[.2em] text-blue-300">{c.eyebrow}</p>
    <h1 className="mt-5 text-5xl font-semibold leading-[1.08] tracking-[-.05em]">{c.title}</h1>
    <p className="mt-6 max-w-lg text-sm leading-7 text-slate-300">{c.description}</p>
    <div className="mt-10 flex items-center gap-3 text-xs text-slate-300"><Icon className="h-4 w-4 text-blue-300"/>{audience==="demo"?"Synthetic data · No production records":audience==="portal"?"Separate from the on-premises ERP":"Role-restricted central administration"}</div>
   </div>
   <div className="relative z-10 text-[11px] text-slate-500">ANERP · On-premises ERP for Papua New Guinea businesses</div>
  </section>
  <section className="flex items-center justify-center px-5 py-9 sm:px-10">
   <div className="w-full max-w-[440px]">
    <Link href="/" className="mb-9 inline-flex items-center gap-2 text-xs font-semibold text-slate-500 hover:text-slate-900"><ArrowLeft className="h-4 w-4"/>Back to ANERP</Link>
    <div className="mb-8 flex items-center gap-3 lg:hidden"><Image src="/anerplogo.svg" alt="ANERP" width={40} height={40} priority className="h-10 w-10 object-contain"/><div><div className="text-2xl font-bold tracking-tight text-slate-900">ANERP</div><p className="mt-0.5 text-xs text-slate-500">On-premises ERP · PNG</p></div></div>
    <div className="mb-7"><div className="text-xs font-semibold uppercase tracking-[.18em] text-blue-600">{c.eyebrow}</div><h2 className="mt-2 text-2xl font-semibold tracking-tight text-slate-900">{c.subtitle}</h2><p className="mt-2 text-sm leading-6 text-slate-500">{audience==="demo"?"Sign in with your issued evaluation account.":audience==="portal"?"Use the customer portal credentials created for your company.":"Use your restricted ANERP platform staff credentials."}</p></div>
    <SignInForm audience={audience} googleEnabled={googleEnabled} linkedinEnabled={linkedinEnabled}/>
    {audience==="demo"&&<div className="mt-7 rounded-xl border border-blue-100 bg-blue-50/70 p-4"><p className="text-xs font-semibold text-slate-800">Evaluation access is invitation-only</p><p className="mt-2 text-xs leading-5 text-slate-600">Request a temporary account for your team. Approved users receive their own sign-in credentials and a time-limited, read-only view of the synthetic ANERP workspace.</p><Link href="/demo/request-access" className="mt-3 inline-flex text-xs font-semibold text-blue-700">Request evaluation access</Link></div>}
    {audience==="portal"&&<div className="mt-7 rounded-xl border border-slate-200 bg-slate-50 p-4"><p className="text-xs leading-5 text-slate-600">Need an ANERP subscription? <Link href="/request-access" className="font-semibold text-blue-700">Request a company subscription</Link>. One subscription covers the whole company.</p><p className="mt-2 text-xs text-slate-500">Want to see the product before purchasing? <Link href="/demo/signin" className="font-semibold text-blue-700">Open the read-only evaluation</Link>.</p></div>}
    {audience==="platform"&&<p className="mt-7 text-center text-[10px] leading-5 text-slate-400">Platform access is not self-service. Contact the ANERP owner to be provisioned or receive delegated support permissions.</p>}
   </div>
  </section>
 </main>;
}
