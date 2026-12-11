import { redirect } from "next/navigation";
import { auth } from "@/auth";
import { PlatformSettingsPanel } from "@/components/PlatformSettingsPanel";

export const metadata = { title: "System settings" };

export default async function Page() {
  const session = await auth();
  if (!session?.user?.isPlatformUser) redirect("/signin");
  if (session.user.roleCode !== "super_admin") redirect("/platform/support");
  return <PlatformSettingsPanel />;
}
