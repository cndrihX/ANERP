import { redirect } from "next/navigation";
import { auth } from "@/auth";
export default async function AuthRedirectPage(){
 const session=await auth();
 if(session?.user?.isPlatformUser) redirect("/platform");
 if(session?.user?.isPortalUser) redirect("/portal");
 if(session?.user?.isDemo||session?.user?.companyId) redirect("/dashboard");
 redirect("/signin");
}
