<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Notifications · ANERP</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900 md:p-8"><main class="mx-auto max-w-6xl space-y-5">
<header class="flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-white p-6 shadow-sm"><div><a href="{{ route('dashboard') }}" class="text-sm text-blue-600">← Dashboard</a><h1 class="mt-2 text-2xl font-bold">Notifications</h1><p class="mt-1 text-sm text-slate-500">{{ $unreadCount }} unread notification(s)</p></div>
<form method="POST" action="{{ route('notifications.read-all') }}">@csrf @method('PATCH')<button class="rounded-full bg-slate-100 px-4 py-2 text-xs font-semibold">Mark all read</button></form></header>
@if(session('status'))<div class="rounded-2xl bg-blue-50 p-4 text-sm text-blue-800">{{ session('status') }}</div>@endif
<form method="GET" action="{{ route('notifications.index') }}" class="grid gap-2 rounded-2xl bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-6">
<input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search title, message or type" class="rounded-xl border border-slate-200 px-3 py-2 text-xs sm:col-span-2">
<select name="type" class="rounded-xl border border-slate-200 px-3 py-2 text-xs"><option value="">All categories</option>@foreach($types as $type)<option value="{{ $type }}" @selected(($filters['type'] ?? '') === $type)>{{ str($type)->replace('_',' ')->title() }}</option>@endforeach</select>
<select name="status" class="rounded-xl border border-slate-200 px-3 py-2 text-xs"><option value="">All read states</option><option value="unread" @selected(($filters['status'] ?? '') === 'unread')>Unread</option><option value="read" @selected(($filters['status'] ?? '') === 'read')>Read</option></select>
<input type="date" name="from" value="{{ $filters['from'] ?? '' }}" aria-label="From date" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
<input type="date" name="to" value="{{ $filters['to'] ?? '' }}" aria-label="To date" class="rounded-xl border border-slate-200 px-3 py-2 text-xs">
<div class="flex gap-2 sm:col-span-2 lg:col-span-6"><button class="rounded-xl bg-blue-600 px-4 py-2 text-xs font-semibold text-white">Apply filters</button><a href="{{ route('notifications.index') }}" class="rounded-xl bg-slate-100 px-4 py-2 text-xs font-semibold text-slate-600">Clear</a></div>
</form>
<section class="overflow-hidden rounded-3xl bg-white shadow-sm"><div class="divide-y divide-slate-100">
@forelse($notifications as $notification)
<article class="flex flex-wrap items-start justify-between gap-3 p-5 {{ $notification->read_at ? '' : 'bg-blue-50/40' }}"><div class="min-w-0 flex-1"><div class="flex flex-wrap items-center gap-2"><span class="font-semibold">{{ $notification->title }}</span>@if(!$notification->read_at)<span class="rounded-full bg-blue-100 px-2 py-1 text-[9px] font-semibold text-blue-700">NEW</span>@endif</div><p class="mt-1 whitespace-pre-wrap text-sm text-slate-600">{{ $notification->message }}</p>
<div class="mt-2 flex flex-wrap gap-2 text-[10px] text-slate-500">
<span class="rounded-full bg-slate-100 px-2 py-1">Email: {{ ucfirst($notification->email_status ?? 'unknown') }} · {{ (int)($notification->email_attempt_count ?? 0) }}/5 attempts</span>
<span class="rounded-full bg-slate-100 px-2 py-1">SMS: {{ ucfirst($notification->sms_status ?? 'unknown') }} · {{ (int)($notification->sms_attempt_count ?? 0) }}/5 attempts</span>
@if($notification->email_delivered_at)<span class="rounded-full bg-emerald-50 px-2 py-1 text-emerald-800">Email delivered {{ $notification->email_delivered_at }}</span>@endif
@if($notification->sms_delivered_at)<span class="rounded-full bg-emerald-50 px-2 py-1 text-emerald-800">SMS delivered {{ $notification->sms_delivered_at }}</span>@endif
</div>
@if($notification->email_error || $notification->sms_error)<p class="mt-1 text-[10px] text-amber-800">{{ $notification->email_error }} {{ $notification->sms_error }}</p>@endif
<p class="mt-2 text-[10px] text-slate-400">{{ $notification->created_at }}</p>
@if($notification->type==='approval_required' && is_array(json_decode((string)$notification->data,true)))@php($notificationData=json_decode((string)$notification->data,true))@if(!empty($notificationData['url']))<a href="{{ $notificationData['url'] }}" class="mt-2 inline-block text-xs font-semibold text-blue-700">Review request →</a>@endif@endif</div>
@if(!$notification->read_at)<form method="POST" action="{{ route('notifications.read',$notification->id) }}">@csrf @method('PATCH')<button class="rounded-full bg-slate-100 px-3 py-2 text-[10px] font-semibold">Mark read</button></form>@endif</article>
@empty<div class="p-8 text-sm text-slate-500">No notifications yet.</div>@endforelse
</div><div class="p-5">{{ $notifications->links() }}</div></section>
</main></body></html>