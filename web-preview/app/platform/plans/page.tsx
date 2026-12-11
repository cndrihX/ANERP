import { redirect } from "next/navigation";
import { auth } from "@/auth";
import { PlanAdminPanel } from "@/components/PlanAdminPanel";
export const metadata = { title: "PlanAdmin" };
export default async function Page(){
 const session=await auth();
 if(!session?.user?.isPlatformUser) redirect("/signin");
 if(session.user.roleCode!=="super_admin") redirect("/platform/support");
 return <PlanAdminPanel/>;
}
