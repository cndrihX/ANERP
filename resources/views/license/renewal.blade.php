<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ANERP Licence Renewal</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-100 text-slate-900  ">
<main class="mx-auto max-w-3xl px-5 py-16">
    <div class="rounded-3xl bg-white p-8 shadow-sm ">
        <p class="text-xs font-bold uppercase tracking-[.18em] text-blue-600 ">ANERP on-premises licence</p>
        <h1 class="mt-4 text-2xl font-bold">This company subscription is inactive.</h1>
        <p class="mt-3 text-sm leading-6 text-slate-500 ">{{ $reason }}</p>
        @if($claims)
            <dl class="mt-6 grid gap-3 rounded-2xl bg-slate-50 p-4 text-sm  sm:grid-cols-2">
                <div><dt class="text-xs text-slate-500">Company</dt><dd class="mt-1 font-semibold">{{ $claims['companyName'] }}</dd></div>
                <div><dt class="text-xs text-slate-500">Plan</dt><dd class="mt-1 font-semibold">{{ $claims['planName'] }}</dd></div>
                <div><dt class="text-xs text-slate-500">Expiry date</dt><dd class="mt-1 font-semibold">{{ \Illuminate\Support\Carbon::parse($claims['licenseExpiresAt'])->format('d M Y') }}</dd></div>
                <div class="sm:col-span-2"><dt class="text-xs text-slate-500">Coverage</dt><dd class="mt-1 font-semibold">Entire company and all registered operating locations</dd></div>
            </dl>
        @endif
        <p class="mt-6 text-sm leading-6 text-slate-600 ">ANERP operational modules are unavailable until the company subscription is renewed and the on-premises server validates its entitlement. Company data remains stored on this server.</p>
        <div class="mt-7 flex flex-wrap gap-3">
            <a href="{{ rtrim(config('anerp.license_url'), '/') }}/portal" class="inline-flex min-h-11 items-center justify-center rounded-full bg-blue-600 px-5 text-sm font-semibold text-white">Open customer portal</a>
            <a href="{{ route('help.index') }}" class="inline-flex min-h-11 items-center justify-center rounded-full border border-slate-200 px-5 text-sm font-semibold ">Read server help</a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="min-h-11 rounded-full border border-slate-200 px-5 text-sm font-semibold ">Sign out</button></form>
        </div>
        <p class="mt-7 text-xs text-slate-400">If payment has already been made, ask your company billing administrator to check payment status in the ANERP customer portal. Contact ANERP support if this server was replaced or restored from a backup.</p>
    </div>
</main>
</body>
</html>
