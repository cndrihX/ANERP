import { redirect } from "next/navigation";
import { getPlatformUser } from "@/lib/platform-auth";
import { SupportAdminPanel } from "@/components/SupportAdminPanel";
export const metadata = { title: "Support Queue" };
export default async function Page(){
 const user=await getPlatformUser("tickets.read");
 if(!user) redirect("/signin");
 return <SupportAdminPanel/>;
}
