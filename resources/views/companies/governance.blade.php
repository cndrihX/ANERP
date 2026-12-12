<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Company governance · ANERP</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900 md:p-7">
<main class="mx-auto max-w-7xl space-y-6">
<header class="flex flex-wrap items-center justify-between gap-3"><div><p class="text-sm text-slate-500">{{ $company->name }}</p><h1 class="text-2xl font-bold">Company governance</h1><p class="text-sm text-slate-500">Department data, approvals, printers and access safeguards</p></div><a href="{{ route('dashboard') }}" class="rounded-full bg-white px-4 py-2 shadow-sm">Dashboard</a></header>
@if(session('status'))<div class="rounded-xl bg-blue-50 p-3 text-sm text-blue-800">{{ session('status') }}</div>@endif
@if($errors->any())<div class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>@endif

<section class="grid gap-5 xl:grid-cols-2">
<div class="rounded-2xl bg-white p-5 shadow-sm">
<h2 class="font-semibold">Table customisation request</h2><p class="mb-4 mt-1 text-xs text-slate-500">HR Managers can request employee columns. Department managers can request department-specific fields. The relevant HOD must approve before a definition is applied.</p>
<form method="POST" action="{{ route('company.governance.custom-fields.request') }}" class="grid gap-3 sm:grid-cols-2">@csrf
<select name="scope_type" class="rounded-xl bg-slate-100 p-3 text-sm"><option value="employee">Employee table</option><option value="department">Department table</option></select>
<select name="scope_key" class="rounded-xl bg-slate-100 p-3 text-sm"><option value="employees">HR / Employees</option><option value="finance">Finance</option><option value="sales">Sales</option><option value="payroll">Payroll</option><option value="warehouse">Warehouse / Logistics</option><option value="procurement">Purchasing</option><option value="merchandising">Retail / Merchandising</option></select>
<select name="change_type" class="rounded-xl bg-slate-100 p-3 text-sm"><option value="add">Add new column</option><option value="rename">Rename empty column</option><option value="update">Update empty column definition</option><option value="deactivate">Deactivate empty column</option></select>
<input name="field_key" placeholder="Existing / new field key" class="rounded-xl bg-slate-100 p-3 text-sm">
<input name="new_field_key" placeholder="Replacement key (rename only)" class="rounded-xl bg-slate-100 p-3 text-sm">
<input name="label" required placeholder="Column heading" class="rounded-xl bg-slate-100 p-3 text-sm">
<select name="data_type" class="rounded-xl bg-slate-100 p-3 text-sm"><option value="text">Text</option><option value="number">Number</option><option value="date">Date</option><option value="boolean">Yes / No</option><option value="email">Email</option></select>
<label class="flex items-center gap-2 text-xs"><input type="checkbox" name="is_required" value="1"> Required field</label>
<button class="rounded-full bg-blue-600 p-3 text-sm font-semibold text-white sm:col-span-2">Submit for HOD approval</button>
</form>
</div>

<div class="rounded-2xl bg-white p-5 shadow-sm">
<h2 class="font-semibold">Network printers</h2><p class="mb-4 mt-1 text-xs text-slate-500">Company System Admin only. These are managed printer destinations; browser printing still uses the user's workstation print dialog.</p>
@if(in_array($role,['owner','admin','company_admin'],true))
<form method="POST" action="{{ route('company.governance.printers.store') }}" class="grid gap-2 sm:grid-cols-2">@csrf
<input name="name" required placeholder="Printer name" class="rounded-xl bg-slate-100 p-3 text-sm"><input name="hostname" required placeholder="Hostname" class="rounded-xl bg-slate-100 p-3 text-sm">
<input name="ip_address" required placeholder="IP address" class="rounded-xl bg-slate-100 p-3 text-sm"><input name="gateway" placeholder="Gateway" class="rounded-xl bg-slate-100 p-3 text-sm">
<input name="dns_primary" placeholder="Primary DNS" class="rounded-xl bg-slate-100 p-3 text-sm"><input name="dns_secondary" placeholder="Secondary DNS" class="rounded-xl bg-slate-100 p-3 text-sm">
<input name="subnet_mask" placeholder="Subnet mask / prefix" class="rounded-xl bg-slate-100 p-3 text-sm"><input name="port" type="number" min="1" max="65535" value="631" required class="rounded-xl bg-slate-100 p-3 text-sm">
<select name="protocol" class="rounded-xl bg-slate-100 p-3 text-sm"><option value="ipp">IPP</option><option value="socket">RAW socket</option><option value="lpd">LPD</option></select>
<button class="rounded-full bg-blue-600 p-3 text-sm font-semibold text-white sm:col-span-2">Save printer</button></form>
@endif
<div class="mt-4 space-y-2">@forelse($printers as $printer)<div class="rounded-xl bg-slate-50 p-3 text-xs"><b>{{ $printer->name }}</b> · {{ $printer->hostname }} · {{ $printer->ip_address }}:{{ $printer->port }}<div class="text-slate-500">Gateway {{ $printer->gateway ?: '—' }} · DNS {{ $printer->dns_primary ?: '—' }} / {{ $printer->dns_secondary ?: '—' }} · Subnet {{ $printer->subnet_mask ?: '—' }} · {{ $printer->is_active ? 'Active' : 'Disabled' }}</div>
@if(in_array($role,['owner','admin','company_admin'],true))
<form method="POST" action="{{ route('company.governance.printers.update',$printer->id) }}" class="mt-2 grid gap-2 sm:grid-cols-3">@csrf @method('PATCH')
<input name="name" value="{{ $printer->name }}" required class="rounded-lg bg-white p-2"><input name="hostname" value="{{ $printer->hostname }}" required class="rounded-lg bg-white p-2"><input name="ip_address" value="{{ $printer->ip_address }}" required class="rounded-lg bg-white p-2"><input name="gateway" value="{{ $printer->gateway }}" placeholder="Gateway" class="rounded-lg bg-white p-2"><input name="dns_primary" value="{{ $printer->dns_primary }}" placeholder="Primary DNS" class="rounded-lg bg-white p-2"><input name="dns_secondary" value="{{ $printer->dns_secondary }}" placeholder="Secondary DNS" class="rounded-lg bg-white p-2"><input name="subnet_mask" value="{{ $printer->subnet_mask }}" placeholder="Subnet" class="rounded-lg bg-white p-2"><input name="port" type="number" value="{{ $printer->port }}" min="1" max="65535" required class="rounded-lg bg-white p-2"><select name="protocol" class="rounded-lg bg-white p-2"><option value="ipp" @selected($printer->protocol==='ipp')>IPP</option><option value="socket" @selected($printer->protocol==='socket')>Socket</option><option value="lpd" @selected($printer->protocol==='lpd')>LPD</option></select><label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked($printer->is_active)> Active</label><button class="font-semibold text-blue-700">Update printer</button></form>
<form method="POST" action="{{ route('company.governance.printers.destroy',$printer->id) }}" class="mt-2">@csrf @method('DELETE')<button class="text-[10px] font-semibold text-red-700">Remove printer</button></form>
@endif</div>@empty<p class="text-xs text-slate-500">No printers configured.</p>@endforelse</div>
</div>
</section>

<section class="grid gap-5 xl:grid-cols-2">
<div class="rounded-2xl bg-white p-5 shadow-sm">
<h2 class="font-semibold">Departments</h2><p class="mb-3 mt-1 text-xs text-slate-500">Only new empty departments can be renamed or deleted. Existing departments with employee data are locked.</p>
@if(in_array($role,['owner','admin','company_admin'],true))
<form method="POST" action="{{ route('company.governance.departments.store') }}" class="mb-4 grid gap-2 sm:grid-cols-3">@csrf<input name="code" required placeholder="CODE" class="rounded-xl bg-slate-100 p-3 text-sm"><input name="name" required placeholder="Department name" class="rounded-xl bg-slate-100 p-3 text-sm"><button class="rounded-full bg-blue-600 p-3 text-sm font-semibold text-white">Add department</button></form>
@endif
<div class="space-y-2">@forelse($departments as $department)<div class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-slate-50 p-3 text-sm"><div><b>{{ $department->name }}</b><span class="ml-2 text-xs text-slate-500">{{ $department->code }}</span></div>@if(!$department->is_system && in_array($role,['owner','admin','company_admin'],true))<div class="flex gap-2"><form method="POST" action="{{ route('company.governance.departments.update',$department->id) }}">@csrf @method('PATCH')<input name="name" required value="{{ $department->name }}" class="w-36 rounded-lg bg-white p-2 text-xs"><button class="text-xs font-semibold text-blue-700">Rename</button></form><form method="POST" action="{{ route('company.governance.departments.destroy',$department->id) }}">@csrf @method('DELETE')<button class="text-xs font-semibold text-red-700">Delete</button></form></div>@endif</div>@empty<p class="text-xs text-slate-500">No custom departments created yet.</p>@endforelse</div>
</div>

<div class="rounded-2xl bg-white p-5 shadow-sm">
<h2 class="font-semibold">Per-user concurrent sessions</h2><p class="mb-3 mt-1 text-xs text-slate-500">Company System Admin can set a policy from one to five sessions per account.</p>
@if(in_array($role,['owner','admin','company_admin'],true))
<div class="space-y-3">@foreach($users as $user)<form method="POST" action="{{ route('company.governance.sessions.update',$user->id) }}" class="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-slate-50 p-3">@csrf @method('PUT')<div class="text-xs"><b>{{ $user->name }}</b><div class="text-slate-500">{{ $user->email }}</div></div><div class="flex items-center gap-2"><input type="number" name="max_sessions" min="1" max="5" value="{{ $sessionPolicies->firstWhere('user_id',$user->id)->max_sessions ?? 1 }}" class="w-16 rounded-lg bg-white p-2 text-sm"><button class="text-xs font-semibold text-blue-700">Save</button></div></form>@endforeach</div>
@endif
</div>
</section>

<section class="rounded-2xl bg-white p-5 shadow-sm">
<h2 class="font-semibold">Pending table customisation approvals</h2>
<div class="mt-3 space-y-2">@forelse($customizationRequests as $item)<div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-slate-50 p-3 text-xs"><div><b>{{ strtoupper($item->scope_type) }} · {{ $item->scope_key }}</b><div>{{ $item->change_type }} · {{ $item->label }} · {{ $item->field_key ?: 'new field' }} · {{ $item->status }}</div></div>@if($item->status==='pending')<form method="POST" action="{{ route('company.governance.custom-fields.decide',$item->id) }}" class="flex gap-2">@csrf<select name="decision" class="rounded-lg bg-white p-2"><option value="approve">Approve</option><option value="reject">Reject</option></select><input name="decision_note" placeholder="Note (optional)" class="w-32 rounded-lg bg-white p-2"><button class="font-semibold text-blue-700">Submit</button></form>@endif</div>@empty<p class="text-xs text-slate-500">No customisation requests.</p>@endforelse</div>
</section>

<section class="grid gap-5 xl:grid-cols-2">
<div class="rounded-2xl bg-white p-5 shadow-sm"><h2 class="font-semibold">Product price / fee / SKU approvals</h2><div class="mt-3 space-y-2">@forelse($priceRequests as $item)<div class="rounded-xl bg-slate-50 p-3 text-xs"><b>{{ $item->product_name }}</b> · {{ $item->status }}<div>SKU: {{ $item->old_sku }} → {{ $item->new_sku }} · Price: {{ $item->old_selling_price }} → {{ $item->new_selling_price }} · Fee: {{ $item->old_fee }} → {{ $item->new_fee }}</div>@if($item->status==='pending' && in_array($role,['owner','admin','company_admin','sales_rsm','merchandising_hod'],true))<form method="POST" action="{{ route('company.governance.products.decide',$item->id) }}" class="mt-2 flex gap-2">@csrf<select name="decision" class="rounded-lg bg-white p-2"><option value="approve">Approve</option><option value="reject">Reject</option></select><button class="font-semibold text-blue-700">Submit</button></form>@endif</div>@empty<p class="text-xs text-slate-500">No product changes awaiting approval.</p>@endforelse</div></div>
<div class="rounded-2xl bg-white p-5 shadow-sm"><h2 class="font-semibold">Employee deletion requests</h2><div class="mt-3 space-y-2">@forelse($deletionRequests as $item)<div class="rounded-xl bg-slate-50 p-3 text-xs"><b>{{ $item->employee_number }} · {{ $item->first_name }} {{ $item->last_name }}</b><div>Status: {{ $item->status }}</div>@if($item->status==='pending_admin' && in_array($role,['owner','admin','company_admin'],true))<form method="POST" action="{{ route('company.governance.employees.deletion.decide',$item->id) }}" class="mt-2 grid gap-2">@csrf<select name="decision" class="rounded-lg bg-white p-2"><option value="approve">Approve (backup + deactivate)</option><option value="reject">Reject</option></select><select name="reassigned_to" class="rounded-lg bg-white p-2"><option value="">No reassignment required</option>@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select><input name="decision_note" placeholder="Decision note" class="rounded-lg bg-white p-2"><button class="font-semibold text-blue-700">Submit decision</button></form>@endif</div>@empty<p class="text-xs text-slate-500">No deletion requests.</p>@endforelse</div></div>
</section>
</main></body></html>
