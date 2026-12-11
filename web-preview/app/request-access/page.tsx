import { redirect } from "next/navigation";
import { auth } from "@/auth";
export const metadata={title:"Customer portal licence request"};
export default async function LegacyRequestAccessRedirect({searchParams}:{searchParams:Promise<{plan?:string}>}) {
 const params=await searchParams;
 const plan=["ova_quarterly","ova_half_year","ova_annual"].includes(params.plan||"")?params.plan!:"ova_annual";
 const destination="/portal/request-license?plan="+encodeURIComponent(plan);
 const session=await auth();
 if(session?.user?.isPortalUser)redirect(destination);
 if(session?.user?.isPlatformUser)redirect("/platform");
 if(session?.user?.isDemo)redirect("/dashboard");
 redirect("/portal/signin?returnTo="+encodeURIComponent(destination));
}
