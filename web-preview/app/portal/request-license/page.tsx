import { redirect } from "next/navigation";
import { getPortalUser } from "@/lib/platform-auth";
import { query } from "@/lib/db";
import { PortalLicenseRequest } from "@/components/PortalLicenseRequest";
export const dynamic="force-dynamic";
export const metadata={title:"Request a company licence"};
export default async function PortalLicenseRequestPage({searchParams}:{searchParams:Promise<{plan?:string}>}) {
 const user=await getPortalUser();
 if(!user) redirect("/portal/signin?returnTo=%2Fportal%2Frequest-license");
 if(!["company_admin","billing"].includes(user.roleCode)) redirect("/portal");
 const params=await searchParams;
 const [company,branches,plans]=await Promise.all([
  query<{display_name:string;legal_name:string|null;contact_name:string|null;contact_email:string|null;contact_phone:string|null}>(
   "SELECT display_name,legal_name,contact_name,contact_email,contact_phone FROM platform_companies WHERE id=$1 AND status='active'",[user.companyId]),
  query<{id:string;branch_code:string;name:string;location:string|null}>(
   "SELECT id::text,branch_code,name,location FROM platform_branches WHERE company_id=$1 AND is_active=TRUE ORDER BY name",[user.companyId]),
  query<{code:string;name:string;duration_months:number}>(
   "SELECT code,name,duration_months FROM license_plans WHERE active=TRUE AND code IN ('ova_quarterly','ova_half_year','ova_annual') ORDER BY sort_order")
 ]);
 if(!company.rows[0]) redirect("/portal");
 const profile=company.rows[0];
 return <PortalLicenseRequest
  company={{
   ...profile,
   legal_name:profile.legal_name||profile.display_name,
   contact_email:profile.contact_email||user.email||""
  }}
  branches={branches.rows}
  plans={plans.rows}
  initialPlan={params.plan||"ova_annual"}
  requesterName={user.name||profile.contact_name||profile.display_name}
  requesterEmail={user.email||profile.contact_email||""}
 />;
}
