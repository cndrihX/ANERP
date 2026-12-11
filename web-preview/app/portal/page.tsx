import { redirect } from "next/navigation";
import { auth } from "@/auth";
import { PortalDashboard } from "@/components/PortalDashboard";
export const metadata={title:"Customer Portal"};
export default async function PortalPage(){
 const session=await auth();
 if(!session?.user?.isPortalUser) redirect("/signin");
 return <PortalDashboard/>;
}
