import { auth } from "@/auth";
import type { Session } from "next-auth";

export type PlatformPermission =
  | "companies.read"
  | "companies.manage"
  | "licenses.read"
  | "licenses.manage"
  | "plans.manage"
  | "payments.read"
  | "payments.review"
  | "tickets.read"
  | "tickets.reply"
  | "tickets.assign"
  | "tickets.time"
  | "team.manage"
  | "audit.read";

export async function getPlatformUser(permission?: PlatformPermission) {
  const session = await auth();
  const user = session?.user;
  if (!user?.isPlatformUser) return null;
  if (user.roleCode === "super_admin") return user;
  const permissions = user.platformPermissions || [];
  if (!permission || permissions.includes(permission)) return user;
  return null;
}

export async function getPortalUser() {
  const session = await auth();
  const user = session?.user;
  if (!user?.isPortalUser || !user.companyId) return null;
  return user;
}

export function isPlatformSessionUser(user: Session["user"] | undefined): boolean {
  return Boolean(user?.isPlatformUser && user.id);
}
