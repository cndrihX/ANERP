import { PlatformBootstrapForm } from "@/components/PlatformBootstrapForm";
export const metadata={title:"Initial Platform Administrator Setup"};
export default async function PlatformBootstrapPage({searchParams}:{searchParams:Promise<{token?:string}>}){
 const {token=""}=await searchParams;
 return <main className="min-h-screen bg-[#070809] px-5 py-16 text-white"><div className="mx-auto max-w-[480px] rounded-[24px] border border-white/10 bg-[#101114] p-7"><p className="marketing-eyebrow">ANERP first-time setup</p><h1 className="mt-4 text-2xl font-semibold">Create the platform super-admin.</h1><p className="mt-3 text-xs leading-6 text-slate-400">This one-time invitation is restricted to the authorised account email. The invitation is consumed after the first account is created.</p><div className="mt-7"><PlatformBootstrapForm token={token}/></div></div></main>;
}
