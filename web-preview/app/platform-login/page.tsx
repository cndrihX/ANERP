import { redirect } from "next/navigation";
import { auth } from "@/auth";
import { SignInPageShell } from "@/components/SignInPageShell";
export const metadata={title:"Platform administration sign-in"};
export default async function PlatformLoginPage(){
 const session=await auth();
 if(session?.user?.isPlatformUser)redirect("/platform");
 if(session?.user?.isPortalUser)redirect("/portal");
 if(session?.user?.isDemo)redirect("/dashboard");
 return <SignInPageShell audience="platform"/>;
}
