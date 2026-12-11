<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ANERP</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen bg-slate-100 text-slate-900">
@php
    $can = fn (string $permission) => \App\Support\CompanyAuthorizer::hasPermission(request(), $permission);
    $modules = collect(\App\Support\CompanyModuleCatalog::all())->map(function ($module) use ($can) {
        $module['visibleSubmodules'] = collect($module['submodules'])->filter(function ($submodule) use ($can) {
            return collect($submodule['view'])->every(fn ($permission) => $can($permission))
                && \Illuminate\Support\Facades\Route::has($submodule['route']);
        })->values();
        return $module;
    })->filter(fn ($module) => $module['visibleSubmodules']->isNotEmpty())->values();
    $license = request()->attributes->get('anerpLicense', []);
    $ovaPolicy = request()->attributes->get('anerpControlPolicy', []);
$activeCompanyId = (int) (request()->attributes->get('activeCompany')?->id ?? 0);
$unreadNotifications = $activeCompanyId
    ? \Illuminate\Support\Facades\DB::table('company_notifications')->where('company_id', $activeCompanyId)->where('user_id', auth()->id())->whereNull('read_at')->count()
    : 0;
@endphp
<div class="flex min-h-screen">
    <aside class="hidden w-72 shrink-0 bg-white p-5 shadow-sm lg:block">
        <div class="mb-7 text-2xl font-bold">ANERP<div class="text-xs font-normal text-slate-500">Enterprise Business Management</div></div>
        <nav class="space-y-5 text-sm">
            <div><div class="px-3 pb-2 text-[10px] font-semibold uppercase tracking-[.16em] text-slate-400">Workspace</div>
                <a href="{{ route('dashboard') }}" class="block rounded-xl bg-blue-50 px-3 py-2.5 font-semibold text-blue-700">Overview</a>
            </div>
            @foreach($modules as $module)
            <div>
                <div class="px-3 pb-2 text-[10px] font-semibold uppercase tracking-[.16em] text-slate-400">{{ $module['name'] }}</div>
                <div class="space-y-1">
                    @foreach($module['visibleSubmodules'] as $submodule)
                    <a href="{{ route($submodule['route']) }}" class="block rounded-xl px-3 py-2 text-slate-600 hover:bg-slate-100">{{ $submodule['name'] }}</a>
                    @endforeach
                </div>
            </div>
            @endforeach
            <div><div class="px-3 pb-2 text-[10px] font-semibold uppercase tracking-[.16em] text-slate-400">Account</div>
                <a href="{{ route('help.index') }}" class="block rounded-xl px-3 py-2.5 text-slate-600 hover:bg-slate-100">Guides & Help</a>
                <a href="{{ route('approvals.index') }}" class="block rounded-xl px-3 py-2.5 text-slate-600 hover:bg-slate-100">Approvals inbox</a>
                <a href="{{ route('notifications.index') }}" class="flex items-center justify-between rounded-xl px-3 py-2.5 text-slate-600 hover:bg-slate-100"><span>Notifications</span>@if($unreadNotifications)<span class="rounded-full bg-blue-600 px-2 py-0.5 text-[10px] font-semibold text-white">{{ $unreadNotifications }}</span>@endif</a>
                <a href="{{ route('mfa.settings') }}" class="block rounded-xl px-3 py-2.5 text-slate-600 hover:bg-slate-100">Account security</a>
            </div>
        </nav>
    </aside>
    <main class="min-w-0 flex-1 p-5 md:p-8">
        <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <div><div class="text-sm text-slate-500">Business workspace / Overview</div><h1 class="mt-1 text-2xl font-bold">Executive dashboard</h1></div>
            <div class="flex flex-wrap items-center gap-3">
                <span class="rounded-full bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700">{{ $activeCompany->name ?? 'Company workspace' }} · PGK</span>
                @if($license)<span class="rounded-full bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-700">Company-wide coverage · Valid until {{ \Illuminate\Support\Carbon::parse($license['licenseExpiresAt'])->format('d M Y') }}</span>@endif
                <span class="text-sm text-slate-500">{{ auth()->user()->name }}</span>
                <a href="{{ route('approvals.index') }}" class="rounded-full bg-white px-4 py-2 text-sm shadow-sm">Approvals</a>
                <a href="{{ route('notifications.index') }}" class="rounded-full bg-white px-4 py-2 text-sm shadow-sm">Notifications@if($unreadNotifications) · {{ $unreadNotifications }}@endif</a>
                <a href="{{ route('help.index') }}" class="rounded-full bg-white px-4 py-2 text-sm shadow-sm">Guides & Help</a>
                <a href="{{ route('mfa.settings') }}" class="rounded-full bg-white px-4 py-2 text-sm shadow-sm">Account security</a>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="rounded-full bg-white px-4 py-2 text-sm shadow-sm">Sign out</button></form>
            </div>
        </header>
        @if(session('status'))<div class="mb-4 rounded-2xl bg-blue-50 p-4 text-sm text-blue-800">{{ session('status') }}</div>@endif
        @if(!empty($ovaPolicy['noticeEnabled']) && !empty($ovaPolicy['noticeMessage']))
        <div class="mb-5 rounded-2xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900"><div class="font-semibold">ANERP platform notice</div><p class="mt-1">{{ $ovaPolicy['noticeMessage'] }}</p></div>
        @endif
        @if(!empty($ovaPolicy['latestVersion']))
        <div class="mb-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-3"><div>
                <div class="text-sm font-semibold text-slate-900">ANERP OVA release {{ $ovaPolicy['latestVersion'] }}</div>
                <p class="mt-1 text-xs text-slate-500">Published {{ ($ovaPolicy['updateChannel'] ?? 'stable') === 'beta' ? 'beta' : 'stable' }} release information from the central platform.</p>
                @if(!empty($ovaPolicy['releaseNotes']))<p class="mt-2 whitespace-pre-line text-xs leading-5 text-slate-600">{{ $ovaPolicy['releaseNotes'] }}</p>@endif
                @if(!empty($ovaPolicy['sha256']))<p class="mt-2 break-all font-mono text-[10px] text-slate-400">SHA-256: {{ $ovaPolicy['sha256'] }}</p>@endif
            </div>
            @if(!empty($ovaPolicy['downloadUrl']))<a href="{{ $ovaPolicy['downloadUrl'] }}" target="_blank" rel="noopener noreferrer" class="rounded-full bg-blue-600 px-4 py-2 text-xs font-semibold text-white">Review release package</a>@endif
            </div><p class="mt-3 text-[10px] text-slate-400">This is release information only. Install OVA updates using your approved backup and upgrade procedure.</p>
        </div>
        @endif
        <div class="mb-6 rounded-2xl bg-white p-5 shadow-sm">
            <p class="text-lg font-semibold">Welcome to ANERP</p>
            <p class="mt-1 text-sm text-slate-500">The navigation and module shortcuts below are generated from your company role and module permissions. A submodule is hidden when its required view permission is not granted; every operational route performs its own server-side permission check.</p>
        </div>
        <section class="space-y-5">
            @forelse($modules as $module)
            <article class="rounded-2xl bg-white p-5 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3"><div><h2 class="text-base font-semibold">{{ $module['name'] }}</h2><p class="mt-1 text-sm text-slate-500">{{ $module['description'] }}</p></div><span class="rounded-full bg-slate-100 px-3 py-1 text-[10px] font-semibold text-slate-500">{{ $module['visibleSubmodules']->count() }} available submodule(s)</span></div>
                <div class="mt-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach($module['visibleSubmodules'] as $submodule)
                    <a href="{{ route($submodule['route']) }}" class="flex min-h-12 items-center justify-between gap-3 rounded-xl bg-slate-50 px-4 py-3 text-sm font-medium text-slate-700 transition hover:bg-blue-50 hover:text-blue-700"><span>{{ $submodule['name'] }}</span><span class="text-xs text-blue-600">Open →</span></a>
                    @endforeach
                </div>
            </article>
            @empty
            <div class="rounded-2xl bg-white p-6 text-sm text-slate-500 shadow-sm">No operational modules are assigned to your company role. Contact your Company Owner, Administrator or IT Manager.</div>
            @endforelse
        </section>
        <footer class="mt-8 text-xs text-slate-400">ANERP · Advanced Network Enterprise Resource Planning</footer>
    </main>
</div>
</body>
</html>
