<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Account archives · ANERP</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-100 p-4 text-slate-900 md:p-8">
<main class="mx-auto max-w-6xl space-y-5">
<header class="flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-white p-6 shadow-sm">
<div>
<a href="{{ route('company.users.index') }}" class="text-sm text-blue-600">← Company access</a>
<h1 class="mt-2 text-2xl font-bold">Encrypted account archives</h1>
<p class="mt-1 text-sm text-slate-500">{{ $company->name }} · Offboarding archive register</p>
</div>
<div class="rounded-xl bg-blue-50 p-3 text-xs text-blue-900">Files are stored encrypted with the OVA APP_KEY. Downloads remain encrypted and are checksum-verified before being served.</div>
</header>
@if($errors->any())<div class="rounded-2xl bg-red-50 p-4 text-sm text-red-700">{{ $errors->first() }}</div>@endif
<section class="overflow-hidden rounded-3xl bg-white shadow-sm">
<div class="grid grid-cols-[1.4fr_1fr_1fr_1.4fr_auto] gap-3 border-b border-slate-100 p-4 text-[10px] font-semibold uppercase tracking-wide text-slate-500">
<div>Former employee</div><div>Destination / status</div><div>Archived</div><div>SHA-256</div><div>Actions</div>
</div>
@forelse($archives as $archive)
<div class="grid grid-cols-1 gap-3 border-b border-slate-100 p-4 text-xs md:grid-cols-[1.4fr_1fr_1fr_1.4fr_auto] md:items-center">
<div class="min-w-0"><div class="font-semibold">{{ $archive->target_name }}</div><div class="text-slate-500">{{ $archive->target_email }}</div><div class="mt-1 break-all text-[10px] text-slate-400">{{ $archive->archive_filename }}</div></div>
<div>{{ ucfirst($archive->destination) }} storage
@if($archive->restored_at)<div class="mt-1 text-emerald-700">Restored · user #{{ $archive->restored_user_id }}</div>@else<div class="mt-1 text-amber-700">Not restored</div>@endif</div>
<div>{{ $archive->created_at }}</div>
<div class="break-all font-mono text-[10px] text-slate-500">{{ $archive->sha256 }}</div>
<div class="space-y-2">
<a href="{{ route('company.users.archives.download',$archive->id) }}" class="inline-block rounded-full bg-slate-900 px-4 py-2 font-semibold text-white">Download encrypted</a>
@if(!$archive->restored_at)
<form method="POST" action="{{ route('company.users.archives.restore',$archive->id) }}" class="space-y-1">
@csrf
<input name="confirmation" required autocomplete="off" placeholder="RESTORE ACCOUNT {{ $archive->target_email }}" class="w-full rounded-lg bg-slate-100 p-2 text-[10px]">
<button class="rounded-full bg-blue-600 px-3 py-2 text-[10px] font-semibold text-white" onclick="return confirm('Restore the account and related records as a restricted former employee? Existing records that have been reassigned will not be taken over.');">Restore restricted account</button>
</form>
@else
<div class="text-[10px] font-semibold text-emerald-700">Already restored</div>
@endif
</div>
</div>
@empty
<div class="p-8 text-sm text-slate-500">No offboarding archives recorded for this company.</div>
@endforelse
<div class="p-5">{{ $archives->links() }}</div>
</section>
<p class="text-xs leading-5 text-slate-500">Keep a separate secure copy of each downloaded archive and retain the matching OVA application-key recovery procedure. The website never decrypts account archives. Replacing APP_KEY without securely retaining the prior key will make encrypted archives unrecoverable.</p>
</main>
</body>
</html>
