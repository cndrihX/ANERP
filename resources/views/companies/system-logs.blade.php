<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ANERP system logs</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900 md:p-8"><main class="mx-auto max-w-7xl space-y-5">
<header class="rounded-3xl bg-white p-6 shadow-sm"><a href="{{ route('company.system-settings.index') }}" class="text-sm text-blue-600">← System settings</a><h1 class="mt-2 text-2xl font-bold">System logs</h1><p class="mt-1 text-sm text-slate-500">{{ $company->name }} · Read-only log inspection</p>
<p class="mt-2 text-xs text-slate-500">Source: {{ $source ?? 'Laravel application log' }} · Snapshot last updated: {{ $modifiedAt ?? '—' }}</p>
@if(str_starts_with($selected,'host-'))<p class="mt-3 rounded-xl bg-amber-50 p-3 text-xs text-amber-900">Host snapshots are read-only copies produced by the root-run host snapshot timer. They never grant the web application access to the Docker socket or host root. Log content may still contain operational or personal data; access is audited and restricted.</p>@endif</header>
<section class="rounded-3xl bg-white p-5 shadow-sm"><form method="GET" class="flex flex-wrap gap-3"><select name="file" class="min-w-[240px] flex-1 rounded-xl bg-slate-100 p-3 text-sm">@foreach($files as $file)<option value="{{ $file }}" @selected($file===$selected)>{{ $file }}</option>@endforeach</select><button class="rounded-full bg-blue-600 px-5 py-3 text-xs font-semibold text-white">Open log</button></form>
@if($truncated)<p class="mt-3 text-xs text-amber-700">Showing the most recent portion of this file (maximum 250 KB / 500 lines).</p>@endif
<pre class="mt-4 max-h-[70vh] overflow-auto whitespace-pre-wrap break-words rounded-xl bg-slate-950 p-4 text-[10px] leading-5 text-slate-100">@foreach($lines as $line){{ $line }}
@endforeach</pre></section>
</main></body></html>