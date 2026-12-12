<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Department approval workflows · ANERP</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900 md:p-8"><main class="mx-auto max-w-7xl space-y-6">
<header class="rounded-3xl bg-white p-6 shadow-sm"><a href="{{ route('dashboard') }}" class="text-sm text-blue-600">← Dashboard</a><h1 class="mt-2 text-2xl font-bold">Department approval workflows</h1><p class="mt-1 text-sm text-slate-500">{{ $company->name }} · Per-module, submodule and operation approval rules</p></header>
@if(session('status'))<div class="rounded-2xl bg-blue-50 p-4 text-sm text-blue-800">{{ session('status') }}</div>@endif
@if($errors->any())<div class="rounded-2xl bg-red-50 p-4 text-sm text-red-700">{{ $errors->first() }}</div>@endif
<section class="rounded-2xl border border-blue-100 bg-blue-50 p-5 text-sm leading-6 text-blue-950">
 <p class="font-semibold">How approvals work</p>
 <p class="mt-1">A role must first have the relevant CRUD operation enabled. When approval is required, a manager or staff member can submit that operation but the ERP does not write it to the business table yet. The selected approver role receives an in-app notification and email; SMS is sent when the company SMS gateway and approver's linked mobile number are configured. An approver cannot approve their own request.</p>
 <p class="mt-2 text-xs">Select either approver roles or one/two named employee accounts for the normal approval queue. Named accounts must be active company members and hold the relevant module approval permission. For ordered stages, select a role or one/two named people at each stage. Selected named people take precedence over the role selector for that stage.</p>
 <p class="mt-2 text-xs">The designated HOD/approver roles and Company Owner/Admin are direct-action roles by default. Add a Manager to the direct-action list to let that role execute the selected operation without an HOD queue. This setting never grants CRUD rights by itself.</p>
 <p class="mt-2 text-xs">For stronger controls, configure ordered stages—for example Department HOD, then Finance/Executive HOD. ANERP keeps the request pending between stages and executes the underlying transaction only after the final stage.</p>
</section>
<form method="POST" action="{{ route('company.approval-policies.update') }}" class="space-y-5">@csrf
@foreach($modules as $module)
<details open class="overflow-hidden rounded-3xl bg-white shadow-sm">
 <summary class="cursor-pointer border-b border-slate-100 p-5"><div class="font-semibold">{{ $module['name'] }}</div><div class="mt-1 text-xs text-slate-500">{{ $module['description'] }}</div></summary>
 <div class="space-y-4 p-4">
 @foreach($module['submodules'] as $submodule)
 <section class="rounded-2xl border border-slate-100 p-4">
  <h3 class="font-semibold">{{ $submodule['name'] }}</h3>
  <div class="mt-3 grid gap-3 xl:grid-cols-3">
  @foreach(['create','update','delete'] as $action)
  @php($policyKey = $module['key'].'.'.$submodule['key'].'.'.$action)
  @php($rule = $policies[$policyKey] ?? ['approval_required'=>true,'approver_role_codes'=>[],'direct_role_codes'=>['owner','admin'],'approval_stage_role_codes'=>[]])
  @php($stageRoles = $rule['approval_stage_role_codes'] ?? [])
  @php($stageUsers = $rule['approval_stage_user_ids'] ?? [])
  @php($approverUsers = $rule['approver_user_ids'] ?? [])
  <div class="rounded-xl bg-slate-50 p-3">
   <div class="flex items-center justify-between gap-2"><span class="text-xs font-semibold">{{ ucfirst($action) }}</span><label class="flex items-center gap-2 text-[10px]"><input type="checkbox" name="policies[{{ $module['key'] }}][{{ $submodule['key'] }}][{{ $action }}][approval_required]" value="1" @checked($rule['approval_required'])> Require approval</label></div>
   <label class="mt-3 block text-[10px] font-semibold text-slate-500">Approver / HOD roles<select multiple size="5" name="policies[{{ $module['key'] }}][{{ $submodule['key'] }}][{{ $action }}][approver_roles][]" class="mt-1 w-full rounded-lg bg-white p-2 text-[11px]">
    @foreach($roles as $role)<option value="{{ $role['code'] }}" @selected(in_array($role['code'],$rule['approver_role_codes'],true))>{{ $role['name'] }}</option>@endforeach
   </select></label>
   <label class="mt-3 block text-[10px] font-semibold text-slate-500">Specific named approvers (optional; overrides approver roles)
    <select multiple size="4" name="policies[{{ $module['key'] }}][{{ $submodule['key'] }}][{{ $action }}][approver_users][]" class="mt-1 w-full rounded-lg bg-white p-2 text-[11px]">
     @foreach($companyUsers as $person)
      <option value="{{ $person->id }}" @selected(in_array((int)$person->id,array_map('intval',$approverUsers),true))>{{ $person->department_code ? str_replace('_',' ',ucfirst($person->department_code)).' · ' : '' }}{{ $person->name }} — {{ $person->email }} · {{ $person->role_code }}</option>
     @endforeach
    </select>
    <span class="mt-1 block text-[10px] font-normal text-slate-400">Choose one or two active employees. They must have this module's approval permission.</span>
   </label>
   <label class="mt-3 block text-[10px] font-semibold text-slate-500">Roles allowed to act directly<select multiple size="5" name="policies[{{ $module['key'] }}][{{ $submodule['key'] }}][{{ $action }}][direct_roles][]" class="mt-1 w-full rounded-lg bg-white p-2 text-[11px]">
    @foreach($roles as $role)<option value="{{ $role['code'] }}" @selected(in_array($role['code'],$rule['direct_role_codes'],true))>{{ $role['name'] }}</option>@endforeach
   </select></label>
   <div class="mt-3 rounded-lg bg-white p-3">
    <div class="text-[10px] font-semibold text-slate-600">Sequential approval (optional)</div>
    <p class="mt-1 text-[10px] leading-4 text-slate-400">Choose up to four distinct roles. Each stage must approve in order before ANERP applies the change. Leave all blank to use the normal any-one-approver rule above.</p>
    <div class="mt-2 grid gap-3 sm:grid-cols-2">
     @foreach(range(0,3) as $stageIndex)
     <div class="rounded-lg bg-slate-50 p-2">
      <label class="block text-[10px] text-slate-500">Stage {{ $stageIndex + 1 }} · role
       <select name="policies[{{ $module['key'] }}][{{ $submodule['key'] }}][{{ $action }}][stage_roles][{{ $stageIndex }}]" class="mt-1 w-full rounded-lg bg-white p-2 text-[10px]">
        <option value="">Use named people / not used</option>
        @foreach($roles as $role)<option value="{{ $role['code'] }}" @selected(($stageRoles[$stageIndex] ?? '') === $role['code'])>{{ $role['name'] }}</option>@endforeach
       </select>
      </label>
      <label class="mt-2 block text-[10px] text-slate-500">Stage {{ $stageIndex + 1 }} · named approvers (up to 2)
       <select multiple size="3" name="policies[{{ $module['key'] }}][{{ $submodule['key'] }}][{{ $action }}][stage_users][{{ $stageIndex }}][]" class="mt-1 w-full rounded-lg bg-white p-2 text-[10px]">
        @foreach($companyUsers as $person)
         <option value="{{ $person->id }}" @selected(in_array((int)$person->id,array_map('intval',$stageUsers[$stageIndex] ?? []),true))>{{ $person->department_code ? str_replace('_',' ',ucfirst($person->department_code)).' · ' : '' }}{{ $person->name }} — {{ $person->role_code }}</option>
        @endforeach
       </select>
      </label>
     </div>
     @endforeach
    </div>
   </div>
   <p class="mt-2 text-[10px] text-slate-400">Owner and Admin remain emergency direct administrators. Every approver must have this module's approval permission.</p>
  </div>
  @endforeach
  </div>
 </section>
 @endforeach
 </div>
</details>
@endforeach
<div class="sticky bottom-3 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-white p-4 shadow-lg"><p class="text-xs text-slate-500">Changes apply to new requests. Existing pending requests keep their original approver-role snapshot.</p><button class="rounded-full bg-blue-600 px-5 py-3 text-sm font-semibold text-white">Save approval policies</button></div>
</form>
</main></body></html>