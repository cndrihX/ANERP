<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ANERP Guides & Help</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-100 text-slate-900  ">
@php
    $groups = $topics->groupBy('section');
@endphp
<div class="mx-auto max-w-6xl px-5 py-8 md:px-8">
    <header class="mb-8 flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[.18em] text-blue-600 ">ANERP · Help centre</p>
            <h1 class="mt-2 text-3xl font-bold tracking-tight">Guides for your role and tasks.</h1>
            <p class="mt-2 max-w-3xl text-sm leading-6 text-slate-500">Only the sections relevant to your company role and assigned modules are shown. Each guide explains the normal workflow, useful checks and approval responsibilities.</p>
        </div>
        <a href="{{ route('dashboard') }}" class="rounded-full bg-white px-4 py-2 text-sm font-semibold shadow-sm ">Back to dashboard</a>
    </header>

    @if($license)
        <div class="mb-6 rounded-2xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900   ">
            This appliance is licensed for <strong>{{ $license['companyName'] }}</strong> · all registered operating locations.
            Company subscription expiry: <strong>{{ \Illuminate\Support\Carbon::parse($license['licenseExpiresAt'])->format('d M Y') }}</strong>.
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-[220px_minmax(0,1fr)]">
        <aside class="h-fit rounded-2xl bg-white p-4 shadow-sm ">
            <h2 class="mb-3 text-xs font-bold uppercase tracking-wider text-slate-500">Your available guides</h2>
            <nav class="space-y-1">
                @foreach($groups as $section => $items)
                    <a href="#guide-{{ \Illuminate\Support\Str::slug($section) }}" class="block rounded-lg px-3 py-2 text-sm text-slate-600 hover:bg-slate-100  ">{{ $section }}</a>
                @endforeach
            </nav>
        </aside>

        <main class="space-y-5">
            @forelse($topics as $topic)
                <article id="guide-{{ \Illuminate\Support\Str::slug($topic['section']) }}" class="scroll-mt-6 rounded-2xl bg-white p-6 shadow-sm ">
                    <p class="text-[10px] font-bold uppercase tracking-[.16em] text-blue-600 ">{{ $topic['section'] }}</p>
                    <h2 class="mt-2 text-xl font-semibold">{{ $topic['title'] }}</h2>
                    <p class="mt-3 text-sm leading-6 text-slate-600 ">{{ $topic['purpose'] }}</p>

                    <h3 class="mt-5 text-xs font-bold uppercase tracking-wider text-slate-500">Common tasks</h3>
                    <ul class="mt-3 space-y-2">
                        @foreach($topic['tasks'] as $task)
                            <li class="flex gap-2 text-sm leading-6 text-slate-700 "><span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-blue-500"></span>{{ $task }}</li>
                        @endforeach
                    </ul>

                    <div class="mt-5 grid gap-3 sm:grid-cols-2">
                        <div class="rounded-xl bg-blue-50 p-4 text-sm leading-6 text-blue-950  "><strong class="block text-xs uppercase tracking-wider">Helpful hint</strong><span class="mt-2 block">{{ $topic['hint'] }}</span></div>
                        <div class="rounded-xl bg-slate-100 p-4 text-sm leading-6 text-slate-700  "><strong class="block text-xs uppercase tracking-wider">Approval & responsibility</strong><span class="mt-2 block">{{ $topic['approval'] }}</span></div>
                    </div>
                </article>
            @empty
                <div class="rounded-2xl bg-white p-6 text-sm text-slate-500 shadow-sm ">No guides are assigned to your account. Contact your company administrator or IT team to confirm your module permissions.</div>
            @endforelse
        </main>
    </div>
</div>
</body>
</html>
