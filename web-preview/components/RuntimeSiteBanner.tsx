"use client";

import { useEffect, useState } from "react";
import { usePathname } from "next/navigation";
import { Info, X } from "lucide-react";

type PublicSettings = {
  website?: { siteName?: string; announcementEnabled?: boolean; announcementMessage?: string };
};

export function RuntimeSiteBanner() {
  const [message, setMessage] = useState("");
  const [visible, setVisible] = useState(false);
  const [siteName, setSiteName] = useState("ANERP");
  const pathname = usePathname();

  useEffect(() => {
    let live = true;
    fetch("/api/public/runtime-settings", { cache: "no-store" })
      .then(async (response) => response.ok ? response.json() as Promise<PublicSettings> : null)
      .then((data) => {
        const website = data?.website;
        if (!live || !website) return;
        if (website.siteName) setSiteName(String(website.siteName).slice(0, 100));
        if (website.announcementEnabled && website.announcementMessage) {
          setMessage(website.announcementMessage);
          setVisible(true);
        }
      })
      .catch(() => undefined);
    return () => { live = false; };
  }, []);

  useEffect(() => {
    if (siteName && typeof document !== "undefined") document.title = document.title.split("ANERP").join(siteName);
  }, [siteName, pathname]);

  if (!visible || !message) return null;
  return (
    <div role="status" aria-live="polite" className="relative z-[70] border-b border-blue-200/10 bg-[#101e35] px-4 py-2.5 text-white">
      <div className="mx-auto flex max-w-7xl items-center justify-between gap-3 text-xs leading-5">
        <p className="flex min-w-0 items-center justify-center gap-2 sm:justify-start">
          <Info className="h-4 w-4 shrink-0 text-blue-300" />
          <span>{message}</span>
        </p>
        <button type="button" aria-label="Dismiss announcement" onClick={() => setVisible(false)} className="grid h-7 w-7 shrink-0 place-items-center rounded-full text-white/60 transition hover:bg-white/10 hover:text-white">
          <X className="h-4 w-4" />
        </button>
      </div>
    </div>
  );
}
