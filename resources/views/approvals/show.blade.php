<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Approval request #{{ $approval->id }} · ANERP</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900 md:p-8"><main class="mx-auto max-w-5xl space-y-5">
<header class="rounded-3xl bg-white p-6 shadow-sm"><a href="{{ route('approvals.index') }}" class="text-sm text-blue-600">← Approvals inbox</a><h1 class="mt-2 text-2xl font-bold">Approval request #{{ $approval->id }}</h1><p class="mt-1 text-sm text-slate-500">{{ ucfirst($approval->module_key) }} / {{ $approval->submodule_key }} · {{ ucfirst($approval->action_key) }} · {{ $approval->created_at }}</p></header>
@if(session('status'))<div class="rounded-2xl bg-blue-50 p-4 text-sm text-blue-800">{{ session('status') }}</div>@endif
@if($errors->any())<div class="rounded-2xl bg-red-50 p-4 text-sm text-red-700">{{ $errors->first() }}</div>@endif
<section class="grid gap-3 sm:grid-cols-3">
<div class="rounded-2xl bg-white p-4 shadow-sm"><div class="text-xs text-slate-500">Status</div><div class="mt-2 font-semibold capitalize">{{ str($approval->status)->replace('_',' ') }}</div></div>
<div class="rounded-2xl bg-white p-4 shadow-sm"><div class="text-xs text-slate-500">Initiator</div><div class="mt-2 font-semibold">{{ $approval->initiator_role_code }}</div><div class="text-xs text-slate-500">User ID {{ $approval->initiator_user_id }}</div></div>
<div class="rounded-2xl bg-white p-4 shadow-sm"><div class="text-xs text-slate-500">Target record</div><div class="mt-2 font-semibold">{{ $approval->target_id ? '#'.$approval->target_id : 'New record' }}</div><div class="text-xs text-slate-500">Route {{ $approval->route_name }}</div></div>
</section>
@if(count($approvalStages ?? []) > 0)
<section class="rounded-3xl bg-white p-6 shadow-sm">
 <div class="flex flex-wrap items-center justify-between gap-2">
  <div><h2 class="font-semibold">Approval stages</h2><p class="mt-1 text-xs text-slate-500">Every stage must sign off in sequence. The transaction executes only at the final stage.</p></div>
  <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold">{{ min($approvalStageIndex + 1, count($approvalStages)) }} of {{ count($approvalStages) }}</span>
 </div>
 <ol class="mt-4 space-y-3">
 @foreach($approvalStages as $stageIndex => $roleCode)
  @php($stageNumber = $stageIndex + 1)
  @php($decision = collect($approvalHistory ?? [])->firstWhere('stage', $stageNumber))
  @php($currentStage = $stageIndex === $approvalStageIndex && in_array($approval->status, ['pending','execution_failed'], true))
  <li class="flex items-start gap-3 rounded-xl bg-slate-50 p-3">
   <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-white text-xs font-bold">{{ $stageNumber }}</span>
   <div class="min-w-0 flex-1">
    <div class="text-sm font-semibold">{{ ucwords(str_replace('_',' ',$roleCode)) }}</div>
    <div class="mt-1 text-xs {{ $decision && ($decision['decision'] ?? '') === 'approved' ? 'text-blue-700' : ($decision && ($decision['decision'] ?? '') === 'rejected' ? 'text-red-700' : 'text-slate-500') }}">
     @if($decision){{ ucfirst($decision['decision'] ?? 'reviewed') }} · {{ $decision['decided_at'] ?? '' }}
     @elseif($currentStage){{ $approval->status === 'execution_failed' ? 'Final-stage execution needs retry' : 'Awaiting this stage' }}
     @else Pending
     @endif
    </div>
    @if($decision && !empty($decision['decision_note']))<p class="mt-1 text-xs text-slate-500">{{ $decision['decision_note'] }}</p>@endif
   </div>
  </li>
 @endforeach
 </ol>
</section>
@endif
<section class="rounded-3xl bg-white p-6 shadow-sm"><h2 class="font-semibold">Submitted operation details</h2><p class="mt-1 text-xs text-slate-500">Sensitive payload values are displayed to the assigned approver and the request owner only.</p><pre class="mt-4 max-h-[45vh] overflow-auto whitespace-pre-wrap break-words rounded-xl bg-slate-50 p-4 text-xs">{{ json_encode($payload, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES) }}</pre>
@if(count($attachments ?? []) > 0)
<div class="mt-5"><h3 class="text-sm font-semibold">Submitted attachments</h3><div class="mt-2 divide-y divide-slate-100 rounded-xl border border-slate-100">
@foreach($attachments as $attachment)
<div class="flex flex-wrap items-center justify-between gap-2 p-3"><div><div class="text-sm font-medium">{{ $attachment['name'] }}</div><div class="text-[10px] text-slate-500">{{ $attachment['mime_type'] }} · {{ number_format($attachment['size'] / 1048576, 2) }} MB</div></div>
@if(in_array($approval->status, ['pending','execution_failed'], true))<a class="rounded-full bg-slate-100 px-3 py-2 text-xs font-semibold text-blue-700" href="{{ route('approvals.attachments.download', [$approval->id, $attachment['staged_file']]) }}">Download for review</a>@else<span class="text-[10px] text-slate-400">Attachment staged and processed</span>@endif</div>
@endforeach
</div></div>
@endif
@if($approval->execution_error)<div class="mt-4 rounded-xl bg-red-50 p-3 text-xs text-red-800">Execution error: {{ $approval->execution_error }}</div>@endif
@if($approval->decision_note)<p class="mt-3 text-sm text-slate-600">Decision note: {{ $approval->decision_note }}</p>@endif
</section>
@if($canReview)
<section class="grid gap-4 md:grid-cols-2">
<form method="POST" action="{{ route('approvals.approve',$approval->id) }}" class="rounded-2xl bg-white p-5 shadow-sm">@csrf<h2 class="font-semibold">Approve and execute</h2><p class="mt-1 text-xs text-slate-500">Executes the original route as the submitting user inside a database transaction. A failed execution rolls back.</p><textarea name="decision_note" rows="3" placeholder="Optional approval note" class="mt-3 w-full rounded-xl bg-slate-100 p-3 text-sm"></textarea><button class="mt-3 rounded-full bg-blue-600 px-5 py-3 text-xs font-semibold text-white">Approve request</button></form>
<form method="POST" action="{{ route('approvals.reject',$approval->id) }}" class="rounded-2xl bg-white p-5 shadow-sm">@csrf<h2 class="font-semibold">Reject request</h2><p class="mt-1 text-xs text-slate-500">The requested operation remains unapplied.</p><textarea name="decision_note" rows="3" placeholder="Reason for rejection" class="mt-3 w-full rounded-xl bg-slate-100 p-3 text-sm"></textarea><button class="mt-3 rounded-full bg-red-600 px-5 py-3 text-xs font-semibold text-white">Reject request</button></form>
</section>
@endif
@if((int)$approval->initiator_user_id === (int)auth()->id() && $approval->status === 'pending')
<form method="POST" action="{{ route('approvals.cancel',$approval->id) }}">@csrf<button class="rounded-full bg-slate-200 px-4 py-2 text-xs font-semibold">Cancel my pending request</button></form>
@endif
@if($canReverse)
<form method="POST" action="{{ route('approvals.reverse',$approval->id) }}" onsubmit="return confirm('Reverse the approved employee record change? The record must not have changed since this approval.')">@csrf<button class="rounded-full bg-amber-700 px-5 py-3 text-xs font-semibold text-white">Reverse employee record change</button></form>
@endif
<p class="text-xs leading-5 text-slate-400">Automatic reversal is currently enabled for approved employee profile create/update/deactivation operations only. Finance, payroll postings and stock movements must be reversed through their specific compensating workflows so accounting and stock ledgers remain consistent.</p>
</main></body></html>