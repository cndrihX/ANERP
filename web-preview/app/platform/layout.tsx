import { redirect } from "next/navigation";
import { auth } from "@/auth";
import { PlatformShell } from "@/components/PlatformShell";
export default async function PlatformLayout({children}:{children:React.ReactNode}){
 const session=await auth();
 if(!session?.user?.isPlatformUser){
  if(session?.user?.isPortalUser)redirect("/portal");
  if(session?.user?.isDemo)redirect("/dashboard");
  redirect("/platform-login");
 }
 return <PlatformShell roleCode={session.user.roleCode}>{children}</PlatformShell>;
}
