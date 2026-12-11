"use client";

import { useEffect, useMemo, useState } from "react";
import type { InputHTMLAttributes, ReactNode, SelectHTMLAttributes, TextareaHTMLAttributes } from "react";
import {
  AlertTriangle, CheckCircle2, ChevronRight, Copy, CreditCard, Globe,
  KeyRound, LoaderCircle, LockKeyhole, Mail, Package, RefreshCw, Save, Send, ShieldCheck,
} from "lucide-react";

type Section = "website" | "smtp" | "auth" | "verification" | "payments" | "api" | "ova";

type RuntimeForm = {
  website: {
    siteName: string; announcementEnabled: boolean; announcementMessage: string;
    analyticsEnabled: boolean; trafficRetentionDays: number;
  };
  smtp: {
    enabled: boolean; host: string; port: number; secure: boolean; username: string;
    password: string; passwordConfigured?: boolean; fromName: string; fromEmail: string;
  };
  auth: {
    credentialsEnabled: boolean; googleEnabled: boolean; linkedinEnabled: boolean;
    sessionMaxAgeHours: number; googleConfigured?: boolean; linkedinConfigured?: boolean;
    licenseSigningConfigured?: boolean; licenseHashConfigured?: boolean;
    platformEncryptionConfigured?: boolean; authSecretConfigured?: boolean;
  };
  verification: {
    enabled: boolean; provider: string; siteKey: string; secret: string;
    secretConfigured?: boolean; allowedHostnames: string[]; failClosed: boolean;
  };
  payments: {
    stripeEnabled: boolean; stripeMode: "test" | "live"; stripeSecretConfigured?: boolean;
    stripeWebhookSecretConfigured?: boolean; paypalEnabled: boolean; paypalMode: "sandbox" | "live";
    paypalClientIdConfigured?: boolean; paypalClientSecretConfigured?: boolean; paypalWebhookIdConfigured?: boolean;
  };
  ova: {
    updateChannel: "stable" | "beta"; latestVersion: string; releaseNotes: string;
    downloadUrl: string; sha256: string; updateCheckIntervalHours: number;
    noticeEnabled: boolean; noticeMessage: string;
  };
};

type ApiKey = {
  id: string; name: string; prefix: string; scopes: string[];
  createdAt: string; expiresAt: string; lastUsedAt: string | null; revokedAt: string | null;
};

type Installation = {
  installation_id: string; server_version: string | null; last_seen_at: string | null;
  deactivated_at: string | null; license_status: string; company_name: string;
};

const initial: RuntimeForm = {
  website: { siteName: "ANERP", announcementEnabled: false, announcementMessage: "", analyticsEnabled: true, trafficRetentionDays: 180 },
  smtp: { enabled: false, host: "", port: 587, secure: false, username: "", password: "", fromName: "ANERP", fromEmail: "" },
  auth: { credentialsEnabled: true, googleEnabled: true, linkedinEnabled: true, sessionMaxAgeHours: 8 },
  verification: { enabled: false, provider: "cloudflare-turnstile", siteKey: "", secret: "", allowedHostnames: [], failClosed: true },
  payments: { stripeEnabled: false, stripeMode: "test", paypalEnabled: false, paypalMode: "sandbox" },
  ova: { updateChannel: "stable", latestVersion: "", releaseNotes: "", downloadUrl: "", sha256: "", updateCheckIntervalHours: 24, noticeEnabled: false, noticeMessage: "" },
};

const sectionItems: { id: Section; label: string; description: string; icon: typeof Globe }[] = [
  { id: "website", label: "Website", description: "Public site, announcements and analytics", icon: Globe },
  { id: "smtp", label: "Email / SMTP", description: "Outgoing mail transport and testing", icon: Mail },
  { id: "auth", label: "Authentication", description: "Login methods and session policy", icon: LockKeyhole },
  { id: "verification", label: "Verification", description: "Cloudflare Turnstile / CAPTCHA", icon: ShieldCheck },
  { id: "payments", label: "Payments", description: "Stripe and PayPal credentials", icon: CreditCard },
  { id: "api", label: "API keys", description: "Issue, inspect and revoke integration keys", icon: KeyRound },
  { id: "ova", label: "OVA software", description: "Release manifest, notices and installations", icon: Package },
];

function Field({ label, hint, children }: { label: string; hint?: string; children: ReactNode }) {
  return <label className="block min-w-0"><span className="mb-1.5 block text-[11px] font-semibold text-slate-300">{label}</span>{children}{hint && <span className="mt-1.5 block text-[10px] leading-4 text-slate-500">{hint}</span>}</label>;
}

function Input(props: InputHTMLAttributes<HTMLInputElement>) {
  return <input {...props} className={"platform-input mt-0 w-full min-w-0 " + (props.className || "")} />;
}

function Textarea(props: TextareaHTMLAttributes<HTMLTextAreaElement>) {
  return <textarea {...props} className={"platform-input mt-0 min-h-24 w-full min-w-0 resize-y " + (props.className || "")} />;
}

function Select(props: SelectHTMLAttributes<HTMLSelectElement>) {
  return <select {...props} className={"platform-input mt-0 w-full min-w-0 " + (props.className || "")}>{props.children}</select>;
}

function Switch({ label, description, checked, onChange }: { label: string; description?: string; checked: boolean; onChange: (value: boolean) => void }) {
  return <label className="flex cursor-pointer items-start justify-between gap-4 rounded-xl bg-white/[.035] px-4 py-3">
    <span className="min-w-0"><span className="block text-xs font-semibold text-slate-200">{label}</span>{description && <span className="mt-1 block text-[10px] leading-4 text-slate-500">{description}</span>}</span>
    <input type="checkbox" checked={checked} onChange={e => onChange(e.target.checked)} className="mt-0.5 h-4 w-4 shrink-0 accent-blue-500" />
  </label>;
}

function StatusLine({ ok, label }: { ok: boolean; label: string }) {
  return <span className={"inline-flex items-center gap-1.5 text-[10px] " + (ok ? "text-blue-300" : "text-amber-300")}>
    {ok ? <CheckCircle2 className="h-3.5 w-3.5" /> : <AlertTriangle className="h-3.5 w-3.5" />}{label}
  </span>;
}

function PanelCard({ title, description, children }: { title: string; description?: string; children?: ReactNode }) {
  return <section className="platform-card space-y-4">
    <div><h2 className="text-sm font-semibold text-white">{title}</h2>{description && <p className="mt-1 text-[11px] leading-5 text-slate-500">{description}</p>}</div>
    {children}
  </section>;
}

export function PlatformSettingsPanel() {
  const [active, setActive] = useState<Section>("website");
  const [form, setForm] = useState<RuntimeForm>(initial);
  const [apiKeys, setApiKeys] = useState<ApiKey[]>([]);
  const [installations, setInstallations] = useState<Installation[]>([]);
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [testRecipient, setTestRecipient] = useState("");
  const [keyName, setKeyName] = useState("OVA installation monitoring");
  const [keyExpiry, setKeyExpiry] = useState(90);
  const [generatedSecret, setGeneratedSecret] = useState("");
  const [environment, setEnvironment] = useState<Record<string, boolean>>({});

  async function load() {
    setLoading(true);
    setError("");
    try {
      const response = await fetch("/api/platform/settings", { cache: "no-store" });
      const data = await response.json();
      if (!response.ok) throw new Error(data.error || "System settings could not be loaded.");
      setForm({ ...initial, ...(data.settings || {}) });
      setApiKeys(data.apiKeys || []);
      setInstallations(data.installations || []);
      setEnvironment({
        google: Boolean(data.settings?.auth?.googleConfigured),
        linkedin: Boolean(data.settings?.auth?.linkedinConfigured),
        licenseSigning: Boolean(data.settings?.auth?.licenseSigningConfigured),
        licenseHash: Boolean(data.settings?.auth?.licenseHashConfigured),
        encryption: Boolean(data.settings?.auth?.platformEncryptionConfigured),
        authSecret: Boolean(data.settings?.auth?.authSecretConfigured),
      });
    } catch (e) {
      setError(e instanceof Error ? e.message : "Settings could not be loaded.");
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => { void load(); }, []);

  function patch<K extends keyof RuntimeForm>(section: K, name: keyof RuntimeForm[K], value: unknown) {
    setForm(old => ({ ...old, [section]: { ...old[section], [name]: value } } as RuntimeForm));
  }

  async function save(section: Exclude<Section, "api">) {
    setBusy(true); setError(""); setNotice("");
    try {
      const response = await fetch("/api/platform/settings", {
        method: "PUT",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ section, settings: form[section] }),
      });
      const data = await response.json();
      if (!response.ok) throw new Error(data.error || "Settings could not be saved.");
      if (data.settings) setForm(old => ({ ...old, [section]: data.settings[section] } as RuntimeForm));
      setNotice(section === "ova" ? "OVA release policy published to the central service." : "Settings saved successfully.");
      await load();
    } catch (e) {
      setError(e instanceof Error ? e.message : "Settings could not be saved.");
    } finally {
      setBusy(false);
    }
  }

  async function testSmtp() {
    setBusy(true); setError(""); setNotice("");
    try {
      const response = await fetch("/api/platform/settings/test-email", {
        method: "POST", headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ recipient: testRecipient }),
      });
      const data = await response.json();
      if (!response.ok) throw new Error(data.error || "SMTP test failed.");
      setNotice(data.message || "Test email sent.");
    } catch (e) {
      setError(e instanceof Error ? e.message : "SMTP test failed.");
    } finally { setBusy(false); }
  }

  async function generateKey() {
    setBusy(true); setError(""); setNotice(""); setGeneratedSecret("");
    try {
      const response = await fetch("/api/platform/settings/api-keys", {
        method: "POST", headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ name: keyName, scopes: ["installations:read"], expiryDays: keyExpiry }),
      });
      const data = await response.json();
      if (!response.ok) throw new Error(data.error || "API key generation failed.");
      setGeneratedSecret(data.secret || "");
      setNotice("New API key generated. Copy the secret now; it will not be shown again.");
      await load();
    } catch (e) { setError(e instanceof Error ? e.message : "API key generation failed."); }
    finally { setBusy(false); }
  }

  async function revokeKey(key: ApiKey) {
    if (!window.confirm("Revoke the API key '" + key.name + "'? Any integration using it will stop working.")) return;
    setBusy(true); setError(""); setNotice("");
    try {
      const response = await fetch("/api/platform/settings/api-keys/" + key.id, {
        method: "PATCH", headers: { "Content-Type": "application/json" }, body: JSON.stringify({ action: "revoke" }),
      });
      const data = await response.json();
      if (!response.ok) throw new Error(data.error || "API key could not be revoked.");
      setNotice("API key revoked.");
      await load();
    } catch (e) { setError(e instanceof Error ? e.message : "API key could not be revoked."); }
    finally { setBusy(false); }
  }

  async function copySecret() {
    try { await navigator.clipboard.writeText(generatedSecret); setNotice("API key copied to clipboard."); }
    catch { setError("Clipboard access is unavailable. Select and copy the displayed key manually."); }
  }

  const onlineCount = useMemo(() => installations.filter(item => !item.deactivated_at && item.license_status === "active").length, [installations]);

  return <div className="space-y-6">
    <div className="flex flex-wrap items-end justify-between gap-3">
      <div>
        <p className="marketing-eyebrow">Global platform configuration</p>
        <h1 className="mt-3 text-2xl font-semibold tracking-tight text-white">System settings.</h1>
        <p className="mt-2 max-w-[760px] text-xs leading-6 text-slate-400">Manage the public website, platform services, security and the OVA release policy from one administrator workspace.</p>
      </div>
      <button type="button" onClick={() => void load()} disabled={loading || busy} className="inline-flex min-h-9 items-center gap-2 rounded-full bg-white/[.06] px-4 text-[10px] font-semibold text-slate-300 hover:bg-white/10 disabled:opacity-50"><RefreshCw className={"h-3.5 w-3.5 " + (loading ? "animate-spin" : "")} /> Refresh</button>
    </div>

    {error && <p role="alert" className="rounded-xl bg-rose-500/10 px-4 py-3 text-xs text-rose-200">{error}</p>}
    {notice && <p role="status" className="rounded-xl bg-blue-500/10 px-4 py-3 text-xs text-blue-200">{notice}</p>}

    <div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
      <div className="platform-card"><span className="text-[10px] text-slate-500">Active OVA installations</span><strong className="mt-2 block text-2xl text-white">{onlineCount}</strong><p className="mt-1 text-[10px] text-slate-500">Currently licensed and not deactivated</p></div>
      <div className="platform-card"><span className="text-[10px] text-slate-500">Platform API keys</span><strong className="mt-2 block text-2xl text-white">{apiKeys.filter(key => !key.revokedAt && new Date(key.expiresAt).getTime() > Date.now()).length}</strong><p className="mt-1 text-[10px] text-slate-500">Live, unexpired integration keys</p></div>
      <div className="platform-card"><span className="text-[10px] text-slate-500">CAPTCHA</span><strong className="mt-2 block text-sm text-white">{form.verification.enabled ? "Enabled" : "Disabled"}</strong><p className="mt-1 text-[10px] text-slate-500">{form.verification.siteKey ? "Site key configured" : "Site key missing"}</p></div>
      <div className="platform-card"><span className="text-[10px] text-slate-500">Outgoing email</span><strong className="mt-2 block text-sm text-white">{form.smtp.enabled ? "SMTP enabled" : "SMTP disabled"}</strong><p className="mt-1 text-[10px] text-slate-500">{form.smtp.host || "No SMTP host configured"}</p></div>
    </div>

    <div className="grid gap-5 lg:grid-cols-[230px_minmax(0,1fr)]">
      <nav aria-label="System setting sections" className="platform-card h-fit space-y-1 p-2">
        {sectionItems.map(item => {
          const Icon = item.icon;
          return <button key={item.id} type="button" onClick={() => { setActive(item.id); setError(""); setNotice(""); }}
            className={"flex w-full items-center gap-3 rounded-xl px-3 py-3 text-left transition " + (active === item.id ? "bg-blue-600 text-white" : "text-slate-400 hover:bg-white/[.05] hover:text-white")}>
            <Icon className="h-4 w-4 shrink-0" /><span className="min-w-0 flex-1"><span className="block text-[11px] font-semibold">{item.label}</span><span className={"mt-0.5 block text-[9px] " + (active === item.id ? "text-blue-100" : "text-slate-500")}>{item.description}</span></span><ChevronRight className="h-3.5 w-3.5 shrink-0 opacity-60" />
          </button>;
        })}
      </nav>

      <div className="min-w-0 space-y-4">
        {loading && <div className="platform-card flex items-center gap-2 text-xs text-slate-400"><LoaderCircle className="h-4 w-4 animate-spin" /> Loading system configuration…</div>}

        {!loading && active === "website" && <>
          <PanelCard title="Public website controls" description="These controls affect the public ANERP site without changing the ERP customer database.">
            <div className="grid gap-3 sm:grid-cols-2">
              <Field label="Site name"><Input value={form.website.siteName} maxLength={100} onChange={e => patch("website", "siteName", e.target.value)} /></Field>
              <Field label="Traffic retention">
                <Select value={form.website.trafficRetentionDays} onChange={e => patch("website", "trafficRetentionDays", Number(e.target.value))}>
                  <option value={30}>30 days</option><option value={90}>90 days</option><option value={180}>180 days</option><option value={365}>365 days</option>
                </Select>
              </Field>
            </div>
            <Switch label="Website announcement" description="Show a dismissible notice across the public site." checked={form.website.announcementEnabled} onChange={v => patch("website", "announcementEnabled", v)} />
            <Field label="Announcement text"><Textarea value={form.website.announcementMessage} maxLength={600} onChange={e => patch("website", "announcementMessage", e.target.value)} placeholder="Maintenance notice, release announcement or service update…" /></Field>
            <Switch label="Website analytics" description="Enable first-party, privacy-conscious visitor and CTA event collection." checked={form.website.analyticsEnabled} onChange={v => patch("website", "analyticsEnabled", v)} />
            <div className="flex justify-end"><button onClick={() => void save("website")} disabled={busy} className="platform-primary-btn"><Save className="h-3.5 w-3.5" /> Save website settings</button></div>
          </PanelCard>
          <PanelCard title="Public-site scope" description="The existing site content and page layouts remain source-controlled. Runtime settings control announcements and selected public services; page copy and layout changes are deployed through the website release.">
            <div className="grid gap-2 sm:grid-cols-2">
              <StatusLine ok={form.website.analyticsEnabled} label={form.website.analyticsEnabled ? "Analytics collection enabled" : "Analytics collection disabled"} />
              <StatusLine ok={form.website.announcementEnabled} label={form.website.announcementEnabled ? "Announcement is public" : "No public announcement"} />
            </div>
          </PanelCard>
        </>}

        {!loading && active === "smtp" && <>
          <PanelCard title="SMTP transport" description="Credentials are encrypted at rest. A blank password keeps the previously saved password unchanged.">
            <Switch label="Enable platform SMTP" description="Enable this SMTP profile for the platform mail test service." checked={form.smtp.enabled} onChange={v => patch("smtp", "enabled", v)} />
            <div className="grid gap-3 sm:grid-cols-2">
              <Field label="SMTP host"><Input autoComplete="off" value={form.smtp.host} onChange={e => patch("smtp", "host", e.target.value)} placeholder="smtp.example.com" /></Field>
              <Field label="Port"><Input type="number" min={1} max={65535} value={form.smtp.port} onChange={e => patch("smtp", "port", Number(e.target.value))} /></Field>
              <Field label="Username"><Input autoComplete="off" value={form.smtp.username} onChange={e => patch("smtp", "username", e.target.value)} /></Field>
              <Field label="Password" hint={form.smtp.passwordConfigured ? "A password is stored. Enter a new value only to replace it." : "No SMTP password has been saved."}><Input type="password" autoComplete="new-password" value={form.smtp.password} onChange={e => patch("smtp", "password", e.target.value)} placeholder={form.smtp.passwordConfigured ? "Saved password · leave blank to keep" : "SMTP password"} /></Field>
              <Field label="Sender name"><Input value={form.smtp.fromName} onChange={e => patch("smtp", "fromName", e.target.value)} /></Field>
              <Field label="Sender email"><Input type="email" value={form.smtp.fromEmail} onChange={e => patch("smtp", "fromEmail", e.target.value)} placeholder="system@example.com" /></Field>
            </div>
            <Switch label="Use implicit TLS" description="Enable this for SMTP services that expect TLS from connection start, commonly port 465." checked={form.smtp.secure} onChange={v => patch("smtp", "secure", v)} />
            <div className="flex flex-wrap items-end gap-2">
              <div className="min-w-[220px] flex-1"><Field label="Test recipient"><Input type="email" value={testRecipient} onChange={e => setTestRecipient(e.target.value)} placeholder="admin@example.com" /></Field></div>
              <button onClick={() => void testSmtp()} disabled={busy || !form.smtp.enabled || !testRecipient} className="platform-secondary-btn"><Send className="h-3.5 w-3.5" /> Test SMTP</button>
              <button onClick={() => void save("smtp")} disabled={busy} className="platform-primary-btn"><Save className="h-3.5 w-3.5" /> Save SMTP</button>
            </div>
          </PanelCard>
          <PanelCard title="Mail-service boundary" description="The SMTP connection test is live. Current site workflows do not yet route every notification, password reset or OVA customer message through this central profile; those mail templates and delivery events must be connected before treating SMTP as the universal mail service." />
        </>}

        {!loading && active === "auth" && <>
          <PanelCard title="Authentication policy" description="These switches are enforced by the authentication callbacks. Changes apply immediately to new sign-in attempts.">
            <Switch label="Company and demo email/password sign-in" description="Disable customer portal and evaluation-workspace credentials. Platform staff sign-in remains available as a recovery path." checked={form.auth.credentialsEnabled} onChange={v => patch("auth", "credentialsEnabled", v)} />
            <Switch label="Google sign-in" description={environment.google ? "Google OAuth credentials are configured in the deployment environment." : "Google OAuth client ID and secret must still be provided as deployment environment variables."} checked={form.auth.googleEnabled} onChange={v => patch("auth", "googleEnabled", v)} />
            <Switch label="LinkedIn sign-in" description={environment.linkedin ? "LinkedIn OAuth credentials are configured in the deployment environment." : "LinkedIn OAuth client ID and secret must still be provided as deployment environment variables."} checked={form.auth.linkedinEnabled} onChange={v => patch("auth", "linkedinEnabled", v)} />
            <Field label="Maximum session lifetime (hours)" hint="The platform checks the stored token age against this value and invalidates expired sessions."><Input type="number" min={1} max={24} value={form.auth.sessionMaxAgeHours} onChange={e => patch("auth", "sessionMaxAgeHours", Number(e.target.value))} /></Field>
            <div className="flex justify-end"><button onClick={() => void save("auth")} disabled={busy} className="platform-primary-btn"><Save className="h-3.5 w-3.5" /> Save authentication settings</button></div>
          </PanelCard>
          <PanelCard title="Deployment-managed security keys" description="Core signing and encryption material is intentionally not regenerated from a browser settings page. Change it through a controlled deployment and planned key rotation procedure.">
            <div className="grid gap-2 sm:grid-cols-2">
              <StatusLine ok={environment.authSecret} label="Authentication secret" />
              <StatusLine ok={environment.licenseSigning} label="OVA licence signing key" />
              <StatusLine ok={environment.licenseHash} label="Platform hashing secret" />
              <StatusLine ok={environment.encryption} label="Platform encryption key" />
            </div>
          </PanelCard>
        </>}

        {!loading && active === "verification" && <>
          <PanelCard title="Human verification" description="The current website uses Cloudflare Turnstile. The public site key is delivered to the browser; the secret remains encrypted on the server.">
            <Switch label="Require CAPTCHA for protected forms" description="When enabled, server-side verification rejects missing, expired or invalid tokens." checked={form.verification.enabled} onChange={v => patch("verification", "enabled", v)} />
            <Field label="Public site key"><Input value={form.verification.siteKey} onChange={e => patch("verification", "siteKey", e.target.value)} /></Field>
            <Field label="Private secret key" hint={form.verification.secretConfigured ? "A secret is stored. Leave blank to keep it." : "Enter the Turnstile secret key."}><Input type="password" autoComplete="new-password" value={form.verification.secret} onChange={e => patch("verification", "secret", e.target.value)} placeholder={form.verification.secretConfigured ? "Saved secret · leave blank to keep" : "Turnstile secret key"} /></Field>
            <Field label="Allowed hostnames" hint="Comma-separated exact hostnames; leave blank to accept any hostname returned by Turnstile."><Input value={form.verification.allowedHostnames.join(", ")} onChange={e => patch("verification", "allowedHostnames", e.target.value.split(",").map(v => v.trim()).filter(Boolean))} placeholder="anerp-preview.vercel.app, example.com" /></Field>
            <Switch label="Fail closed" description="The verification provider must confirm success before protected submissions can continue." checked={form.verification.failClosed} onChange={v => patch("verification", "failClosed", v)} />
            <div className="flex justify-end"><button onClick={() => void save("verification")} disabled={busy} className="platform-primary-btn"><Save className="h-3.5 w-3.5" /> Save verification settings</button></div>
          </PanelCard>
          <PanelCard title="Verification coverage" description="Credentials sign-in, social sign-in proof, demo access requests and initial platform bootstrap are already wired to the Turnstile verification service." />
        </>}

        {!loading && active === "payments" && <>
          <PanelCard title="Stripe" description="The secret API key and webhook signing secret are encrypted and never returned to the browser.">
            <Switch label="Enable Stripe checkout" checked={form.payments.stripeEnabled} onChange={v => patch("payments", "stripeEnabled", v)} />
            <Field label="Environment"><Select value={form.payments.stripeMode} onChange={e => patch("payments", "stripeMode", e.target.value)}><option value="test">Test</option><option value="live">Live</option></Select></Field>
            <Field label="Stripe secret key" hint={form.payments.stripeSecretConfigured ? "A secret is stored; enter a value only to replace it." : "Not yet configured."}><Input type="password" autoComplete="new-password" value={String((form.payments as any).stripeSecretKey || "")} onChange={e => patch("payments", "stripeSecretKey" as any, e.target.value)} placeholder={form.payments.stripeSecretConfigured ? "Saved secret · leave blank to keep" : "sk_test_… / sk_live_…"} /></Field>
            <Field label="Webhook signing secret" hint={form.payments.stripeWebhookSecretConfigured ? "A webhook secret is stored; leave blank to keep it." : "Not yet configured."}><Input type="password" autoComplete="new-password" value={String((form.payments as any).stripeWebhookSecret || "")} onChange={e => patch("payments", "stripeWebhookSecret" as any, e.target.value)} placeholder="whsec_…" /></Field>
          </PanelCard>
          <PanelCard title="PayPal" description="Sandbox and live API credentials are separate. The webhook ID is not a secret, but must match the configured webhook in PayPal.">
            <Switch label="Enable PayPal checkout" checked={form.payments.paypalEnabled} onChange={v => patch("payments", "paypalEnabled", v)} />
            <Field label="Environment"><Select value={form.payments.paypalMode} onChange={e => patch("payments", "paypalMode", e.target.value)}><option value="sandbox">Sandbox</option><option value="live">Live</option></Select></Field>
            <Field label="Client ID"><Input value={String((form.payments as any).paypalClientId || "")} onChange={e => patch("payments", "paypalClientId" as any, e.target.value)} /></Field>
            <Field label="Client secret" hint={form.payments.paypalClientSecretConfigured ? "A secret is stored; leave blank to keep it." : "Not yet configured."}><Input type="password" autoComplete="new-password" value={String((form.payments as any).paypalClientSecret || "")} onChange={e => patch("payments", "paypalClientSecret" as any, e.target.value)} placeholder="Saved secret · leave blank to keep" /></Field>
            <Field label="Webhook ID"><Input value={String((form.payments as any).paypalWebhookId || "")} onChange={e => patch("payments", "paypalWebhookId" as any, e.target.value)} /></Field>
            <div className="flex justify-end"><button onClick={() => void save("payments")} disabled={busy} className="platform-primary-btn"><Save className="h-3.5 w-3.5" /> Save payment settings</button></div>
          </PanelCard>
        </>}

        {!loading && active === "api" && <>
          <PanelCard title="Generate an integration key" description="Issued keys are shown once, stored only as keyed hashes, expire automatically and can be revoked at any time. Current scope is intentionally read-only: installation monitoring.">
            <div className="grid gap-3 sm:grid-cols-[1fr_180px_auto] sm:items-end">
              <Field label="Key name"><Input value={keyName} onChange={e => setKeyName(e.target.value)} maxLength={100} /></Field>
              <Field label="Expiry"><Select value={keyExpiry} onChange={e => setKeyExpiry(Number(e.target.value))}><option value={30}>30 days</option><option value={90}>90 days</option><option value={365}>365 days</option></Select></Field>
              <button onClick={() => void generateKey()} disabled={busy || !keyName.trim()} className="platform-primary-btn"><KeyRound className="h-3.5 w-3.5" /> Generate key</button>
            </div>
            {generatedSecret && <div className="rounded-xl border border-blue-400/20 bg-blue-500/[.08] p-4">
              <p className="text-xs font-semibold text-blue-200">Copy this API key now — it will not be displayed again.</p>
              <div className="mt-2 flex flex-wrap items-center gap-2"><code className="min-w-0 flex-1 break-all rounded-lg bg-black/25 p-3 text-[11px] text-white">{generatedSecret}</code><button onClick={() => void copySecret()} className="platform-secondary-btn"><Copy className="h-3.5 w-3.5" /> Copy</button></div>
            </div>}
          </PanelCard>
          <PanelCard title="Issued API keys">
            {apiKeys.length === 0 ? <p className="text-xs text-slate-500">No integration keys have been issued.</p> : <div className="space-y-2">
              {apiKeys.map(key => {
                const expired = new Date(key.expiresAt).getTime() <= Date.now();
                return <div key={key.id} className="platform-list-row">
                  <div className="min-w-0 flex-1"><b>{key.name}</b><p>{key.prefix}… · {key.scopes.join(", ")} · expires {new Date(key.expiresAt).toLocaleDateString()}</p></div>
                  <span className="platform-badge">{key.revokedAt ? "revoked" : expired ? "expired" : "active"}</span>
                  {!key.revokedAt && !expired && <button onClick={() => void revokeKey(key)} disabled={busy} className="platform-mini-btn">Revoke</button>}
                </div>;
              })}
            </div>}
            <p className="text-[10px] leading-5 text-slate-500">Read-only endpoint: <code>/api/integrations/v1/installations</code> with a Bearer key. Do not embed these keys in public browser code.</p>
          </PanelCard>
        </>}

        {!loading && active === "ova" && <>
          <PanelCard title="OVA release policy" description="Publish the currently approved stable or beta release details and installation notices. The OVA reads this policy during its normal central licence validation.">
            <div className="grid gap-3 sm:grid-cols-2">
              <Field label="Update channel"><Select value={form.ova.updateChannel} onChange={e => patch("ova", "updateChannel", e.target.value)}><option value="stable">Stable</option><option value="beta">Beta</option></Select></Field>
              <Field label="Latest release version"><Input value={form.ova.latestVersion} onChange={e => patch("ova", "latestVersion", e.target.value)} placeholder="e.g. 1.4.0" /></Field>
              <Field label="Release download URL (HTTPS)"><Input value={form.ova.downloadUrl} onChange={e => patch("ova", "downloadUrl", e.target.value)} placeholder="https://releases.example.com/anerp.ova" /></Field>
              <Field label="SHA-256 checksum"><Input value={form.ova.sha256} onChange={e => patch("ova", "sha256", e.target.value)} placeholder="64 hexadecimal characters" /></Field>
              <Field label="Policy check interval (hours)"><Input type="number" min={1} max={168} value={form.ova.updateCheckIntervalHours} onChange={e => patch("ova", "updateCheckIntervalHours", Number(e.target.value))} /></Field>
            </div>
            <Field label="Release notes"><Textarea value={form.ova.releaseNotes} maxLength={2000} onChange={e => patch("ova", "releaseNotes", e.target.value)} placeholder="Summarise fixes and features in this release…" /></Field>
            <Switch label="Show OVA maintenance / release notice" checked={form.ova.noticeEnabled} onChange={v => patch("ova", "noticeEnabled", v)} />
            <Field label="OVA notice"><Textarea value={form.ova.noticeMessage} maxLength={600} onChange={e => patch("ova", "noticeMessage", e.target.value)} placeholder="A message shown on connected OVA dashboards…" /></Field>
            <div className="flex justify-end"><button onClick={() => void save("ova")} disabled={busy} className="platform-primary-btn"><Save className="h-3.5 w-3.5" /> Publish OVA policy</button></div>
          </PanelCard>
          <PanelCard title="Connected OVA installations" description="The list is based on the last central licensing validation recorded for each installation. It is not a live remote shell session.">
            <div className="flex flex-wrap items-center gap-2"><StatusLine ok={onlineCount > 0} label={onlineCount + " active licensed installations"} /><span className="text-[10px] text-slate-600">Showing latest {installations.length} records</span></div>
            {installations.length === 0 ? <p className="text-xs text-slate-500">No OVA activation records have been returned yet.</p> : <div className="space-y-2">
              {installations.map(item => <div key={item.installation_id} className="platform-list-row">
                <div className="min-w-0 flex-1"><b>{item.company_name}</b><p>Version {item.server_version || "unknown"} · Last validated {item.last_seen_at ? new Date(item.last_seen_at).toLocaleString() : "not recorded"}</p><p className="truncate">{item.installation_id}</p></div>
                <span className="platform-badge">{item.deactivated_at ? "deactivated" : item.license_status}</span>
              </div>)}
            </div>}
          </PanelCard>
          <div className="rounded-xl border border-amber-400/15 bg-amber-500/[.06] p-4 text-[11px] leading-5 text-amber-100/80">
            <b className="block text-amber-200">Update installation is not remote yet.</b>
            The current appliance supports signed licence polling and encrypted local state, but it does not contain a remote update agent. This page publishes release metadata and notices only. A future updater must verify signed packages, validate the SHA-256, back up PostgreSQL/storage/.env, enter maintenance mode, apply the release and support rollback before it can install an OVA update automatically.
          </div>
        </>}
      </div>
    </div>
  </div>;
}
