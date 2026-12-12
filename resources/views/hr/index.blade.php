<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Human resources · ANERP</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900 md:p-7">
<main class="mx-auto max-w-7xl space-y-6">
<header class="flex flex-wrap items-center justify-between gap-3">
 <div><p class="text-sm text-slate-500">People operations</p><h1 class="text-2xl font-bold">Human resources · {{ ucfirst($section) }}</h1></div>
 <div class="flex flex-wrap gap-2"><a href="{{ route('dashboard') }}" class="rounded-full bg-white px-4 py-2 shadow-sm">Dashboard</a><a href="{{ route('approvals.index') }}" class="rounded-full bg-white px-4 py-2 shadow-sm">Approvals</a><a href="{{ route('company.governance.index') }}" class="rounded-full bg-white px-4 py-2 shadow-sm">Company governance</a></div>
</header>
@if(session('status'))<div class="rounded-xl bg-blue-50 p-3 text-sm text-blue-800">{{ session('status') }}</div>@endif
@if($errors->any())<div class="rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</div>@endif
<nav class="flex flex-wrap gap-2">
 @if($canViewPeople)<a href="{{ route('hr.index') }}" class="rounded-full px-4 py-2 text-xs font-semibold {{ $showPeople?'bg-blue-600 text-white':'bg-white text-slate-600' }}">Employee records</a>@endif
 @if($canViewLeave)<a href="{{ route('hr.leave.index') }}" class="rounded-full px-4 py-2 text-xs font-semibold {{ $showLeave?'bg-blue-600 text-white':'bg-white text-slate-600' }}">Leave management</a>@endif
 @if($canViewAttendance)<a href="{{ route('hr.attendance.index') }}" class="rounded-full px-4 py-2 text-xs font-semibold {{ $showAttendance?'bg-blue-600 text-white':'bg-white text-slate-600' }}">Attendance</a>@endif
</nav>

@if($showPeople)
<section class="space-y-5">
 @if($canCreateEmployee)
 <section class="rounded-2xl bg-white p-5 shadow-sm">
  <h2 class="mb-2 font-semibold">Add employee record</h2>
  <p class="mb-4 text-xs leading-5 text-slate-600">Employee records do not create login accounts or grant system access. Invite staff separately and assign their company role before linking a login to this employee profile.</p>
  @if($canManageUserAccess)<a href="{{ route('company.users.index') }}" class="mb-4 inline-flex rounded-full bg-blue-50 px-4 py-2 text-xs font-semibold text-blue-700">Invite staff / assign access role →</a>@endif
  <form method="POST" action="{{ route('hr.employees.store') }}" class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">@csrf
   <select name="user_id" class="rounded-xl bg-slate-100 p-3 text-sm"><option value="">No login account</option>@foreach($companyUsers as $companyUser)<option value="{{ $companyUser->id }}">{{ $companyUser->name }} — {{ $companyUser->email }}</option>@endforeach</select>
   <input name="employee_number" required placeholder="Employee number" class="rounded-xl bg-slate-100 p-3 text-sm">
   <input name="first_name" required placeholder="First name" class="rounded-xl bg-slate-100 p-3 text-sm">
   <input name="last_name" required placeholder="Last name" class="rounded-xl bg-slate-100 p-3 text-sm">
   <input name="email" type="email" placeholder="Personal email" class="rounded-xl bg-slate-100 p-3 text-sm">
   <input name="phone" placeholder="Phone (including country code)" class="rounded-xl bg-slate-100 p-3 text-sm">
   <input name="department" required placeholder="Department" class="rounded-xl bg-slate-100 p-3 text-sm">
   <input name="job_title" placeholder="Job title" class="rounded-xl bg-slate-100 p-3 text-sm">
   <input name="employment_type" placeholder="Employment type" class="rounded-xl bg-slate-100 p-3 text-sm">
   <input name="hire_date" type="date" class="rounded-xl bg-slate-100 p-3 text-sm">
   <input name="base_salary" type="number" min="0" step="0.01" required placeholder="Base salary (PGK)" class="rounded-xl bg-slate-100 p-3 text-sm">
   <select name="pay_frequency" class="rounded-xl bg-slate-100 p-3 text-sm"><option value="monthly">Monthly</option><option value="fortnightly">Fortnightly</option><option value="weekly">Weekly</option></select>
   <select name="tax_residency" required class="rounded-xl bg-slate-100 p-3 text-sm"><option value="resident">PNG resident</option><option value="non_resident">Non-resident</option></select>
   <input name="annual_dependant_tax_credit" type="number" min="0" max="1050" step="0.01" placeholder="Annual dependant tax credit" class="rounded-xl bg-slate-100 p-3 text-sm">
   <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="employment_declaration_received" value="1"> Employment declaration received</label>
   <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="superannuation_opt_in" value="1"> Voluntary super opt-in</label>
   <label class="flex items-center gap-2 text-xs"><input type="checkbox" name="superannuation_exempt" value="1"> Documented super exemption</label>
   <input name="superannuation_exempt_reason" placeholder="Super exemption reason" class="rounded-xl bg-slate-100 p-3 text-sm">
   <input name="superannuation_fund" placeholder="Super fund" class="rounded-xl bg-slate-100 p-3 text-sm">
   <input name="superannuation_member_number" placeholder="Super member number" class="rounded-xl bg-slate-100 p-3 text-sm">
   @foreach($customFieldDefinitions as $field)
    <label class="text-xs text-slate-600">{{ $field->label }} @if($field->is_required)<span class="text-red-600">*</span>@endif
     @if($field->data_type==='boolean')<input type="checkbox" name="custom_fields[{{ $field->field_key }}]" value="1" class="ml-2">
     @else<input name="custom_fields[{{ $field->field_key }}]" type="{{ $field->data_type==='number'?'number':($field->data_type==='date'?'date':($field->data_type==='email'?'email':'text')) }}" class="mt-1 w-full rounded-xl bg-slate-100 p-3 text-sm" @if($field->is_required) required @endif>@endif
    </label>
   @endforeach
   <button class="rounded-full bg-blue-600 p-3 font-semibold text-white sm:col-span-2 xl:col-span-3">Submit employee creation</button>
  </form>
  <p class="mt-3 text-xs text-slate-500">If your role requires HOD approval, this request is queued and no employee record is created until approval.</p>
 </section>
 @else
 <section class="rounded-2xl bg-white p-5 text-sm text-slate-500 shadow-sm">You have Read access to employee records. Creation and changes are disabled for your role.</section>
 @endif

 <section class="overflow-hidden rounded-2xl bg-white shadow-sm">
  <div class="p-5"><h2 class="font-semibold">Employee directory</h2><p class="mt-1 text-xs text-slate-500">Employee details for your assigned company and branch scope.</p></div>
  @if($canExportRecords)
  <form id="hrBulkExportForm" method="POST" action="{{ route('exports.bulk') }}" class="flex flex-wrap items-center gap-2 px-5 pb-3">@csrf
   <input type="hidden" name="entity_type" value="employee"><input type="hidden" name="action" id="hrBulkAction" value="excel"><div id="hrBulkIds"></div>
   <input type="email" name="recipient" placeholder="Recipient email (email action)" class="rounded-xl bg-slate-100 p-2 text-xs">
   <button type="button" data-bulk-action="excel" class="rounded-full bg-blue-600 px-3 py-2 text-xs font-semibold text-white">Export Excel (CSV)</button>
   <button type="button" data-bulk-action="pdf" class="rounded-full bg-slate-800 px-3 py-2 text-xs font-semibold text-white">PDF</button>
   <button type="button" data-bulk-action="print" class="rounded-full bg-white px-3 py-2 text-xs font-semibold">Print</button>
   <button type="button" data-bulk-action="email" class="rounded-full bg-white px-3 py-2 text-xs font-semibold">Email selected</button>
  </form>
  @endif
  <div class="overflow-x-auto"><table class="w-full text-left text-sm">
   <thead class="bg-slate-50 text-slate-500"><tr>@if($canExportRecords)<th class="p-3"><input type="checkbox" id="hrSelectAll" aria-label="Select all employees"></th>@endif<th class="p-3">Employee</th><th class="p-3">Department / job title</th><th class="p-3">Login</th><th class="p-3">Status</th>@foreach($customFieldDefinitions as $field)<th class="p-3">{{ $field->label }}</th>@endforeach<th class="p-3">Attachments</th>@if($canUpdateEmployee||$canRequestEmployeeDeletion)<th class="p-3">Actions</th>@endif</tr></thead>
   <tbody>
   @forelse($employees as $e)
   <tr class="border-t align-top">@if($canExportRecords)<td class="p-3"><input type="checkbox" class="hr-bulk-record" value="{{ $e->id }}"></td>@endif<td class="p-3"><b>{{ $e->employee_number }}</b><div>{{ $e->first_name }} {{ $e->last_name }}</div></td>
    <td class="p-3">{{ $e->department }}<div class="text-xs text-slate-500">{{ $e->job_title }}</div></td>
    <td class="p-3 text-xs">@if($e->user_id)<span class="font-semibold text-blue-700">Login linked</span>@else<span class="text-slate-500">No login</span>@endif</td>
    <td class="p-3 capitalize">{{ $e->status }}</td>
    @foreach($customFieldDefinitions as $field)<td class="p-3 text-xs">{{ data_get($e->custom_fields ?? [], $field->field_key, '—') }}</td>@endforeach
    <td class="min-w-[220px] p-3">
     @if($canUploadEmployeeAttachments)
      <form method="POST" enctype="multipart/form-data" action="{{ route('hr.employees.attachments.store',$e->id) }}" class="space-y-2">@csrf
       <input type="file" name="attachment" required accept=".jpg,.jpeg,.png,.webp,.pdf" class="block w-full text-[10px]">
       <input name="description" placeholder="ID photo / supporting document" class="w-full rounded-lg bg-slate-100 p-2 text-[10px]">
       <button class="rounded-full bg-blue-50 px-3 py-1 text-[10px] font-semibold text-blue-700">Upload attachment</button>
      </form>
     @endif
     @foreach($employeeAttachments->get($e->id, collect()) as $attachment)
      <a href="{{ route('hr.employees.attachments.download',$attachment->id) }}" class="mt-1 block text-[10px] font-semibold text-blue-700">{{ $attachment->original_name }}</a>
     @endforeach
    </td>
    @if($canUpdateEmployee||$canRequestEmployeeDeletion)
    <td class="min-w-[260px] p-3">
     @if($canUpdateEmployee)
     <details><summary class="cursor-pointer text-xs font-semibold text-blue-700">Edit employee</summary>
      <form method="POST" action="{{ route('hr.employees.update',$e->id) }}" class="mt-3 grid gap-2">@csrf @method('PATCH')
       @php($currentLoginSelectable = !$e->user_id || $companyUsers->pluck('id')->contains($e->user_id))
       @if($currentLoginSelectable)
        <select name="user_id" class="rounded-lg bg-slate-100 p-2 text-xs"><option value="" @selected(!$e->user_id)>No login account</option>@foreach($companyUsers as $companyUser)<option value="{{ $companyUser->id }}" @selected((int) $e->user_id === (int) $companyUser->id)>{{ $companyUser->name }} — {{ $companyUser->email }}</option>@endforeach</select>
       @else
        <p class="rounded-lg bg-slate-50 p-2 text-xs text-slate-500">Existing linked login is outside your current assignable account scope; this update will leave the link unchanged.</p>
       @endif
       <input name="first_name" value="{{ $e->first_name }}" required placeholder="First name" class="rounded-lg bg-slate-100 p-2 text-xs">
       <input name="last_name" value="{{ $e->last_name }}" required placeholder="Last name" class="rounded-lg bg-slate-100 p-2 text-xs">
       <input name="department" value="{{ $e->department }}" placeholder="Department" class="rounded-lg bg-slate-100 p-2 text-xs">
       <input name="job_title" value="{{ $e->job_title }}" placeholder="Job title" class="rounded-lg bg-slate-100 p-2 text-xs">
       <input name="email" type="email" value="{{ $e->email }}" placeholder="Email" class="rounded-lg bg-slate-100 p-2 text-xs">
       <input name="phone" value="{{ $e->phone }}" placeholder="Phone" class="rounded-lg bg-slate-100 p-2 text-xs">
       @foreach($customFieldDefinitions as $field)
        @if($field->data_type==='boolean')<label class="flex items-center gap-2 text-xs"><input type="checkbox" name="custom_fields[{{ $field->field_key }}]" value="1" @checked(data_get($e->custom_fields ?? [],$field->field_key))>{{ $field->label }}</label>
        @else<input name="custom_fields[{{ $field->field_key }}]" value="{{ data_get($e->custom_fields ?? [],$field->field_key) }}" type="{{ $field->data_type==='number'?'number':($field->data_type==='date'?'date':($field->data_type==='email'?'email':'text')) }}" placeholder="{{ $field->label }}" class="rounded-lg bg-slate-100 p-2 text-xs">@endif
       @endforeach
       <input name="base_salary" type="number" min="0" step="0.01" value="{{ $e->base_salary }}" placeholder="Base salary" class="rounded-lg bg-slate-100 p-2 text-xs">
       <button class="rounded-full bg-blue-600 px-3 py-2 text-xs font-semibold text-white">Submit update</button>
      </form>
     </details>
     @endif
     @if($canRequestEmployeeDeletion && $e->status==='active')
     <form method="POST" action="{{ route('company.governance.employees.deletion.request',$e->id) }}" class="mt-3" onsubmit="return confirm('Send this employee deletion request to the Company System Administrator? No data is removed until approval and backup.')">@csrf
      <button class="rounded-full bg-red-50 px-3 py-2 text-xs font-semibold text-red-700">Request employee deletion</button>
     </form>
     @endif
    </td>
    @endif
   </tr>
   @empty<tr><td colspan="5" class="p-5 text-center text-slate-500">No employees yet.</td></tr>@endforelse
   </tbody>
  </table></div><div class="p-4">{{ $employees->links() }}</div>
 </section>
</section>
@endif

@if($showLeave)
<section class="grid gap-5 xl:grid-cols-2">
 <div class="space-y-5">
  @if($canCreateLeave)
  <section class="rounded-2xl bg-white p-5 shadow-sm"><h2 class="font-semibold">Submit leave application</h2>
   <form method="POST" action="{{ route('hr.leave.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2">@csrf
    <select name="employee_id" required class="rounded-xl bg-slate-100 p-3 text-sm"><option value="">Employee</option>@foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->employee_number }} — {{ $e->first_name }} {{ $e->last_name }}</option>@endforeach</select>
    <select name="leave_type_id" required class="rounded-xl bg-slate-100 p-3 text-sm"><option value="">Leave type</option>@foreach($leaveTypes as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
    <input name="start_date" type="date" required class="rounded-xl bg-slate-100 p-3 text-sm"><input name="end_date" type="date" required class="rounded-xl bg-slate-100 p-3 text-sm">
    <input name="days" type="number" min="0.5" step="0.5" required placeholder="Working days" class="rounded-xl bg-slate-100 p-3 text-sm">
    <input name="reason" placeholder="Reason" class="rounded-xl bg-slate-100 p-3 text-sm sm:col-span-2">
    <button class="rounded-full bg-blue-600 p-3 text-sm font-semibold text-white sm:col-span-2">Submit leave request</button>
   </form>
   <p class="mt-2 text-xs text-slate-500">Requests may be routed to HR HOD approval based on your company policy.</p>
  </section>
  @endif
  @if($canManageLeaveTypes)
  <section class="rounded-2xl bg-white p-5 shadow-sm"><h2 class="font-semibold">Leave types</h2><form method="POST" action="{{ route('hr.leave-types.store') }}" class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3">@csrf
   <input name="code" required placeholder="Code e.g. AL" class="min-w-0 rounded-xl bg-slate-100 p-2 text-sm"><input name="name" required placeholder="Leave name" class="min-w-0 rounded-xl bg-slate-100 p-2 text-sm"><input name="annual_entitlement" type="number" min="0" step="0.5" required placeholder="Days/year" class="min-w-0 rounded-xl bg-slate-100 p-2 text-sm">
   <label class="col-span-2 flex items-center gap-2 text-xs"><input type="checkbox" name="is_paid" value="1" checked> Paid leave</label><button class="rounded-full bg-slate-900 px-3 py-2 text-xs text-white">Add leave type</button>
  </form></section>
  @endif
 </div>
 <section class="rounded-2xl bg-white p-5 shadow-sm"><h2 class="mb-4 font-semibold">Leave requests</h2><div class="space-y-3">
 @forelse($leaveApplications as $l)
 <div class="rounded-xl bg-slate-50 p-3"><div class="flex flex-wrap justify-between gap-2"><b>{{ $l->employee?->first_name }} {{ $l->employee?->last_name }} · {{ $l->leaveType?->name }}</b><span class="text-xs capitalize">{{ $l->status }}</span></div>
  <p class="mt-1 text-xs text-slate-500">{{ $l->start_date?->format('d M Y') }} – {{ $l->end_date?->format('d M Y') }} · {{ $l->days }} days</p>
  @if($l->status==='pending' && $canDecideLeave)<div class="mt-2 flex gap-2">@foreach(['approved','rejected'] as $decision)<form method="POST" action="{{ route('hr.leave.decision',$l->id) }}">@csrf<input type="hidden" name="decision" value="{{ $decision }}"><button class="rounded-full px-3 py-1 text-xs {{ $decision==='approved'?'bg-blue-600 text-white':'bg-white' }}">{{ ucfirst($decision) }}</button></form>@endforeach</div>@endif
 </div>
 @empty<p class="text-sm text-slate-500">No leave requests.</p>@endforelse
 </div></section>
</section>
@endif

@if($showAttendance)
<section class="space-y-5">
 @if($canRecordAttendance)
 <section class="rounded-2xl bg-white p-5 shadow-sm"><h2 class="font-semibold">Record attendance · {{ now()->toDateString() }}</h2>
  <form method="POST" action="{{ route('hr.attendance.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2">@csrf
   <select name="employee_id" required class="rounded-xl bg-slate-100 p-3 text-sm"><option value="">Employee</option>@foreach($employees as $e)<option value="{{ $e->id }}">{{ $e->first_name }} {{ $e->last_name }}</option>@endforeach</select>
   <input name="work_date" type="date" required value="{{ now()->toDateString() }}" class="rounded-xl bg-slate-100 p-3 text-sm">
   <input name="clock_in" type="time" class="rounded-xl bg-slate-100 p-3 text-sm"><input name="clock_out" type="time" class="rounded-xl bg-slate-100 p-3 text-sm">
   <input name="hours" type="number" min="0" max="24" step="0.25" required placeholder="Hours worked" class="rounded-xl bg-slate-100 p-3 text-sm">
   <button class="rounded-full bg-blue-600 p-3 text-sm font-semibold text-white">Submit attendance entry</button>
  </form>
 </section>
 @endif
 <section class="overflow-hidden rounded-2xl bg-white shadow-sm"><h2 class="p-5 font-semibold">Today's attendance</h2><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-50 text-slate-500"><tr><th class="p-3">Employee</th><th class="p-3">Date</th><th class="p-3">Clock in</th><th class="p-3">Clock out</th><th class="p-3">Hours</th></tr></thead><tbody>
 @forelse($attendance as $a)<tr class="border-t"><td class="p-3">{{ $a->employee?->first_name }} {{ $a->employee?->last_name }}</td><td class="p-3">{{ $a->work_date?->format('d M Y') }}</td><td class="p-3">{{ $a->clock_in }}</td><td class="p-3">{{ $a->clock_out }}</td><td class="p-3">{{ $a->hours }}</td></tr>
 @empty<tr><td colspan="5" class="p-5 text-center text-slate-500">No attendance entries yet.</td></tr>@endforelse
 </tbody></table></div></section>
</section>
@endif
<script>
(function(){
 const selectAll=document.getElementById('hrSelectAll');
 if(selectAll) selectAll.addEventListener('change',()=>document.querySelectorAll('.hr-bulk-record').forEach(x=>x.checked=selectAll.checked));
 document.querySelectorAll('[data-bulk-action]').forEach(button=>button.addEventListener('click',()=>{
  const selected=[...document.querySelectorAll('.hr-bulk-record:checked')].map(x=>x.value);
  if(!selected.length){alert('Select at least one employee record.');return;}
  const form=document.getElementById('hrBulkExportForm');
  if(button.dataset.bulkAction==='email' && !form.querySelector('[name="recipient"]').value){alert('Enter a recipient email address.');return;}
  document.getElementById('hrBulkAction').value=button.dataset.bulkAction;
  const holder=document.getElementById('hrBulkIds');holder.innerHTML='';
  selected.forEach(id=>{const input=document.createElement('input');input.type='hidden';input.name='ids[]';input.value=id;holder.appendChild(input);});
  form.submit();
 }));
})();
</script></main></body></html>