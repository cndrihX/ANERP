import { redirect } from "next/navigation";
import { auth } from "@/auth";
import { DemoAccessRequestForm } from "@/components/DemoAccessRequestForm";
export const metadata={title:"Request evaluation access"};
export default async function DemoAccessRequestPage(){
 const session=await auth();
 if(session?.user?.isDemo)redirect("/dashboard");
 if(session?.user?.isPortalUser)redirect("/portal");
 if(session?.user?.isPlatformUser)redirect("/platform");
 return <main className="min-h-screen bg-[#f3f5f8] px-5 py-14 text-slate-900 sm:px-8">
  <div className="mx-auto max-w-[760px]"><a href="/" className="text-xs font-semibold text-blue-700">ANERP</a><div className="mt-8 rounded-[24px] border border-slate-200 bg-white p-6 shadow-sm sm:p-9">
   <p className="text-[10px] font-bold uppercase tracking-[.18em] text-blue-600">Product evaluation · invitation only</p>
   <h1 className="mt-4 text-3xl font-semibold tracking-tight">Request a demonstration account.</h1>
   <p className="mt-4 text-sm leading-7 text-slate-500">ANERP can provide a temporary, role-based account for a synthetic evaluation workspace. This lets your team preview the module layout and typical workflows before you purchase an on-premises OVA licence.</p>
   <div className="mt-5 rounded-xl bg-slate-50 p-4 text-xs leading-6 text-slate-600">The online evaluation is not cloud ERP. It is read-only, uses sample data, does not hold your company’s business records and cannot be used as your production ERP. Production ANERP is installed on your own VMware ESXi server from the OVA.</div>
   <div className="mt-7"><DemoAccessRequestForm/></div>
   <p className="mt-6 text-center text-xs text-slate-500">Already approved? <a href="/demo/signin" className="font-semibold text-blue-700">Sign in to the evaluation workspace</a>.</p>
  </div></div>
 </main>;
}
