<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Set new password · ANERP</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="grid min-h-screen place-items-center bg-slate-100 p-5 text-slate-900"><main class="w-full max-w-md rounded-3xl bg-white p-8 shadow-sm">
<a href="{{ route('login') }}" class="text-sm text-blue-600">← Back to sign in</a><div class="mb-7 mt-5 text-3xl font-bold">ANERP</div><h1 class="text-xl font-semibold">Set a new password</h1><p class="mt-2 text-sm text-slate-500">Use at least 14 characters. Your other sign-in sessions will be revoked.</p>
@if($errors->any())<p class="mt-4 rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</p>@endif
<form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-4">@csrf
<input type="hidden" name="token" value="{{ $token }}">
<label class="block text-sm font-medium" for="email">Email address</label><input id="email" name="email" type="email" value="{{ old('email',$email) }}" required autocomplete="email" class="w-full rounded-xl bg-slate-100 px-4 py-3">
<label class="block text-sm font-medium" for="password">New password</label><input id="password" name="password" type="password" required minlength="14" autocomplete="new-password" class="w-full rounded-xl bg-slate-100 px-4 py-3">
<label class="block text-sm font-medium" for="password_confirmation">Confirm new password</label><input id="password_confirmation" name="password_confirmation" type="password" required minlength="14" autocomplete="new-password" class="w-full rounded-xl bg-slate-100 px-4 py-3">
<button class="w-full rounded-full bg-blue-600 px-5 py-3 font-semibold text-white">Save new password</button>
</form></main></body></html>