import { redirect } from "next/navigation";
import { auth } from "@/auth";
import { getDemoMemberByEmail } from "@/lib/db";

export const dynamic="force-dynamic";

export default async function DemoWorkspaceLayout({children}:{children:React.ReactNode}){
 const session=await auth();
 if(!session?.user?.isDemo){
  if(session?.user?.isPlatformUser)redirect("/platform");
  if(session?.user?.isPortalUser)redirect("/portal");
  redirect("/demo/signin");
 }
 const email=session.user.email;
 if(!email)redirect("/demo/signin");
 const member=await getDemoMemberByEmail(email);
 if(!member || member.user_id!==session.user.id || member.company_id!==session.user.companyId){
  redirect("/demo/signin");
 }
 return children;
}
