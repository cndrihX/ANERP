"use client";

import { FormEvent, useEffect, useState } from "react";
import { getSession, signIn, signOut } from "next-auth/react";
import { useRouter } from "next/navigation";
import { TurnstileWidget } from "@/components/TurnstileWidget";
import { ArrowRight, LoaderCircle, LockKeyhole } from "lucide-react";

function GoogleMark() {
  return (
    <svg aria-hidden="true" viewBox="0 0 48 48" className="h-5 w-5 shrink-0">
      <path fill="#FFC107" d="M43.6 24.5c0-1.4-.1-2.8-.4-4.1H24v7.8h11a9.4 9.4 0 0 1-4.1 6.2v5.1h6.7c3.9-3.6 6-8.9 6-15Z"/>
      <path fill="#FF3D00" d="M24 44c5.5 0 10.1-1.8 13.5-4.9l-6.7-5.1c-1.8 1.2-4.1 1.9-6.8 1.9-5.2 0-9.7-3.5-11.3-8.1H5.8v5.2A20 20 0 0 0 24 44Z"/>
      <path fill="#4CAF50" d="M12.7 27.8a12 12 0 0 1 0-7.6V15H5.8a20 20 0 0 0 0 18l6.9-5.2Z"/>
      <path fill="#1976D2" d="M24 12.1c3 0 5.7 1 7.8 3.1l5.8-5.8C34.1 6.1 29.5 4 24 4A20 20 0 0 0 5.8 15l6.9 5.2C14.3 15.6 18.8 12.1 24 12.1Z"/>
    </svg>
  );
}

function LinkedInMark() {
  return (
    <svg aria-hidden="true" viewBox="0 0 24 24" className="h-5 w-5 shrink-0 fill-current">
      <path d="M20.45 20.45h-3.56v-5.57c0-1.33-.03-3.04-1.85-3.04-1.85 0-2.13 1.44-2.13 2.94v5.67H9.36V9h3.41v1.56h.05c.47-.9 1.63-1.85 3.35-1.85 3.58 0 4.24 2.36 4.24 5.43v6.31ZM5.34 7.43a2.06 2.06 0 1 1 0-4.12 2.06 2.06 0 0 1 0 4.12ZM7.12 20.45H3.56V9h3.56v11.45ZM22.23 0H1.77C.79 0 0 .77 0 1.72v20.56C0 23.23.79 24 1.77 24h20.45c.98 0 1.78-.77 1.78-1.72V1.72C24 .77 23.2 0 22.23 0Z"/>
    </svg>
  );
}

export type SignInAudience = "demo" | "portal" | "platform";

const destinationByAudience: Record<SignInAudience, string> = {
  demo: "/dashboard",
  portal: "/portal",
  platform: "/platform",
};

const audienceLabel: Record<SignInAudience, string> = {
  demo: "evaluation workspace",
  portal: "customer portal",
  platform: "platform administration",
};

export function SignInForm({ googleEnabled, linkedinEnabled, audience, callbackUrl }: {
  googleEnabled: boolean;
  linkedinEnabled: boolean;
  audience: SignInAudience;
  callbackUrl?: string;
}) {
  const router = useRouter();
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [captchaToken, setCaptchaToken] = useState("");
  const [captchaRequired, setCaptchaRequired] = useState(false);
  const [captchaResetKey, setCaptchaResetKey] = useState(0);
  const [authPolicy, setAuthPolicy] = useState({ credentialsEnabled: true, googleEnabled, linkedinEnabled });
  useEffect(() => {
    let live = true;
    fetch("/api/public/runtime-settings", { cache: "no-store" })
      .then(async response => response.ok ? response.json() : null)
      .then(data => {
        if (live && data?.auth) setAuthPolicy({
          credentialsEnabled: data.auth.credentialsEnabled !== false,
          googleEnabled: Boolean(data.auth.googleEnabled) && googleEnabled,
          linkedinEnabled: Boolean(data.auth.linkedinEnabled) && linkedinEnabled,
        });
      })
      .catch(() => undefined);
    return () => { live = false; };
  }, [googleEnabled, linkedinEnabled]);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (captchaRequired && !captchaToken) {
      setError("Complete the security check before signing in.");
      return;
    }
    setBusy(true);
    setError("");
    try {
      const destination = audience === "portal" && callbackUrl?.startsWith("/portal/") ? callbackUrl : destinationByAudience[audience];
      const result = await signIn("credentials", {
        email: email.trim(),
        password,
        turnstileToken: captchaToken,
        redirect: false,
        callbackUrl: destination,
      });
      if (result?.error) {
        setError("Sign-in failed. Check your details and complete the security check again.");
        return;
      }
      const session = await getSession();
      const allowed = audience === "demo"
        ? Boolean(session?.user?.isDemo)
        : audience === "portal"
          ? Boolean(session?.user?.isPortalUser)
          : Boolean(session?.user?.isPlatformUser);
      if (!allowed) {
        await signOut({ redirect: false });
        setError("This account does not belong to the " + audienceLabel[audience] + ". Use the separate sign-in route for your account type.");
        return;
      }
      router.replace(destination);
      router.refresh();
    } catch {
      setError("Sign-in could not be completed. Please try again.");
    } finally {
      setBusy(false);
      setCaptchaToken("");
      setCaptchaResetKey((value) => value + 1);
    }
  }

  async function startSocialLogin(provider: "google" | "linkedin") {
    if (captchaRequired && !captchaToken) {
      setError("Complete the security check before continuing.");
      return;
    }
    setBusy(true);
    setError("");
    try {
      if (captchaRequired) {
        const response = await fetch("/api/security/turnstile/verify", {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ token: captchaToken }),
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || "Security verification failed.");
      }
      setCaptchaToken("");
      setCaptchaResetKey((value) => value + 1);
      await signIn(provider, { callbackUrl: "/dashboard" });
    } catch (error) {
      setError(error instanceof Error ? error.message : "Security verification failed.");
      setCaptchaToken("");
      setCaptchaResetKey((value) => value + 1);
      setBusy(false);
    }
  }

  return (
    <div className="space-y-5">
      <form onSubmit={submit} className="space-y-4">
        <label className="block">
          <span className="mb-2 block text-sm font-medium text-slate-700">{audience === "platform" ? "Platform administrator email" : "Work email"}</span>
          <input value={email} onChange={(e) => setEmail(e.target.value)} type="email" required autoComplete="username"
            className="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none transition focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10" />
        </label>
        <label className="block">
          <span className="mb-2 flex items-center justify-between text-sm font-medium text-slate-700">
            Password <span className="text-xs font-normal text-slate-400">{audience === "demo" ? "Read-only evaluation" : audience === "portal" ? "Company account" : "Platform staff"}</span>
          </span>
          <input value={password} onChange={(e) => setPassword(e.target.value)} type="password" required autoComplete="current-password"
            className="w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none transition focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10" />
        </label>
        <div className="rounded-xl border border-slate-200 bg-slate-50 p-3">
          <p className="mb-2 text-[11px] font-semibold text-slate-600">Security verification</p>
          <TurnstileWidget onToken={setCaptchaToken} onEnabledChange={setCaptchaRequired} resetKey={captchaResetKey} />
        </div>
        {error && <p role="alert" className="rounded-xl bg-rose-50 px-3 py-2.5 text-sm text-rose-700">{error}</p>}
        <button disabled={busy || (audience !== "platform" && !authPolicy.credentialsEnabled) || (captchaRequired && !captchaToken)} className="flex w-full items-center justify-center gap-2 rounded-full bg-blue-600 px-5 py-3.5 text-sm font-semibold text-white shadow-lg shadow-blue-600/20 transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-60">
          {busy ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <LockKeyhole className="h-4 w-4" />}
          {busy ? "Signing in…" : "Sign in to ANERP"}
          {!busy && <ArrowRight className="h-4 w-4" />}
        </button>
      </form>

      {audience === "demo" && <>
      <div className="flex items-center gap-3 text-[11px] font-medium uppercase tracking-[.14em] text-slate-400">
        <div className="h-px flex-1 bg-slate-200" /> Or continue with <div className="h-px flex-1 bg-slate-200" />
      </div>

      <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <button type="button" disabled={!authPolicy.googleEnabled || busy || (captchaRequired && !captchaToken)} onClick={() => void startSocialLogin("google")}
          title={authPolicy.googleEnabled ? "Continue with Google" : "Google sign-in is disabled or not configured"}
          className="flex min-h-12 items-center justify-center gap-2.5 rounded-full border border-[#111827] bg-[#111827] px-4 py-3 text-sm font-semibold text-white transition hover:bg-black disabled:cursor-not-allowed disabled:opacity-80">
          <GoogleMark /> Google
        </button>
        <button type="button" disabled={!authPolicy.linkedinEnabled || busy || (captchaRequired && !captchaToken)} onClick={() => void startSocialLogin("linkedin")}
          title={authPolicy.linkedinEnabled ? "Continue with LinkedIn" : "LinkedIn sign-in is disabled or not configured"}
          className="flex min-h-12 items-center justify-center gap-2.5 rounded-full border border-[#0A66C2] bg-[#0A66C2] px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#004182] disabled:cursor-not-allowed disabled:opacity-80">
          <LinkedInMark /> LinkedIn
        </button>
      </div>
      {(!authPolicy.googleEnabled || !authPolicy.linkedinEnabled || !authPolicy.credentialsEnabled) && (
        <p className="text-xs leading-5 text-slate-500">
          {[
            !authPolicy.googleEnabled ? "Google sign-in is disabled or not configured" : "",
            !authPolicy.linkedinEnabled ? "LinkedIn sign-in is disabled or not configured" : "",
          ].filter(Boolean).join(" · ")}. Password sign-in remains available for the demo accounts.
        </p>
      )}
      </>}
    </div>
  );
}
