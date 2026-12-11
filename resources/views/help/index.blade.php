<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ANERP Guides & Help</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-100 text-slate-900">
@php
    $groups = $topics->groupBy('section');
@endphp
<div class="mx-auto max-w-7xl px-4 py-6 md:px-8 md:py-8">
    <header class="mb-6 flex flex-wrap items-start justify-between gap-4 rounded-3xl bg-white p-6 shadow-sm">
        <div class="max-w-3xl">
            <p class="text-xs font-semibold uppercase tracking-[.18em] text-blue-600">ANERP · Help centre</p>
            <h1 class="mt-2 text-3xl font-bold tracking-tight">Guides, workflows and documentation</h1>
            <p class="mt-2 text-sm leading-6 text-slate-500">Find the right ERP screen, understand the normal business process and see who is responsible for preparing, reviewing and approving work.</p>
            @if($company)
                <p class="mt-3 text-xs font-medium text-slate-500">Active company: <span class="text-slate-800">{{ $company->name }}</span></p>
            @endif
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('dashboard') }}" class="rounded-full bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white">Back to dashboard</a>
            <a href="{{ route('approvals.index') }}" class="rounded-full bg-slate-100 px-5 py-2.5 text-sm font-semibold text-slate-700">Approvals inbox</a>
        </div>
    </header>

    @if($license)
        <div class="mb-6 rounded-2xl bg-blue-50 p-4 text-sm text-blue-900">
            This installation is licensed for <strong>{{ $license['companyName'] }}</strong> and the company's registered operating locations.
            Subscription expiry: <strong>{{ \Illuminate\Support\Carbon::parse($license['licenseExpiresAt'])->format('d M Y') }}</strong>.
        </div>
    @endif

    <section class="mb-6 rounded-3xl bg-white p-5 shadow-sm">
        <label for="helpSearch" class="mb-2 block text-xs font-bold uppercase tracking-wider text-slate-500">Search guides and modules</label>
        <input id="helpSearch" type="search" autocomplete="off" placeholder="Try purchase order, stock count, payroll, GST, user access, backup…" class="w-full rounded-xl bg-slate-100 px-4 py-3 text-sm outline-none focus:bg-white focus:outline focus:outline-2 focus:outline-blue-500">
        <p class="mt-2 text-xs text-slate-400">Search only finds guides and screens available to your active company role.</p>
    </section>

    <section class="mb-6 grid gap-3 md:grid-cols-4">
        <a href="#getting-started" class="rounded-2xl bg-white p-4 shadow-sm transition hover:bg-blue-50">
            <span class="text-xs font-semibold uppercase tracking-wider text-blue-600">Start here</span>
            <strong class="mt-2 block text-sm">Daily workspace basics</strong>
            <span class="mt-1 block text-xs leading-5 text-slate-500">Company, branch, quick search and shortcuts.</span>
        </a>
        <a href="#module-tree" class="rounded-2xl bg-white p-4 shadow-sm transition hover:bg-blue-50">
            <span class="text-xs font-semibold uppercase tracking-wider text-blue-600">Navigation</span>
            <strong class="mt-2 block text-sm">Your module tree</strong>
            <span class="mt-1 block text-xs leading-5 text-slate-500">Open the pages assigned to your role.</span>
        </a>
        <a href="#workflows" class="rounded-2xl bg-white p-4 shadow-sm transition hover:bg-blue-50">
            <span class="text-xs font-semibold uppercase tracking-wider text-blue-600">How-to</span>
            <strong class="mt-2 block text-sm">Business workflows</strong>
            <span class="mt-1 block text-xs leading-5 text-slate-500">Purchase-to-pay, order-to-cash and more.</span>
        </a>
        <a href="#responsibilities" class="rounded-2xl bg-white p-4 shadow-sm transition hover:bg-blue-50">
            <span class="text-xs font-semibold uppercase tracking-wider text-blue-600">Controls</span>
            <strong class="mt-2 block text-sm">Roles and approvals</strong>
            <span class="mt-1 block text-xs leading-5 text-slate-500">Understand maker-checker responsibilities.</span>
        </a>
    </section>

    <section id="getting-started" class="mb-6 scroll-mt-6 rounded-3xl bg-white p-6 shadow-sm" data-help-card data-search="getting started dashboard company branch role search pin shortcut notification">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div><p class="text-[10px] font-bold uppercase tracking-[.16em] text-blue-600">First steps</p><h2 class="mt-2 text-xl font-semibold">Use your ANERP workspace</h2></div>
            <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">Quick start</span>
        </div>
        <ol class="mt-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            @foreach([
                ['1 · Confirm context','Check the active company and assigned branch before entering data.'],
                ['2 · Find your screen','Use dashboard search; it only returns screens your role can open.'],
                ['3 · Prepare the record','Check dates, references, quantities, currency, tax and evidence. Save a draft where supported.'],
                ['4 · Submit and follow up','Send work for approval, then monitor the Approvals inbox and Notifications.']
            ] as $step)
                <li class="rounded-2xl bg-slate-50 p-4"><strong class="block text-sm">{{ $step[0] }}</strong><p class="mt-2 text-xs leading-5 text-slate-600">{{ $step[1] }}</p></li>
            @endforeach
        </ol>
        <p class="mt-4 text-xs leading-5 text-slate-500">Pin regular screens with the star on your dashboard. Shortcuts are personal to your account and active company; they do not grant permissions.</p>
    </section>

    <section id="module-tree" class="mb-6 scroll-mt-6 rounded-3xl bg-white p-6 shadow-sm" data-help-card data-search="module hierarchy company administration inventory procurement finance sales payroll hr reports audit integrations">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div><p class="text-[10px] font-bold uppercase tracking-[.16em] text-blue-600">Role-aware navigation</p><h2 class="mt-2 text-xl font-semibold">Your ERP module tree</h2><p class="mt-1 text-sm text-slate-500">Generated from the same executable catalogue used by the dashboard and permission middleware.</p></div>
            <a href="{{ route('dashboard') }}" class="rounded-full bg-slate-100 px-4 py-2 text-xs font-semibold text-slate-700">Open workspace</a>
        </div>
        @if(count($modules))
            <div class="mt-5 grid gap-3 lg:grid-cols-2">
                @foreach($modules as $module)
                    <details open class="rounded-2xl bg-slate-50 p-4" data-help-module>
                        <summary class="cursor-pointer list-none font-semibold text-slate-800">
                            <span class="mr-2 text-blue-600">▾</span>{{ $module['name'] }}
                            <span class="ml-2 text-xs font-normal text-slate-400">{{ count($module['visibleSubmodules']) }} available area(s)</span>
                        </summary>
                        <ul class="mt-3 space-y-2 border-l border-slate-200 pl-4">
                            @foreach($module['visibleSubmodules'] as $submodule)
                                <li class="flex flex-wrap items-center justify-between gap-2 text-sm" data-help-leaf data-search="{{ strtolower($module['name'].' '.$submodule['name']) }}">
                                    <span class="text-slate-700">{{ $submodule['name'] }}</span>
                                    @if($submodule['url'])
                                        <a href="{{ $submodule['url'] }}" class="rounded-full bg-white px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-50">Open screen →</a>
                                    @else
                                        <span class="rounded-full bg-white px-3 py-1.5 text-[10px] text-slate-500">Within shared Finance workspace</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endforeach
            </div>
        @else
            <p class="mt-4 rounded-2xl bg-slate-50 p-4 text-sm text-slate-500">No operational modules are assigned to your account. Contact your Company Owner, Administrator or IT Manager.</p>
        @endif
        <p class="mt-4 text-xs leading-5 text-slate-500">The role-aware tree is not a complete product roadmap. It shows only the implemented module catalogue and the submodules you can read. Areas without a dedicated dashboard route are identified as part of their shared workspace.</p>
    </section>

    <section id="workflows" class="mb-6 scroll-mt-6 space-y-4">
        <div><p class="text-[10px] font-bold uppercase tracking-[.16em] text-blue-600">End-to-end how-to guides</p><h2 class="mt-2 text-xl font-semibold">Business workflows</h2><p class="mt-1 text-sm text-slate-500">Use these sequences to keep hand-offs, source records and approval evidence connected.</p></div>
        @forelse($workflowGuides as $guide)
            <article class="rounded-3xl bg-white p-5 shadow-sm" data-help-card data-search="{{ strtolower($guide['title'].' '.$guide['section'].' '.$guide['purpose']) }}">
                <div class="flex flex-wrap items-start justify-between gap-3"><div><p class="text-[10px] font-bold uppercase tracking-[.16em] text-blue-600">{{ $guide['section'] }}</p><h3 class="mt-2 text-lg font-semibold">{{ $guide['title'] }}</h3><p class="mt-1 text-sm leading-6 text-slate-500">{{ $guide['purpose'] }}</p></div><span class="rounded-full bg-slate-100 px-3 py-1 text-xs text-slate-500">{{ count($guide['steps']) }} steps</span></div>
                <ol class="mt-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach($guide['steps'] as $index => $step)
                        <li class="flex items-start gap-3 rounded-xl bg-slate-50 p-3">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-600 text-[10px] font-bold text-white">{{ $index + 1 }}</span>
                            <a href="{{ $step['url'] }}" class="text-sm font-medium text-slate-700 hover:text-blue-700">{{ $step['label'] }} <span class="text-blue-600">→</span></a>
                        </li>
                    @endforeach
                </ol>
            </article>
        @empty
            <div class="rounded-2xl bg-white p-5 text-sm text-slate-500 shadow-sm">No workflow guides are assigned to your current role.</div>
        @endforelse
    </section>

    <section id="responsibilities" class="mb-6 scroll-mt-6 rounded-3xl bg-white p-6 shadow-sm" data-help-card data-search="role responsibility approvals maker checker preparer approver read create update delete audit">
        <p class="text-[10px] font-bold uppercase tracking-[.16em] text-blue-600">Control framework</p>
        <h2 class="mt-2 text-xl font-semibold">Roles, approvals and safe transaction handling</h2>
        <div class="mt-4 grid gap-3 md:grid-cols-2">
            <div class="rounded-2xl bg-slate-50 p-4"><h3 class="text-sm font-semibold">Read is not write</h3><p class="mt-2 text-sm leading-6 text-slate-600">Read, Create, Update and Delete are independent module/submodule permissions. Actions such as submit, receive, match, approve, post, reconcile, dispatch and reverse have additional business controls.</p></div>
            <div class="rounded-2xl bg-slate-50 p-4"><h3 class="text-sm font-semibold">Maker-checker</h3><p class="mt-2 text-sm leading-6 text-slate-600">The user who prepares a protected transaction must not approve their own work. Use the Approvals inbox and retain the source evidence for the independent decision.</p></div>
            <div class="rounded-2xl bg-slate-50 p-4"><h3 class="text-sm font-semibold">Audit stays read-only</h3><p class="mt-2 text-sm leading-6 text-slate-600">Department audit access is separately delegated. Audit records show observed activity; a SQL write attempt does not by itself prove a transaction committed.</p></div>
            <div class="rounded-2xl bg-slate-50 p-4"><h3 class="text-sm font-semibold">Correct posted records safely</h3><p class="mt-2 text-sm leading-6 text-slate-600">Use a supported reversal, credit note, refund, adjustment or correction workflow. Do not edit posted ledger history to hide or overwrite the original evidence.</p></div>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            <a href="{{ route('approvals.index') }}" class="rounded-full bg-blue-600 px-4 py-2 text-xs font-semibold text-white">Open approvals</a>
            @if(Route::has('company.roles.index') && \App\Support\CompanyAuthorizer::hasPermission(request(), 'roles.manage'))
                <a href="{{ route('company.roles.index') }}" class="rounded-full bg-slate-100 px-4 py-2 text-xs font-semibold text-slate-700">Review role permissions</a>
            @endif
        </div>
    </section>

    @forelse($topics as $topic)
        <article id="{{ \Illuminate\Support\Str::slug($topic['section'].'-'.$topic['title']) }}" class="mb-4 scroll-mt-6 rounded-3xl bg-white p-6 shadow-sm" data-help-card data-search="{{ strtolower($topic['section'].' '.$topic['title'].' '.$topic['purpose'].' '.implode(' ', $topic['tasks']).' '.$topic['hint']) }}">
            <p class="text-[10px] font-bold uppercase tracking-[.16em] text-blue-600">{{ $topic['section'] }}</p>
            <h2 class="mt-2 text-xl font-semibold">{{ $topic['title'] }}</h2>
            <p class="mt-3 text-sm leading-6 text-slate-600">{{ $topic['purpose'] }}</p>
            <h3 class="mt-5 text-xs font-bold uppercase tracking-wider text-slate-500">Common tasks</h3>
            <ul class="mt-3 space-y-2">
                @foreach($topic['tasks'] as $task)
                    <li class="flex gap-2 text-sm leading-6 text-slate-700"><span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-blue-500"></span>{{ $task }}</li>
                @endforeach
            </ul>
            <div class="mt-5 grid gap-3 sm:grid-cols-2">
                <div class="rounded-xl bg-blue-50 p-4 text-sm leading-6 text-blue-950"><strong class="block text-xs uppercase tracking-wider">Helpful hint</strong><span class="mt-2 block">{{ $topic['hint'] }}</span></div>
                <div class="rounded-xl bg-slate-100 p-4 text-sm leading-6 text-slate-700"><strong class="block text-xs uppercase tracking-wider">Approval and responsibility</strong><span class="mt-2 block">{{ $topic['approval'] }}</span></div>
            </div>
        </article>
    @empty
    @endforelse

    <div id="helpNoResults" hidden class="rounded-2xl bg-white p-5 text-sm text-slate-500 shadow-sm">No matching guide or module is available in this help view. Clear the search or ask your company administrator to review your role.</div>

    <footer class="mt-8 rounded-2xl bg-white p-5 text-xs leading-5 text-slate-500 shadow-sm">
        <strong class="text-slate-700">Need more help?</strong>
        Contact your company's ANERP administrator or use the authorised ANERP support channel. Do not include passwords, activation secrets, payment-card data, MFA codes or unnecessary employee/payroll information in a support request.
        <div class="mt-3 flex flex-wrap gap-3">
            <a href="{{ route('dashboard') }}" class="font-semibold text-blue-700">Dashboard</a>
            <a href="{{ route('notifications.index') }}" class="font-semibold text-blue-700">Notifications</a>
            <a href="{{ route('approvals.index') }}" class="font-semibold text-blue-700">Approvals</a>
        </div>
    </footer>
</div>
<script>
(() => {
    const input = document.getElementById('helpSearch');
    const cards = Array.from(document.querySelectorAll('[data-help-card]'));
    const leaves = Array.from(document.querySelectorAll('[data-help-leaf]'));
    const noResults = document.getElementById('helpNoResults');
    if (!input) return;

    input.addEventListener('input', () => {
        const query = input.value.trim().toLocaleLowerCase();
        let matches = 0;

        cards.forEach((card) => {
            // The module-tree card is filtered by its actual leaf names below,
            // not by its generic section description.
            if (card.id === 'module-tree') return;
            const text = card.dataset.search || '';
            const visible = query === '' || text.includes(query);
            card.hidden = !visible;
            if (visible) matches++;
        });

        leaves.forEach((leaf) => {
            const text = leaf.dataset.search || '';
            const visible = query === '' || text.includes(query);
            leaf.hidden = !visible;
        });

        document.querySelectorAll('[data-help-module]').forEach((module) => {
            const visibleLeaves = module.querySelectorAll('[data-help-leaf]:not([hidden])').length;
            const isModuleVisible = query === '' || visibleLeaves > 0;
            module.hidden = !isModuleVisible;
            if (query !== '' && isModuleVisible) module.open = true;
        });

        const moduleTree = document.getElementById('module-tree');
        const matchingLeaves = leaves.filter((leaf) => !leaf.hidden).length;
        if (moduleTree) {
            moduleTree.hidden = query !== '' && matchingLeaves === 0;
            if (!moduleTree.hidden) matches++;
        }

        if (noResults) noResults.hidden = query === '' || matches > 0;
    });
})();
</script>
</body>
</html>
