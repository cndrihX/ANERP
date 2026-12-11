"use client";

import { useEffect, useRef, useState } from "react";

type TurnstileOptions = {
  sitekey: string;
  action?: string;
  theme?: "light" | "dark" | "auto";
  callback: (token: string) => void;
  "expired-callback"?: () => void;
  "error-callback"?: () => void;
};

declare global {
  interface Window {
    turnstile?: {
      render: (container: HTMLElement, options: TurnstileOptions) => string;
      remove: (widgetId: string) => void;
    };
  }
}

const envSiteKey = process.env.NEXT_PUBLIC_TURNSTILE_SITE_KEY || "";
export const turnstileEnabled = Boolean(envSiteKey);

export function TurnstileWidget({
  onToken,
  onEnabledChange,
  resetKey = 0,
  theme = "light",
}: {
  onToken: (token: string) => void;
  onEnabledChange?: (enabled: boolean) => void;
  resetKey?: number;
  theme?: "light" | "dark" | "auto";
}) {
  const containerRef = useRef<HTMLDivElement>(null);
  const onTokenRef = useRef(onToken);
  const [siteKey, setSiteKey] = useState(envSiteKey);
  const [required, setRequired] = useState(Boolean(envSiteKey));
  const [configReady, setConfigReady] = useState(false);
  const [loadError, setLoadError] = useState(false);

  useEffect(() => { onTokenRef.current = onToken; }, [onToken]);

  useEffect(() => {
    let live = true;
    fetch("/api/public/runtime-settings", { cache: "no-store" })
      .then(async (response) => response.ok ? response.json() : null)
      .then((data) => {
        if (!live || !data?.verification) return;
        const enabled = Boolean(data.verification.enabled && data.verification.siteKey);
        setSiteKey(enabled ? String(data.verification.siteKey) : "");
        setRequired(enabled);
        onEnabledChange?.(enabled);
        if (!enabled) onTokenRef.current("");
      })
      .catch(() => {
        if (live) {
          setSiteKey(envSiteKey);
          setRequired(Boolean(envSiteKey));
          onEnabledChange?.(Boolean(envSiteKey));
        }
      })
      .finally(() => { if (live) setConfigReady(true); });
    return () => { live = false; };
  }, [onEnabledChange]);

  useEffect(() => {
    if (!configReady || !required || !siteKey) {
      onTokenRef.current("");
      return;
    }
    let disposed = false;
    let widgetId: string | undefined;
    let script: HTMLScriptElement | null = null;
    const mount = () => {
      if (disposed || !window.turnstile || !containerRef.current || widgetId) return;
      try {
        widgetId = window.turnstile.render(containerRef.current, {
          sitekey: siteKey,
          action: "anerp_form",
          theme,
          callback: (token) => onTokenRef.current(token),
          "expired-callback": () => onTokenRef.current(""),
          "error-callback": () => { onTokenRef.current(""); setLoadError(true); },
        });
      } catch {
        setLoadError(true);
        onTokenRef.current("");
      }
    };
    const onScriptLoad = () => { if (script) script.dataset.loaded = "true"; mount(); };
    const onScriptError = () => { setLoadError(true); onTokenRef.current(""); };
    setLoadError(false);
    if (window.turnstile) mount();
    else {
      script = document.getElementById("anerp-turnstile-script") as HTMLScriptElement | null;
      if (!script) {
        script = document.createElement("script");
        script.id = "anerp-turnstile-script";
        script.src = "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";
        script.async = true;
        script.defer = true;
      }
      script.addEventListener("load", onScriptLoad);
      script.addEventListener("error", onScriptError);
      if (!script.isConnected) document.head.appendChild(script);
      else if (script.dataset.loaded === "true") mount();
    }
    return () => {
      disposed = true;
      script?.removeEventListener("load", onScriptLoad);
      script?.removeEventListener("error", onScriptError);
      if (widgetId && window.turnstile) {
        try { window.turnstile.remove(widgetId); } catch { /* Widget can expire before cleanup. */ }
      }
    };
  }, [configReady, required, siteKey, resetKey, theme]);

  if (!configReady) return <p role="status" className="text-xs leading-5 text-slate-500">Loading security verification…</p>;
  if (!required || !siteKey) {
    return <p role="status" className="text-xs leading-5 text-slate-500">Bot verification is disabled by the platform administrator.</p>;
  }
  return (
    <div className="space-y-2">
      <div ref={containerRef} className="min-h-[66px]" />
      {loadError && <p role="alert" className="text-xs text-rose-600">The security check could not load. Check your connection and reload the page.</p>}
      <p className="text-[10px] leading-4 text-slate-500">Protected by Cloudflare Turnstile.</p>
    </div>
  );
}
