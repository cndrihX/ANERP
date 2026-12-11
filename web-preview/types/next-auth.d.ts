import type { DefaultSession } from "next-auth";

declare module "next-auth" {
  interface Session {
    user: {
      id: string;
      companyId: string;
      companyName: string;
      roleCode: string;
      roleLabel: string;
      moduleAccess: string[];
      isDemo: boolean;
      readOnly: boolean;
      isPlatformUser: boolean;
      isPortalUser: boolean;
      platformPermissions: string[];
    } & DefaultSession["user"];
  }

  interface User {
    companyId?: string;
    companyName?: string;
    roleCode?: string;
    userType?: "demo" | "platform" | "portal";
    platformPermissions?: string[];
  }
}

declare module "next-auth/jwt" {
  interface JWT {
    companyId?: string;
    companyName?: string;
    roleCode?: string;
    userType?: "demo" | "platform" | "portal";
    platformPermissions?: string[];
  }
}
