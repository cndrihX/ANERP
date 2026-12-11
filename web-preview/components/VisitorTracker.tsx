"use client";

import { useEffect, useRef } from "react";
import { usePathname } from "next/navigation";

type EventType = "page_view" | "heartbeat" | "cta_click";

const PUBLIC_ROUTES = new Set(["/", "/about", "/signin"]);
const ALLOWED_EVENTS = new Set([
  "workspace_open",
  "login_open",
  "platform_explore",
  "module_explore",
  "developer_contact",
  "developer_profile",
]);
const SESSION_KEY = "anerp-traffic-session";
let fallbackSessionId = "";

function sessionId() {
  try {
    const existing = window.sessionStorage.getItem(SESSION_KEY);
    if (existing && /^[0-9a-f-]{36}$/i.test(existing)) return existing;
    const created = window.crypto.randomUUID();
    window.sessionStorage.setItem(SESSION_KEY, created);
    return created;
  } catch {
    if (!fallbackSessionId) fallbackSessionId = window.crypto.randomUUID();
    return fallbackSessionId;
  }
}

function analyticsOptedOut() {
  const browser = navigator as Navigator & {
    doNotTrack?: string;
    globalPrivacyControl?: boolean;
  };
  return browser.doNotTrack === "1" || browser.globalPrivacyControl === true;
}

async function recordEvent(
  eventType: EventType,
  pagePath: string,
  eventName?: string,
  referrer?: string,
) {
  try {
    await fetch("/api/traffic", {
      method: "POST",
      credentials: "same-origin",
      keepalive: true,
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        eventType,
        path: pagePath,
        eventName,
        sessionId: sessionId(),
        referrer,
      }),
    });
  } catch {
    // Analytics must never block page navigation or the public preview.
  }
}

export function VisitorTracker() {
  const pathname = usePathname();
  const firstPageLoad = useRef(true);

  useEffect(() => {
    if (!PUBLIC_ROUTES.has(pathname) || analyticsOptedOut()) return;

    const referrer = firstPageLoad.current ? document.referrer : "";
    firstPageLoad.current = false;
    const pageViewReady = recordEvent("page_view", pathname, undefined, referrer);

    const handleClick = (event: MouseEvent) => {
      if (!(event.target instanceof Element)) return;
      const tracked = event.target.closest<HTMLElement>("[data-anerp-event]");
      const eventName = tracked?.dataset.anerpEvent;
      if (!eventName || !ALLOWED_EVENTS.has(eventName)) return;

      void pageViewReady
        .then(() => recordEvent("cta_click", pathname, eventName))
        .catch(() => undefined);
    };

    const heartbeat = () => {
      if (document.visibilityState === "visible") {
        void recordEvent("heartbeat", pathname);
      }
    };

    document.addEventListener("click", handleClick, true);
    document.addEventListener("visibilitychange", heartbeat);
    const heartbeatTimer = window.setInterval(heartbeat, 60_000);

    return () => {
      document.removeEventListener("click", handleClick, true);
      document.removeEventListener("visibilitychange", heartbeat);
      window.clearInterval(heartbeatTimer);
    };
  }, [pathname]);

  return null;
}
