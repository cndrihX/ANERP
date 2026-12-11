import { redirect } from "next/navigation";
import { auth } from "@/auth";
import { PaymentReviewPanel } from "@/components/PaymentReviewPanel";
export const metadata = { title: "PaymentReview" };
export default async function Page(){
 const session=await auth();
 if(!session?.user?.isPlatformUser) redirect("/signin");
 if(session.user.roleCode!=="super_admin") redirect("/platform/support");
 return <PaymentReviewPanel/>;
}
