<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>First boot setup · ANERP</title><script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900 md:p-8">
<main class="mx-auto max-w-4xl space-y-6">
<header class="rounded-3xl bg-white p-6 shadow-sm">
 <p class="text-xs font-semibold uppercase tracking-[.18em] text-blue-700">ANERP OVA · first boot</p>
 <h1 class="mt-2 text-2xl font-bold">Installation setup</h1>
 <p class="mt-2 text-sm text-slate-500">Verify both signed commercial files, register this OVA with the central licensing service, record authorised legal acceptance, then initialize the live company and organization graph.</p>
</header>
@if($completed)
<section class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 text-sm text-emerald-900">
 <h2 class="font-semibold">ANERP installation initialized</h2>
 <p class="mt-1">The signed licence and blueprint manifest were verified, this OVA installation was registered centrally, and current legal acceptance was recorded. Your live company, owner account, organization graph and PNG statutory settings were initialized. Sign in with the owner account you created.</p>
 <a href="{{ route('login') }}" class="mt-4 inline-flex rounded-full bg-blue-700 px-5 py-2 text-xs font-semibold text-white">Continue to sign in</a>
</section>
@elseif($configured)
<section class="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-900">
 <h2 class="font-semibold">This OVA is already initialized</h2>
 <p class="mt-1">A live tenant already exists. The first-boot wizard is locked to prevent accidentally replacing an existing company.</p>
 <a href="{{ route('login') }}" class="mt-4 inline-flex rounded-full bg-blue-700 px-5 py-2 text-xs font-semibold text-white">Sign in</a>
</section>
@else
@if($errors->any())
<div class="rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-700"><p class="font-semibold">Setup could not continue</p><ul class="mt-2 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
<form method="post" action="{{ route('installation.setup.store') }}" enctype="multipart/form-data" class="space-y-5 rounded-3xl bg-white p-6 shadow-sm">
 @csrf
 <section class="space-y-3">
  <div><h2 class="font-semibold">1. Signed commercial files</h2><p class="mt-1 text-xs text-slate-500">Upload the original JSON files downloaded from the ANERP customer portal. Both signatures, company identifiers, blueprint schema and licence expiry are verified locally using the OVA public key.</p></div>
  <label class="block text-xs font-medium">anerp-license.json<input required type="file" name="license_artifact" accept=".json,application/json" class="mt-2 block w-full rounded-xl border border-slate-200 p-3 text-xs"></label>
  <label class="block text-xs font-medium">anerp-blueprint-manifest.json<input required type="file" name="blueprint_manifest" accept=".json,application/json" class="mt-2 block w-full rounded-xl border border-slate-200 p-3 text-xs"></label>
 </section>
 <section class="space-y-3 border-t border-slate-100 pt-5">
  <h2 class="font-semibold">2. Initial company owner</h2>
  <div class="grid gap-3 sm:grid-cols-2">
   <label class="text-xs font-medium">Owner full name<input required name="owner_name" maxlength="160" value="{{ old('owner_name') }}" class="mt-1 block w-full rounded-xl border border-slate-200 p-3 text-sm"></label>
   <label class="text-xs font-medium">Owner email<input required type="email" name="owner_email" maxlength="255" value="{{ old('owner_email') }}" class="mt-1 block w-full rounded-xl border border-slate-200 p-3 text-sm"></label>
   <label class="text-xs font-medium">Password (minimum 12 characters)<input required type="password" name="owner_password" minlength="12" autocomplete="new-password" class="mt-1 block w-full rounded-xl border border-slate-200 p-3 text-sm"></label>
   <label class="text-xs font-medium">Confirm password<input required type="password" name="owner_password_confirmation" minlength="12" autocomplete="new-password" class="mt-1 block w-full rounded-xl border border-slate-200 p-3 text-sm"></label>
  </div>
 </section>
 <section class="space-y-4 border-t border-slate-100 pt-5">
  <h2 class="font-semibold">3. Legal terms and authorised acceptance</h2>
  @if($termsError)
   <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900">{{ $termsError }}</div>
  @else
   <input type="hidden" name="terms_version" value="{{ $termsVersion }}">
   <label class="block text-xs font-medium">Authorised company representative's full name
    <input required name="accepted_by" maxlength="160" value="{{ old('accepted_by') }}" class="mt-1 block w-full rounded-xl border border-slate-200 p-3 text-sm" placeholder="Person authorised to accept the ANERP licence terms">
   </label>
   <p class="text-xs leading-5 text-slate-500">Read each current document before ticking its acceptance. These records are sent to the central ANERP licensing service with this OVA installation registration.</p>
   @foreach($termsDocuments as $document)
    <article class="rounded-xl border border-slate-200 p-4">
     <details>
      <summary class="cursor-pointer text-xs font-semibold">{{ $document['title'] }} · v{{ $document['version'] }}</summary>
      <div class="mt-3 whitespace-pre-line text-xs leading-5 text-slate-600">{{ $document['body'] }}</div>
     </details>
     <label class="mt-3 flex items-start gap-3 rounded-xl bg-slate-50 p-3 text-xs">
      <input required type="checkbox" name="accepted_documents[]" value="{{ $document['code'] }}:{{ $document['version'] }}" class="mt-0.5">
      <span>I confirm I have read and accept the current {{ $document['title'] }} on behalf of the company.</span>
     </label>
    </article>
   @endforeach
  @endif
 </section>
 <section class="space-y-3 border-t border-slate-100 pt-5">
  <h2 class="font-semibold">4. Papua New Guinea statutory defaults</h2>
  <p class="text-xs leading-5 text-slate-500">The installation enables the PNG statutory modules. Confirm the operational setup below. IRC tax-table versions and fund-specific eligibility/rates must be checked against current PNG rules before live payroll is processed; no unsupported rate is silently invented.</p>
  <label class="flex items-start gap-3 rounded-xl bg-slate-50 p-3 text-xs"><input required type="checkbox" name="irc_swt_confirmed" value="1" class="mt-0.5"><span><b>IRC Salary & Wages Tax (SWT)</b><br><span class="text-slate-500">Enable the IRC SWT payroll component. I will configure/confirm the applicable current tax table before the first live pay run.</span></span></label>
  <label class="flex items-start gap-3 rounded-xl bg-slate-50 p-3 text-xs"><input required type="checkbox" name="superannuation_confirmed" value="1" class="mt-0.5"><span><b>Superannuation</b><br><span class="text-slate-500">Enable employer and employee superannuation settings and confirm eligibility and contribution rates with the selected licensed fund before payroll.</span></span></label>
  <label class="flex items-start gap-3 rounded-xl bg-slate-50 p-3 text-xs"><input required type="checkbox" name="gst_confirmed" value="1" class="mt-0.5"><span><b>GST · 10%</b><br><span class="text-slate-500">Enable PNG GST at 10%, with PGK as the company reporting currency.</span></span></label>
  <label class="block text-xs font-medium">Company audit-retention period (years)
   <input required type="number" min="1" max="100" name="audit_retention_years" value="{{ old('audit_retention_years') }}" placeholder="Enter the approved company policy period" class="mt-1 block w-full rounded-xl border border-slate-200 p-3 text-sm">
  </label>
  <label class="flex items-start gap-3 rounded-xl bg-slate-50 p-3 text-xs"><input required type="checkbox" name="audit_retention_confirmed" value="1" class="mt-0.5"><span><b>Append-only audit retention</b><br><span class="text-slate-500">Apply the retention period entered above and retain protected audit history in append-only mode. I confirm this period reflects the company’s approved record-retention policy.</span></span></label>
 </section>
 <section class="border-t border-slate-100 pt-5">
  <button @disabled($termsError || empty($termsDocuments)) class="inline-flex rounded-full bg-blue-700 px-6 py-3 text-xs font-semibold text-white disabled:cursor-not-allowed disabled:opacity-40">Verify, register licence and initialize live tenant</button>
  <p class="mt-3 text-[10px] leading-5 text-slate-400">The setup operation is one-time on this OVA. Invalid signatures, mismatched company identifiers, expired or centrally blocked licences, missing legal acceptances, or invalid organization graphs prevent tenant initialization.</p>
 </section>
</form>
@endif
@endif
</main>
</body>
</html>
