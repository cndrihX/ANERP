import { redirect } from "next/navigation";
import { auth } from "@/auth";
export const metadata={title:"Account sign-in"};
export default async function LegacySignInRedirect(){
 const session=await auth();
 if(session?.user?.isPlatformUser)redirect("/platform");
 if(session?.user?.isPortalUser)redirect("/portal");
 if(session?.user?.isDemo)redirect("/dashboard");
 redirect("/demo/signin");
}
