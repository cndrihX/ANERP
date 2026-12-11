import { redirect } from "next/navigation";
import { auth,socialLoginAvailability } from "@/auth";
import { SignInPageShell } from "@/components/SignInPageShell";
export const metadata={title:"Read-only evaluation sign-in"};
export default async function DemoSignInPage(){
 const session=await auth();
 if(session?.user?.isPlatformUser)redirect("/platform");
 if(session?.user?.isPortalUser)redirect("/portal");
 if(session?.user?.isDemo)redirect("/dashboard");
 return <SignInPageShell audience="demo" googleEnabled={socialLoginAvailability.google} linkedinEnabled={socialLoginAvailability.linkedin}/>;
}
