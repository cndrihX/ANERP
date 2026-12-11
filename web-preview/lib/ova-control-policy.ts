import { getPlatformRuntimeSettings } from "@/lib/platform-settings";

export type OvaControlPolicy = {
  publishedAt: string;
  updateChannel: "stable" | "beta";
  latestVersion: string;
  releaseNotes: string;
  downloadUrl: string;
  sha256: string;
  updateCheckIntervalHours: number;
  noticeEnabled: boolean;
  noticeMessage: string;
};

const fallback: OvaControlPolicy = {
  publishedAt: new Date().toISOString(),
  updateChannel: "stable",
  latestVersion: "",
  releaseNotes: "",
  downloadUrl: "",
  sha256: "",
  updateCheckIntervalHours: 24,
  noticeEnabled: false,
  noticeMessage: "",
};

export async function getOvaControlPolicy(): Promise<OvaControlPolicy> {
  try {
    const settings = await getPlatformRuntimeSettings();
    return {
      publishedAt: new Date().toISOString(),
      updateChannel: settings.ova.updateChannel,
      latestVersion: settings.ova.latestVersion,
      releaseNotes: settings.ova.releaseNotes,
      downloadUrl: settings.ova.downloadUrl,
      sha256: settings.ova.sha256,
      updateCheckIntervalHours: settings.ova.updateCheckIntervalHours,
      noticeEnabled: settings.ova.noticeEnabled,
      noticeMessage: settings.ova.noticeMessage,
    };
  } catch (error) {
    // Licensing must remain available even if the optional update-policy read fails.
    console.error("ANERP OVA control policy could not be loaded:", error);
    return fallback;
  }
}
