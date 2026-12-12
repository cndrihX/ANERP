<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Scanner devices · ANERP</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900 md:p-8">
<main class="mx-auto max-w-6xl space-y-6">
<header class="flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-white p-6 shadow-sm">
  <div><a href="{{ route('dashboard') }}" class="text-sm text-blue-600">← ANERP workspace</a><h1 class="mt-2 text-2xl font-bold">Mobile scanner devices</h1><p class="mt-1 text-sm text-slate-500">Register, assign and revoke warehouse-scoped Android scanner credentials.</p></div>
  <a href="{{ route('company.users.index') }}" class="rounded-full bg-slate-100 px-5 py-3 text-sm font-semibold">Company administration</a>
</header>
<div id="message" class="hidden rounded-2xl p-4 text-sm"></div>
<section class="rounded-3xl bg-white p-6 shadow-sm">
  <h2 class="text-lg font-semibold">Register a scanner device</h2>
  <p class="mt-1 text-sm text-slate-500">The device token is displayed only once. Copy it into the ANERP Scanner app and store it securely. Tokens expire after 90 days.</p>
  <form id="issue-form" class="mt-5 grid gap-3 md:grid-cols-[1fr_1fr_auto]">
    <input name="name" required minlength="3" maxlength="120" placeholder="Device name (e.g. Lae Stocktake Tablet 01)" class="rounded-xl bg-slate-100 px-4 py-3 text-sm">
    <select name="warehouse_id" required class="rounded-xl bg-slate-100 px-4 py-3 text-sm"><option value="">Select assigned warehouse</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>@endforeach</select>
    <button class="rounded-full bg-blue-600 px-5 py-3 text-sm font-semibold text-white">Issue device token</button>
  </form>
  <div id="token-panel" class="mt-4 hidden rounded-2xl border border-amber-200 bg-amber-50 p-4">
    <p class="font-semibold text-amber-900">Copy this token now — it will not be shown again.</p>
    <code id="issued-token" class="mt-2 block break-all text-xs text-amber-950"></code>
    <button id="copy-token" type="button" class="mt-3 rounded-full bg-amber-900 px-4 py-2 text-xs font-semibold text-white">Copy token</button>
  </div>
</section>
<section class="overflow-hidden rounded-3xl bg-white shadow-sm">
  <div class="border-b border-slate-100 p-6"><h2 class="text-lg font-semibold">Registered devices</h2><p class="mt-1 text-sm text-slate-500">Revocation takes effect on the next API request. A revoked device cannot be reactivated; issue a replacement token.</p></div>
  <div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="p-4">Device</th><th class="p-4">Warehouse</th><th class="p-4">Last used</th><th class="p-4">Expires</th><th class="p-4">Status</th><th class="p-4">Action</th></tr></thead><tbody id="device-rows" class="divide-y divide-slate-100">
  @forelse($devices as $device)
  <tr><td class="p-4 font-semibold">{{ $device->name }}<div class="text-xs font-normal text-slate-500">ID {{ $device->id }}</div></td><td class="p-4">{{ $device->warehouse_name ?? 'Warehouse unavailable' }}</td><td class="p-4">{{ $device->last_used_at ?? 'Never' }}</td><td class="p-4">{{ $device->expires_at }}</td><td class="p-4">@if($device->revoked_at)<span class="rounded-full bg-red-50 px-3 py-1 text-xs text-red-700">Revoked</span>@elseif(\Illuminate\Support\Carbon::parse($device->expires_at)->isPast())<span class="rounded-full bg-amber-50 px-3 py-1 text-xs text-amber-800">Expired</span>@else<span class="rounded-full bg-emerald-50 px-3 py-1 text-xs text-emerald-700">Active</span>@endif</td><td class="p-4">@if(!$device->revoked_at && !\Illuminate\Support\Carbon::parse($device->expires_at)->isPast())<button data-revoke="{{ $device->id }}" class="revoke rounded-full bg-red-50 px-3 py-2 text-xs font-semibold text-red-700">Revoke</button>@else<span class="text-xs text-slate-400">—</span>@endif</td></tr>
  @empty<tr><td colspan="6" class="p-6 text-slate-500">No scanner devices registered yet.</td></tr>@endforelse
  </tbody></table></div>
</section>
</main>
<script>
const csrf = @json(csrf_token());
const issueUrl = @json(route('api.scanner.devices.issue'));
const revokeBase = @json(url('/api/v1/scanner/devices'));
const message = document.getElementById('message');
function notify(text, ok=true) { message.textContent=text; message.className='rounded-2xl p-4 text-sm '+(ok?'bg-blue-50 text-blue-800':'bg-red-50 text-red-700'); }
document.getElementById('issue-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const form = new FormData(event.currentTarget);
  try {
    const response = await fetch(issueUrl,{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':csrf,'Accept':'application/json'},body:JSON.stringify({name:form.get('name'),warehouse_id:Number(form.get('warehouse_id'))})});
    const data = await response.json();
    if(!response.ok) throw new Error(data.message || data.error || 'Unable to issue device token.');
    document.getElementById('issued-token').textContent=data.token;
    document.getElementById('token-panel').classList.remove('hidden');
    notify('Device registered. Copy the one-time token before leaving this page.');
    event.currentTarget.reset();
    setTimeout(()=>location.reload(),15000);
  } catch(error) { notify(error.message || 'Device registration failed.',false); }
});
document.getElementById('copy-token').addEventListener('click', async () => {
  await navigator.clipboard.writeText(document.getElementById('issued-token').textContent);
  notify('Device token copied. Keep it private.');
});
document.getElementById('device-rows').addEventListener('click', async (event) => {
  const button=event.target.closest('[data-revoke]');
  if(!button) return;
  if(!confirm('Revoke this scanner device now? The token will stop working immediately.')) return;
  try {
    const response=await fetch(revokeBase+'/'+button.dataset.revoke,{method:'DELETE',headers:{'X-CSRF-TOKEN':csrf,'Accept':'application/json'}});
    const data=await response.json();
    if(!response.ok) throw new Error(data.message || 'Unable to revoke device.');
    notify('Device token revoked.');
    location.reload();
  } catch(error) { notify(error.message || 'Device revocation failed.',false); }
});
</script>
</body></html>
