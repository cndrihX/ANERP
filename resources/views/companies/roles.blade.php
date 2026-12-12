<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Roles & module access · ANERP</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900 md:p-8">
<main class="mx-auto max-w-7xl space-y-6">
<header class="flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-white p-6 shadow-sm">
  <div><a href="{{ route('company.users.index') }}" class="text-sm text-blue-600">← Company access</a><h1 class="mt-2 text-2xl font-bold">Role & module designer</h1><p class="text-sm text-slate-500">{{ $company->name }} · Company-defined roles and submodule access</p></div>
</header>
@if(session('status'))<div class="rounded-2xl bg-blue-50 p-4 text-sm text-blue-800">{{ session('status') }}</div>@endif
@if($errors->any())<div class="rounded-2xl bg-red-50 p-4 text-sm text-red-700">{{ $errors->first() }}</div>@endif

<section class="rounded-3xl border border-blue-100 bg-blue-50/70 p-5">
  <h2 class="font-semibold text-blue-950">How role customisation works</h2>
  <p class="mt-2 text-sm leading-6 text-blue-900">Choose a role name and description, then customise module visibility and each submodule's Create, Read, Update and Delete operations independently. Read access does not automatically grant write access. Approval and posting permissions remain separate protected business controls. Built-in profiles can be renamed and tailored; Company Owner and Company Administrator remain protected. You can create additional roles such as Finance HOD, Payroll HOD, HR HOD, IT Manager or branch-specific positions.</p>
  <p class="mt-2 text-xs leading-5 text-blue-800">A permission can only expose a route and operation already implemented in ANERP. New application functionality must first be added to the OVA route/controller catalogue. High-risk actions such as posting, approvals, role management and audit access remain explicit permissions.</p>
</section>

<section class="rounded-3xl bg-white p-6 shadow-sm">
  <h2 class="text-lg font-semibold">Create a custom role</h2>
  <p class="mt-1 text-sm text-slate-500">Create a named company role and choose its initial module and submodule permissions.</p>
  <form method="POST" action="{{ route('company.roles.store') }}" class="mt-5 space-y-5">
    @csrf
    <div class="grid gap-3 md:grid-cols-3">
      <label class="text-xs font-semibold text-slate-600">Department<select name="department_code" required class="mt-2 w-full rounded-xl bg-slate-100 px-4 py-3 text-sm font-normal">@foreach($departments as $code => $department)<option value="{{ $code }}">{{ $department['label'] }}</option>@endforeach</select></label>
      <label class="text-xs font-semibold text-slate-600">Role name<input name="name" required maxlength="100" placeholder="e.g. Branch IT Manager" class="mt-2 w-full rounded-xl bg-slate-100 px-4 py-3 text-sm font-normal"></label>
      <label class="text-xs font-semibold text-slate-600">Description<input name="description" maxlength="255" placeholder="Describe the role's responsibilities" class="mt-2 w-full rounded-xl bg-slate-100 px-4 py-3 text-sm font-normal"></label>
    </div>
    <div class="space-y-4">
      @foreach($modules as $module)
      <section class="rounded-2xl border border-slate-200 p-4">
        <h3 class="font-semibold">{{ $module['name'] }}</h3><p class="mt-1 text-xs text-slate-500">{{ $module['description'] }}</p>
        <div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
          @foreach($module['submodules'] as $submodule)
          <div class="rounded-xl bg-slate-50 p-3">
            <div class="text-xs font-semibold text-slate-800">{{ $submodule['name'] }}</div>
            <div class="mt-2 space-y-2">
              <p class="text-[10px] leading-4 text-slate-500">The Read permission below also grants access to open this submodule.</p>
              @foreach($submodule['permissions'] as $permission)
                @if(!in_array($permission, $submodule['view'], true) && !in_array($permission, $submodule['legacyView'] ?? [], true))
                <label class="flex items-start gap-2 text-[11px] text-slate-600"><input type="checkbox" name="permissions[]" value="{{ $permission }}" class="mt-0.5"><span>{{ str($permission)->replace('.',' · ')->replace('_',' ')->title() }}</span></label>
                @endif
              @endforeach
              @include('companies.partials.role-crud-permissions')
            </div>
          </div>
          @endforeach
        </div>
      </section>
      @endforeach
      @if(count($additionalPermissions))
      <section class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4">
        <h3 class="font-semibold text-amber-950">Additional registered capabilities</h3>
        <p class="mt-1 text-xs text-amber-800">These permissions are reserved in the current permission model but do not yet have a dedicated browser submodule route.</p>
        <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
          @foreach($additionalPermissions as $permission)
          <label class="flex items-start gap-2 text-xs text-slate-700"><input type="checkbox" name="permissions[]" value="{{ $permission }}" class="mt-0.5"><span>{{ str($permission)->replace('.',' · ')->replace('_',' ')->title() }}</span></label>
          @endforeach
        </div>
      </section>
      @endif
    </div>
    <button class="rounded-full bg-blue-600 px-5 py-3 text-sm font-semibold text-white">Create role</button>
  </form>
</section>

<section class="space-y-4">
  <div><h2 class="text-lg font-semibold">Existing role profiles</h2><p class="mt-1 text-sm text-slate-500">Edit role names, descriptions and module permissions. Changes apply to all members assigned to that role.</p></div>
  @foreach($roles as $role)
  <section class="overflow-hidden rounded-3xl bg-white shadow-sm">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-4">
      <div><div class="font-semibold">{{ $role['name'] }}</div><div class="mt-1 text-[11px] text-slate-500">{{ $role['department_name'] ?: 'Company-wide' }} · {{ $role['code'] }} · {{ $role['is_system'] ? 'Built-in profile' : 'Custom company role' }}</div></div>
      @if(in_array($role['code'],['owner','admin'],true))<span class="rounded-full bg-slate-100 px-3 py-1.5 text-[10px] font-semibold text-slate-500">Protected security role</span>@elseif(!$role['is_system'])<span class="rounded-full bg-blue-50 px-3 py-1.5 text-[10px] font-semibold text-blue-700">Customisable</span>@endif
    </div>
    @if(in_array($role['code'],['owner','admin'],true))
      <div class="p-5 text-sm text-slate-500">This built-in role retains full company authority and cannot be edited or deleted. Assign it only to trusted administrators.</div>
    @else
    <form method="POST" action="{{ route('company.roles.update',$role['code']) }}" class="space-y-5 p-5">
      @csrf @method('PATCH')
      <div class="grid gap-3 md:grid-cols-3">
        <label class="text-xs font-semibold text-slate-600">Department<select name="department_code" required class="mt-2 w-full rounded-xl bg-slate-100 px-4 py-3 text-sm font-normal">@foreach($departments as $code => $department)<option value="{{ $code }}" @selected($role['department_code']===$code)>{{ $department['label'] }}</option>@endforeach</select></label>
        <label class="text-xs font-semibold text-slate-600">Display name<input name="name" value="{{ $role['name'] }}" required maxlength="100" class="mt-2 w-full rounded-xl bg-slate-100 px-4 py-3 text-sm font-normal"></label>
        <label class="text-xs font-semibold text-slate-600">Description<input name="description" value="{{ $role['description'] }}" maxlength="255" class="mt-2 w-full rounded-xl bg-slate-100 px-4 py-3 text-sm font-normal"></label>
      </div>
      <div class="space-y-4">
        @foreach($modules as $module)
        <section class="rounded-2xl border border-slate-200 p-4">
          <h3 class="font-semibold">{{ $module['name'] }}</h3><p class="mt-1 text-xs text-slate-500">{{ $module['description'] }}</p>
          <div class="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @foreach($module['submodules'] as $submodule)
            <div class="rounded-xl bg-slate-50 p-3">
              <div class="text-xs font-semibold text-slate-800">{{ $submodule['name'] }}</div>
              <div class="mt-2 space-y-2">
                <p class="text-[10px] leading-4 text-slate-500">The Read permission below also grants access to open this submodule.</p>
                @foreach($submodule['permissions'] as $permission)
                  @if(!in_array($permission, $submodule['view'], true) && !in_array($permission, $submodule['legacyView'] ?? [], true))
                  <label class="flex items-start gap-2 text-[11px] text-slate-600"><input type="checkbox" name="permissions[]" value="{{ $permission }}" class="mt-0.5" @checked(in_array($permission,$role['permissions'],true))><span>{{ str($permission)->replace('.',' · ')->replace('_',' ')->title() }}</span></label>
                  @endif
                @endforeach
              </div>
              @include('companies.partials.role-crud-permissions')
            </div>
            @endforeach
          </div>
        </section>
        @endforeach
        @if(count($additionalPermissions))
        <section class="rounded-2xl border border-amber-200 bg-amber-50/60 p-4">
          <h3 class="font-semibold text-amber-950">Additional registered capabilities</h3>
          <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($additionalPermissions as $permission)
            <label class="flex items-start gap-2 text-xs text-slate-700"><input type="checkbox" name="permissions[]" value="{{ $permission }}" class="mt-0.5" @checked(in_array($permission,$role['permissions'],true))><span>{{ str($permission)->replace('.',' · ')->replace('_',' ')->title() }}</span></label>
            @endforeach
          </div>
        </section>
        @endif
      </div>
      <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-[11px] text-slate-400">Unchecked permissions are denied by the role's server-side access policy.</p>
        <div class="flex gap-2"><button class="rounded-full bg-blue-600 px-5 py-2.5 text-xs font-semibold text-white">Save role</button></div>
      </div>
    </form>
    @endif
    @if(!$role['is_system'])
    <div class="border-t border-slate-100 px-5 py-4">
      <form method="POST" action="{{ route('company.roles.destroy',$role['code']) }}" onsubmit="return confirm('Delete this custom role? It must not be assigned to any member or pending invitation.')" class="text-right">
        @csrf @method('DELETE')
        <button class="rounded-full bg-red-50 px-4 py-2 text-xs font-semibold text-red-700">Delete custom role</button>
      </form>
    </div>
    @endif
  </section>
  @endforeach
</section>
</main>
</body>
</html>
