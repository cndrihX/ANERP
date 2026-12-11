<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ANERP</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-100 text-slate-900  ">
@php
    $can = fn (string $permission) => \App\Support\CompanyAuthorizer::hasPermission(request(), $permission);
    $modules = [
        ['name' => 'Inventory', 'description' => 'Stock, products, warehouses and movements', 'permission' => 'inventory.view', 'route' => 'inventory.products.index'],
        ['name' => 'Procurement', 'description' => 'Purchasing, suppliers and purchase orders', 'permission' => 'procurement.view', 'route' => 'procurement.orders.index'],
        ['name' => 'Finance & Accounting', 'description' => 'Ledgers, journals, payables and receivables', 'permission' => 'finance.view', 'route' => 'finance.index'],
        ['name' => 'HR & Payroll', 'description' => 'Employee records, leave, attendance and pay runs', 'permission' => 'hr.view', 'route' => 'hr.index', 'any' => ['hr.view', 'payroll.view']],
        ['name' => 'Sales', 'description' => 'Customer orders, pricing and fulfilment', 'permission' => 'sales.view', 'route' => 'sales.orders.index'],
        ['name' => 'Warehouse & Logistics', 'description' => 'Receiving, dispatch, transfers and stock handling', 'permission' => 'warehouse.view', 'route' => 'warehouse.index'],
        ['name' => 'Reporting', 'description' => 'Management and operational reports', 'permission' => 'reports.view', 'route' => 'reports.index'],
        ['name' => 'Integrations', 'description' => 'POS, banking and external system connections', 'permission' => 'company.settings.manage', 'route' => 'integrations.index'],
        ['name' => 'Administration', 'description' => 'Company users, branches and module access', 'permission' => 'users.manage', 'route' => 'company.users.index'],
    ];
    $visibleModules = collect($modules)->filter(function ($module) use ($can) {
        if (isset($module['any'])) {
            return collect($module['any'])->contains(fn ($permission) => $can($permission));
        }
        return $can($module['permission']);
    });
    $license = request()->attributes->get('anerpLicense', []);
    $ovaPolicy = request()->attributes->get('anerpControlPolicy', []);
@endphp
<div class="flex min-h-screen">
    <aside class="hidden w-64 shrink-0 bg-white p-5 shadow-sm  lg:block">
        <div class="mb-8 text-2xl font-bold">ANERP<div class="text-xs font-normal text-slate-500">Enterprise Business Management</div></div>
        <nav class="space-y-1 text-sm">
            <a href="{{ route('dashboard') }}" class="block rounded-xl bg-blue-50 px-3 py-2.5 font-semibold text-blue-700  ">Overview</a>
            @foreach ($visibleModules as $module)
                @php($url = \Illuminate\Support\Facades\Route::has($module['route']) ? route($module['route']) : '#')
                <a href="{{ $url }}" class="block rounded-xl px-3 py-2.5 text-slate-600 hover:bg-slate-100  ">{{ $module['name'] }}</a>
            @endforeach
            <a href="{{ route('help.index') }}" class="block rounded-xl px-3 py-2.5 text-slate-600 hover:bg-slate-100  ">Guides & Help</a>
        </nav>
    </aside>
    <main class="min-w-0 flex-1 p-5 md:p-8">
        <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
            <div>
                <div class="text-sm text-slate-500">Business workspace / Overview</div>
                <h1 class="mt-1 text-2xl font-bold">Executive dashboard</h1>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <span class="rounded-full bg-blue-50 px-3 py-2 text-xs font-semibold text-blue-700  ">{{ $activeCompany->name ?? 'Company workspace' }} · PGK</span>
                @if($license)
                    <span class="rounded-full bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-700  ">Company-wide coverage · Valid until {{ \Illuminate\Support\Carbon::parse($license['licenseExpiresAt'])->format('d M Y') }}</span>
                @endif
                <span class="text-sm text-slate-500">{{ auth()->user()->name }}</span>
                <a href="{{ route('help.index') }}" class="rounded-full bg-white px-4 py-2 text-sm shadow-sm ">Guides & Help</a>
                <a href="{{ route('mfa.settings') }}" class="rounded-full bg-white px-4 py-2 text-sm shadow-sm ">Account security</a>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="rounded-full bg-white px-4 py-2 text-sm shadow-sm ">Sign out</button></form>
            </div>
        </header>

        @if(session('status'))
            <div class="mb-4 rounded-2xl bg-blue-50 p-4 text-sm text-blue-800  ">{{ session('status') }}</div>
        @endif
        @if(!empty($ovaPolicy['noticeEnabled']) && !empty($ovaPolicy['noticeMessage']))
            <div class="mb-5 rounded-2xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">
                <div class="font-semibold">ANERP platform notice</div>
                <p class="mt-1">{{ $ovaPolicy['noticeMessage'] }}</p>
            </div>
        @endif
        @if(!empty($ovaPolicy['latestVersion']))
            <div class="mb-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="text-sm font-semibold text-slate-900">ANERP OVA release {{ $ovaPolicy['latestVersion'] }}</div>
                        <p class="mt-1 text-xs text-slate-500">Published {{ ($ovaPolicy['updateChannel'] ?? 'stable') === 'beta' ? 'beta' : 'stable' }} release information from the central platform.</p>
                        @if(!empty($ovaPolicy['releaseNotes']))
                            <p class="mt-2 whitespace-pre-line text-xs leading-5 text-slate-600">{{ $ovaPolicy['releaseNotes'] }}</p>
                        @endif
                        @if(!empty($ovaPolicy['sha256']))
                            <p class="mt-2 break-all font-mono text-[10px] text-slate-400">SHA-256: {{ $ovaPolicy['sha256'] }}</p>
                        @endif
                    </div>
                    @if(!empty($ovaPolicy['downloadUrl']))
                        <a href="{{ $ovaPolicy['downloadUrl'] }}" target="_blank" rel="noopener noreferrer" class="rounded-full bg-blue-600 px-4 py-2 text-xs font-semibold text-white">Review release package</a>
                    @endif
                </div>
                <p class="mt-3 text-[10px] text-slate-400">This is release information only. Install OVA updates using your approved backup and upgrade procedure.</p>
            </div>
        @endif
        <div class="mb-6 rounded-2xl bg-white p-5 shadow-sm ">
            <p class="text-lg font-semibold">Welcome to ANERP</p>
            <p class="mt-1 text-sm text-slate-500">Your dashboard shows the modules permitted by your company role and additional access granted by your company administrator. Sensitive approvals remain controlled by the appropriate HOD.</p>
        </div>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @forelse ($visibleModules as $module)
                @php($url = \Illuminate\Support\Facades\Route::has($module['route']) ? route($module['route']) : '#')
                <a href="{{ $url }}" class="block rounded-2xl bg-white p-5 shadow-sm transition hover:shadow-md ">
                    <div class="mb-5 h-10 w-10 rounded-xl bg-blue-50 "></div>
                    <h2 class="font-semibold">{{ $module['name'] }}</h2>
                    <p class="mt-1 text-sm text-slate-500">{{ $module['description'] }}</p>
                    <div class="mt-5 text-xs font-semibold text-blue-700 ">{{ $url === '#' ? 'MODULE ACCESS' : 'OPEN MODULE' }}</div>
                </a>
            @empty
                <div class="rounded-2xl bg-white p-5 text-sm text-slate-500 shadow-sm ">No modules have been assigned to your account. Contact your company administrator or IT team.</div>
            @endforelse
        </section>
        <footer class="mt-8 text-xs text-slate-400">ANERP · Advanced Network Enterprise Resource Planning</footer>
    </main>
</div>
</body>
</html>
