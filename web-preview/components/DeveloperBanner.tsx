"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import { ArrowUpRight, BriefcaseBusiness, Linkedin, Sparkles, X } from "lucide-react";

const DISMISSED_KEY = "anerp-developer-banner-dismissed";

export function DeveloperBanner() {
  const [visible, setVisible] = useState(false);

  useEffect(() => {
    try {
      if (window.localStorage.getItem(DISMISSED_KEY) !== "1") {
        setVisible(true);
      }
    } catch {
      setVisible(true);
    }
  }, []);

  const dismiss = () => {
    setVisible(false);
    try {
      window.localStorage.setItem(DISMISSED_KEY, "1");
    } catch {
      // The message remains dismissed for the current page even when storage is unavailable.
    }
  };

  if (!visible) return null;

  return (
    <div
      className="developer-banner relative z-[60] border-b border-white/[.08] bg-[#080808] px-3 py-2 text-white sm:px-5"
      role="region"
      aria-label="Developer announcement"
    >
      <div className="mx-auto flex max-w-7xl items-center justify-between gap-3 text-[10px] leading-4 sm:text-xs">
        <div className="flex min-w-0 flex-1 flex-wrap items-center justify-center gap-x-2 gap-y-1 sm:justify-start">
          <Sparkles className="h-3.5 w-3.5 shrink-0 text-sky-300" />
          <span className="font-medium text-blue-100">Project developer</span>
          <span className="text-white/35">·</span>
          <span className="font-semibold tracking-wide">Casper Ndrih</span>
          <span className="hidden text-white/35 sm:inline">—</span>
          <Link
            href="https://linkedin.com/in/c-ndrih"
            target="_blank"
            rel="noreferrer"
            className="inline-flex items-center gap-1 font-semibold text-sky-300 transition hover:text-white"
          >
            <Linkedin className="h-3.5 w-3.5" /> Connect on LinkedIn <ArrowUpRight className="h-3 w-3" />
          </Link>
          <Link
            href="https://casper-cv.vercel.app"
            target="_blank"
            rel="noreferrer"
            className="inline-flex items-center gap-1.5 rounded-full bg-blue-600 px-3 py-1.5 font-semibold text-white shadow-sm transition hover:bg-blue-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300 focus-visible:ring-offset-2 focus-visible:ring-offset-[#080808]"
          >
            <BriefcaseBusiness className="h-3.5 w-3.5" />
            Hire me
            <ArrowUpRight className="h-3 w-3" />
          </Link>
        </div>
        <button
          type="button"
          aria-label="Dismiss developer message"
          title="Dismiss message"
          onClick={dismiss}
          className="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-white/60 transition hover:bg-white/10 hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-300"
        >
          <X className="h-4 w-4" />
        </button>
      </div>
    </div>
  );
}
