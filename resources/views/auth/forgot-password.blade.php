<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Forgot password · ANERP</title><script src="https://cdn.tailwindcss.com"></script></head>
<body class="grid min-h-screen place-items-center bg-slate-100 p-5 text-slate-900"><main class="w-full max-w-md rounded-3xl bg-white p-8 shadow-sm">
<a href="{{ route('login') }}" class="text-sm text-blue-600">← Back to sign in</a><div class="mb-7 mt-5 text-3xl font-bold">ANERP</div><h1 class="text-xl font-semibold">Recover your password</h1><p class="mt-2 text-sm leading-6 text-slate-500">Enter your company email address. ANERP sends a time-limited recovery link using the SMTP profile configured by your company administrator.</p>
@if(session('status'))<p class="mt-4 rounded-xl bg-blue-50 p-3 text-sm text-blue-800">{{ session('status') }}</p>@endif
@if($errors->any())<p class="mt-4 rounded-xl bg-red-50 p-3 text-sm text-red-700">{{ $errors->first() }}</p>@endif
<form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4">@csrf
<label class="block text-sm font-medium" for="email">Company email address</label><input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="w-full rounded-xl bg-slate-100 px-4 py-3 outline-none focus:ring-2 focus:ring-blue-600">
<button class="w-full rounded-full bg-blue-600 px-5 py-3 font-semibold text-white">Send recovery link</button>
</form><p class="mt-6 text-xs leading-5 text-slate-400">The recovery link expires. Contact your company administrator if your email or company SMTP settings need updating.</p>
</main></body></html>