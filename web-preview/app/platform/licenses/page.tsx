import { redirect } from "next/navigation";
import { auth } from "@/auth";
import { LicenseAdminPanel } from "@/components/LicenseAdminPanel";
export const metadata = { title: "LicenseAdmin" };
export default async function Page(){
 const session=await auth();
 if(!session?.user?.isPlatformUser) redirect("/signin");
 if(session.user.roleCode!=="super_admin") redirect("/platform/support");
 return <LicenseAdminPanel/>;
}
