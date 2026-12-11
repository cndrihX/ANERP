import { redirect } from "next/navigation";
import { auth } from "@/auth";
import { PlatformHome } from "@/components/PlatformHome";
export const metadata = { title: "PlatformHome" };
export default async function Page(){
 const session=await auth();
 if(!session?.user?.isPlatformUser) redirect("/platform-login");
 if(session.user.roleCode!=="super_admin") redirect("/platform/support");
 return <PlatformHome/>;
}
