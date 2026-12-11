<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Approvals · ANERP</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900 md:p-8"><main class="mx-auto max-w-7xl space-y-5">
<header class="flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-white p-6 shadow-sm"><div><a href="{{ route('dashboard') }}" class="text-sm text-blue-600">← Dashboard</a><h1 class="mt-2 text-2xl font-bold">Approvals inbox</h1><p class="mt-1 text-sm text-slate-500">{{ $company->name }} · Actions pending review or submitted by you</p></div><span class="rounded-full bg-blue-50 px-4 py-2 text-xs font-semibold text-blue-700">Company-scoped</span></header>
@if(session('status'))<div class="rounded-2xl bg-blue-50 p-4 text-sm text-blue-800">{{ session('status') }}</div>@endif
@if($errors->any())<div class="rounded-2xl bg-red-50 p-4 text-sm text-red-700">{{ $errors->first() }}</div>@endif
<section class="overflow-hidden rounded-3xl bg-white shadow-sm"><div class="divide-y divide-slate-100">
@forelse($requests as $item)
<a href="{{ route('approvals.show',$item->id) }}" class="grid gap-2 p-5 transition hover:bg-slate-50 md:grid-cols-[1.2fr_1fr_auto] md:items-center">
 <div><div class="font-semibold">{{ ucfirst($item->module_key) }} · {{ str($item->submodule_key)->replace('-',' ')->title() }} · {{ ucfirst($item->action_key) }}</div><div class="mt-1 text-xs text-slate-500">Submitted by {{ $item->initiator_display_name ?? $item->initiator_role_code }}{{ $item->initiator_display_email ? ' · '.$item->initiator_display_email : '' }} · Role {{ $item->initiator_role_code }} · {{ $item->created_at }}</div></div>
 <div class="text-xs text-slate-500">@if((int)$item->initiator_user_id === (int)auth()->id())Your request@elseAwaiting your department review if this role is assigned@endif</div>
 <div class="flex items-center gap-2"><span class="rounded-full px-3 py-1 text-[10px] font-semibold {{ $item->status==='pending'?'bg-amber-50 text-amber-800':($item->status==='approved'?'bg-emerald-50 text-emerald-800':'bg-slate-100 text-slate-600') }}">{{ str($item->status)->replace('_',' ')->title() }}</span><span class="text-xs text-blue-700">View →</span></div>
</a>
@empty<div class="p-8 text-sm text-slate-500">No approval requests are visible to your account.</div>@endforelse
</div></section>
<p class="text-xs text-slate-400">Pending changes are not applied until an authorised approver executes them. You cannot approve your own request.</p>
</main></body></html>