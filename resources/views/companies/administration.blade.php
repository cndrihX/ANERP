<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Company access · ANERP</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900   md:p-8"><main class="mx-auto max-w-6xl space-y-6">
<header class="flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-white p-6 shadow-sm "><div><a href="{{ route('dashboard') }}" class="text-sm text-blue-600">← ANERP workspace</a><h1 class="mt-2 text-2xl font-bold">Company access</h1><p class="text-sm text-slate-500">{{ $company->name }} · Users, roles and branch access</p></div><div class="flex flex-wrap gap-2"><a href="{{ route('company.roles.index') }}" class="rounded-full bg-blue-600 px-5 py-3 text-sm font-semibold text-white">Roles & module access</a><a href="{{ route('company.audit') }}" class="rounded-full bg-slate-100 px-5 py-3 text-sm font-semibold ">Audit history</a></div></header>
@if(session('status'))<div class="rounded-2xl bg-blue-50 p-4 text-sm text-blue-800  ">{{ session('status') }}</div>@endif
@if(session('invitation_url'))<section class="rounded-2xl bg-amber-50 p-4 text-amber-950  "><p class="font-semibold">One-time invitation link</p><p class="mt-1 break-all text-sm">{{ session('invitation_url') }}</p><p class="mt-1 text-xs">Share privately. Expires after seven days.</p></section>@endif
@if($errors->any())<div class="rounded-2xl bg-red-50 p-4 text-sm text-red-700  ">{{ $errors->first() }}</div>@endif
<section class="rounded-3xl bg-white p-6 shadow-sm "><h2 class="text-lg font-semibold">Invite a user</h2><p class="mt-1 text-sm text-slate-500">Single-use invitation, valid for seven days. Existing users sign in with the invited email.</p><form method="POST" action="{{ route('company.users.invite') }}" class="mt-5 grid gap-3 md:grid-cols-4">@csrf
<input name="email" type="email" required placeholder="name@company.com" class="rounded-xl bg-slate-100 px-4 py-3 text-sm ">
<select name="role_code" required class="rounded-xl bg-slate-100 px-4 py-3 text-sm ">@foreach($roles as $role)@if(!in_array($role['code'],['owner','admin'])||$isOwner)<option value="{{ $role['code'] }}">{{ $role['name'] }}</option>@endif @endforeach</select>
<select name="branch_id" class="rounded-xl bg-slate-100 px-4 py-3 text-sm "><option value="">All company branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}">{{ $branch->name }}</option>@endforeach</select>
<button class="rounded-full bg-blue-600 px-5 py-3 text-sm font-semibold text-white">Send invitation</button></form></section>
<section class="overflow-hidden rounded-3xl bg-white shadow-sm "><div class="p-6"><h2 class="text-lg font-semibold">Company members</h2><p class="text-sm text-slate-500">Suspension affects this company only.</p></div><div class="divide-y divide-slate-100 ">
@forelse($users as $member)<form method="POST" action="{{ route('company.users.update',$member->id) }}" class="grid gap-3 p-5 md:grid-cols-[1.4fr_1fr_1fr_auto] md:items-center">@csrf @method('PATCH')
<div><div class="font-semibold">{{ $member->name }}</div><div class="text-sm text-slate-500">{{ $member->email }}</div><div class="mt-1 text-xs {{ $member->pivot->is_active?'text-emerald-600':'text-red-600' }}">{{ $member->pivot->is_active?'Active':'Suspended' }} · {{ $branchNames[$member->pivot->branch_id] ?? 'All branches' }}</div></div>
<select name="role_code" class="rounded-xl bg-slate-100 px-3 py-3 text-sm ">@foreach($roles as $role)@if(!in_array($role['code'],['owner','admin'])||$isOwner)<option value="{{ $role['code'] }}" @selected($member->pivot->role_code===$role['code'])>{{ $role['name'] }}</option>@endif @endforeach</select>
<select name="branch_id" class="rounded-xl bg-slate-100 px-3 py-3 text-sm "><option value="">All company branches</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((int)$member->pivot->branch_id===$branch->id)>{{ $branch->name }}</option>@endforeach</select>
<div class="flex flex-wrap items-center gap-2"><label class="flex items-center gap-2 text-xs"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($member->pivot->is_active)> Active</label><button class="rounded-full bg-slate-100 px-4 py-2 text-xs font-semibold ">Save</button></div></form>
@if(!in_array($member->pivot->role_code,['owner','admin']))
<form method="POST" action="{{ route('company.users.permissions',$member->id) }}" class="border-t border-slate-100 bg-slate-50 p-5  ">
 @csrf @method('PATCH')
 <div class="flex flex-wrap items-center justify-between gap-2"><div><h3 class="text-sm font-semibold">Additional module access · {{ $member->name }}</h3><p class="mt-1 text-xs text-slate-500">Grant extra day-to-day module access for this employee's position. HOD approvals, posting authority and company administration remain role-controlled.</p></div><button class="rounded-full bg-blue-600 px-4 py-2 text-xs font-semibold text-white">Save module access</button></div>
 <div class="mt-4 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
  @foreach($permissionOptions as $permission)
   <label class="flex items-start gap-2 rounded-xl bg-white px-3 py-2 text-xs ">
    <input type="checkbox" name="permissions[]" value="{{ $permission }}" @checked(in_array($permission,$memberPermissionOverrides[$member->id]??[],true)) class="mt-0.5">
    <span>{{ str($permission)->replace('.',' · ')->replace('_',' ')->title() }}</span>
   </label>
  @endforeach
 </div>
</form>
@endif
@empty<div class="p-6 text-sm text-slate-500">No members found.</div>@endforelse</div></section>
<section class="overflow-hidden rounded-3xl bg-white shadow-sm "><div class="p-6"><h2 class="text-lg font-semibold">Pending invitations</h2></div><div class="divide-y divide-slate-100 ">@forelse($invitations as $invite)<div class="flex flex-wrap items-center justify-between gap-3 p-5"><div><div class="font-medium">{{ $invite->email }}</div><div class="text-xs text-slate-500">{{ $roleNames[$invite->role_code] ?? str($invite->role_code)->replace('_',' ')->title() }} · Expires {{ \Illuminate\Support\Carbon::parse($invite->expires_at)->toDayDateTimeString() }}</div></div><form method="POST" action="{{ route('company.invitations.revoke',$invite->id) }}">@csrf @method('DELETE')<button class="rounded-full bg-red-50 px-4 py-2 text-xs font-semibold text-red-700  ">Revoke</button></form></div>@empty<div class="p-6 text-sm text-slate-500">No pending invitations.</div>@endforelse</div></section>
</main></body></html>
