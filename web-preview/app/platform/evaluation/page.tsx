import { redirect } from "next/navigation";
import { auth } from "@/auth";
import { EvaluationAccessPanel } from "@/components/EvaluationAccessPanel";
export const metadata={title:"Evaluation Access"};
export default async function Page(){
 const session=await auth();
 if(!session?.user?.isPlatformUser)redirect("/platform-login");
 if(session.user.roleCode!=="super_admin")redirect("/platform/support");
 return <EvaluationAccessPanel/>;
}
