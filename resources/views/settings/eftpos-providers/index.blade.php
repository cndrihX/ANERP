<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>EFTPOS provider connections · ANERP</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900   md:p-8">
<main class="mx-auto max-w-6xl space-y-6">
<header class="flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-white p-6 shadow-sm ">
<div><a href="{{ route('dashboard') }}" class="text-sm text-blue-600">← ANERP workspace</a><h1 class="mt-2 text-2xl font-bold">EFTPOS provider connections</h1><p class="text-sm text-slate-500">{{ $company->name }} · Tenant-scoped callback configuration</p></div>
<a href="{{ route('sales.pos.index') }}" class="rounded-full bg-slate-100 px-5 py-3 text-sm font-semibold ">POS workspace</a>
</header>
@if(session('status'))<div class="rounded-2xl bg-blue-50 p-4 text-sm text-blue-800  ">{{ session('status') }}</div>@endif
@if(session('eftpos_endpoint_url'))<section class="rounded-2xl bg-amber-50 p-5 text-amber-950  "><h2 class="font-semibold">One-time callback URL</h2><p class="mt-1 text-sm">Copy this URL into the acquirer webhook settings now. ANERP stores only its hash, so this URL cannot be shown again. Rotate the endpoint if it is lost or exposed.</p><div class="mt-3 break-all rounded-xl bg-white/70 p-3 font-mono text-xs">{{ session('eftpos_endpoint_url') }}</div><button type="button" onclick="navigator.clipboard.writeText(@js(session('eftpos_endpoint_url')))" class="mt-3 rounded-full bg-amber-900 px-4 py-2 text-xs font-semibold text-white">Copy callback URL</button></section>@endif
@if($errors->any())<div class="rounded-2xl bg-red-50 p-4 text-sm text-red-700  ">{{ $errors->first() }}</div>@endif

<section class="rounded-3xl bg-white p-6 shadow-sm ">
<h2 class="text-lg font-semibold">Add provider connection</h2><p class="mt-1 text-sm text-slate-500">Secrets are encrypted with the application key and are never displayed again. The provider code must match the provider name entered on EFTPOS POS sales after slug normalization.</p>
<form method="POST" action="{{ route('settings.eftpos-providers.store') }}" class="mt-5 space-y-3">@csrf
<div class="grid gap-3 md:grid-cols-3"><input name="display_name" required maxlength="120" placeholder="Display name (e.g. Bank EFTPOS)" class="rounded-xl bg-slate-100 px-4 py-3 text-sm "><input name="provider_code" required maxlength="80" placeholder="Provider code (e.g. example-acquirer)" class="rounded-xl bg-slate-100 px-4 py-3 text-sm "><select name="branch_id" class="rounded-xl bg-slate-100 px-4 py-3 text-sm "><option value="">All company branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select></div>
<div class="grid gap-3 md:grid-cols-3"><input name="signature_header" required value="X-Provider-Signature" placeholder="Signature header" class="rounded-xl bg-slate-100 px-4 py-3 text-sm "><input name="signature_prefix" value="sha256=" placeholder="Signature prefix (optional)" class="rounded-xl bg-slate-100 px-4 py-3 text-sm "><input name="secret" type="password" required minlength="32" autocomplete="new-password" placeholder="Signing secret (minimum 32 characters)" class="rounded-xl bg-slate-100 px-4 py-3 text-sm "></div>
<label class="block text-sm font-semibold">JSON field mapping</label><textarea name="field_map" required rows="5" class="w-full rounded-xl bg-slate-100 p-3 font-mono text-xs ">{
  "event_id": "event.id",
  "event_type": "event.code",
  "pos_transaction_id": "",
  "pos_transaction_number": "payment.merchant_reference",
  "provider_reference": "payment.reference",
  "terminal_id": "terminal.id",
  "authorization_code": "payment.auth_code",
  "amount": "payment.amount",
  "currency": "payment.currency",
  "occurred_at": "event.created_at"
}</textarea>
<label class="block text-sm font-semibold">JSON provider event mapping</label><textarea name="event_map" required rows="4" class="w-full rounded-xl bg-slate-100 p-3 font-mono text-xs ">{
  "APPROVED": "authorization.approved",
  "DECLINED": "authorization.declined",
  "REVERSED": "reversal.confirmed",
  "REVERSAL_FAILED": "reversal.failed"
}</textarea>
<button class="rounded-full bg-blue-600 px-5 py-3 text-sm font-semibold text-white">Create encrypted connection</button>
</form>
</section>

<section class="space-y-4">
<h2 class="text-lg font-semibold">Configured connections</h2>
@forelse($connections as $connection)
<article class="rounded-3xl bg-white p-5 shadow-sm ">
<div class="flex flex-wrap items-start justify-between gap-3"><div><h3 class="font-semibold">{{ $connection->display_name }}</h3><p class="text-xs text-slate-500">{{ $connection->provider_code }} · {{ $connection->driver }} · {{ $connection->branch_id ? ($branches->firstWhere('id',$connection->branch_id)?->name ?? 'Branch unavailable') : 'All branches' }}</p><p class="mt-1 text-xs {{ $connection->is_active?'text-blue-700':'text-red-600' }}">{{ $connection->is_active?'Active':'Disabled' }} · Signing secret encrypted · Endpoint token stored as hash only</p></div>
<div class="text-right text-xs"><p>Certification: <strong>{{ str_replace('_',' ',$connection->certification_status) }}</strong></p><p class="text-slate-500">{{ $connection->certified_at ?: 'Not certified' }}</p></div></div>
<div class="mt-4 grid gap-2 rounded-2xl bg-slate-50 p-3 text-sm  md:grid-cols-3"><p>Last callback<br><strong>{{ $connection->last_received_at ?: 'No callbacks yet' }}</strong></p><p>Last event<br><strong>{{ $connection->last_event_id ?: '—' }}</strong></p><p>Processing status<br><strong>{{ $connection->last_processing_status ?: '—' }}</strong></p></div>
@if($connection->last_message)<p class="mt-2 text-xs text-slate-500">{{ $connection->last_message }}</p>@endif
@if($connection->certification_results)<div class="mt-3 flex flex-wrap gap-2">@foreach($connection->certification_results as $result)<span class="rounded-full px-3 py-1 text-xs {{ $result['passed']?'bg-blue-50 text-blue-700  ':'bg-red-50 text-red-700  ' }}">{{ $result['passed']?'Passed':'Failed' }} · {{ $result['name'] }}</span>@endforeach</div>@endif
<div class="mt-4 flex flex-wrap gap-2">
<form method="POST" action="{{ route('settings.eftpos-providers.certify',$connection->id) }}">@csrf<button class="rounded-full bg-blue-600 px-4 py-2 text-xs font-semibold text-white">Run local certification</button></form>
<form method="POST" action="{{ route('settings.eftpos-providers.rotate-endpoint',$connection->id) }}">@csrf<button class="rounded-full bg-slate-100 px-4 py-2 text-xs font-semibold ">Rotate callback URL</button></form>
</div>
<details class="mt-4"><summary class="cursor-pointer text-sm font-semibold">Edit connection settings</summary>
<form method="POST" action="{{ route('settings.eftpos-providers.update',$connection->id) }}" class="mt-3 space-y-3">@csrf @method('PATCH')
<div class="grid gap-3 md:grid-cols-3"><input name="display_name" required maxlength="120" value="{{ $connection->display_name }}" class="rounded-xl bg-slate-100 px-4 py-3 text-sm "><select name="branch_id" class="rounded-xl bg-slate-100 px-4 py-3 text-sm "><option value="">All company branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((int)$connection->branch_id===(int)$branch->id)>{{ $branch->name }}</option>@endforeach</select><input name="secret" type="password" minlength="32" autocomplete="new-password" placeholder="New secret (leave blank to keep current)" class="rounded-xl bg-slate-100 px-4 py-3 text-sm "></div>
<div class="grid gap-3 md:grid-cols-2"><input name="signature_header" required value="{{ $connection->configuration['signature_header'] ?? 'X-Provider-Signature' }}" class="rounded-xl bg-slate-100 px-4 py-3 text-sm "><input name="signature_prefix" value="{{ $connection->configuration['signature_prefix'] ?? 'sha256=' }}" class="rounded-xl bg-slate-100 px-4 py-3 text-sm "></div>
<label class="block text-sm font-semibold">JSON field mapping</label><textarea name="field_map" required rows="5" class="w-full rounded-xl bg-slate-100 p-3 font-mono text-xs ">{{ json_encode($connection->configuration['field_map'] ?? [], JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) }}</textarea>
<label class="block text-sm font-semibold">JSON provider event mapping</label><textarea name="event_map" required rows="4" class="w-full rounded-xl bg-slate-100 p-3 font-mono text-xs ">{{ json_encode($connection->configuration['event_map'] ?? [], JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) }}</textarea>
<label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($connection->is_active)> Connection active</label>
<button class="rounded-full bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white">Save configuration</button>
</form></details>
</article>
@empty
<div class="rounded-2xl bg-white p-6 text-sm text-slate-500 shadow-sm ">No EFTPOS provider connections configured for this company.</div>
@endforelse
</section>
<p class="text-xs text-slate-500">Local certification runs deterministic HMAC and field-translation checks only. Before accepting live payments, obtain the selected PNG acquirer’s webhook specification, confirm TLS and signing requirements, and complete its sandbox verification separately.</p>
</main></body></html>
