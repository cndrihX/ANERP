@php($selectedPermissions = isset($role) ? $role['permissions'] : [])
<div class="mt-4 rounded-xl border border-slate-200 bg-white p-3">
 <div class="mb-2 text-[10px] font-semibold uppercase tracking-wide text-slate-500">CRUD operations</div>
 <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
 @foreach(($module['key'] === 'audit' ? ['read'] : ['read','create','update','delete']) as $action)
 <label class="flex items-center gap-2 text-[11px] text-slate-600">
 <input type="checkbox" name="permissions[]" value="crud.{{ $module['key'] }}.{{ $submodule['key'] }}.{{ $action }}" class="rounded" @checked(in_array('crud.'.$module['key'].'.'.$submodule['key'].'.'.$action,$selectedPermissions,true))>
 <span>{{ ucfirst($action) }}</span></label>
 @endforeach
 </div>
 @if($module['key']==='audit')<p class="mt-2 text-[10px] text-slate-400">Audit is read-only; no create, update or delete grants are defined.</p>@endif
</div>