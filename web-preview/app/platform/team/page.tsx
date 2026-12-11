import { redirect } from "next/navigation";
import { auth } from "@/auth";
import { PlatformTeamPanel } from "@/components/PlatformTeamPanel";
export const metadata = { title: "PlatformTeam" };
export default async function Page(){
 const session=await auth();
 if(!session?.user?.isPlatformUser) redirect("/signin");
 if(session.user.roleCode!=="super_admin") redirect("/platform/support");
 return <PlatformTeamPanel/>;
}
