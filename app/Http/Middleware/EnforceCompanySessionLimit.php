<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class EnforceCompanySessionLimit
{
    public function handle(Request $request, Closure $next): Response
    {
        $company = $request->attributes->get('activeCompany');
        $user = $request->user();
        if (!$company || !$user || !$request->hasSession()) return $next($request);

        $companyId = (int) $company->id;
        $userId = (int) $user->id;
        $sessionId = (string) $request->session()->getId();
        $allowed = DB::transaction(function () use ($companyId, $userId, $sessionId): bool {
            DB::table('company_user_session_policies')->insertOrIgnore([
                'company_id' => $companyId, 'user_id' => $userId, 'max_sessions' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $policy = DB::table('company_user_session_policies')->where('company_id', $companyId)
                ->where('user_id', $userId)->lockForUpdate()->first();
            $limit = max(1, min(5, (int) ($policy->max_sessions ?? 1)));

            DB::table('company_user_sessions')->where('company_id', $companyId)->where('user_id', $userId)
                ->whereNull('revoked_at')->where('last_activity', '<', now()->subDay())
                ->update(['revoked_at' => now(), 'updated_at' => now()]);
            $current = DB::table('company_user_sessions')->where('company_id', $companyId)
                ->where('user_id', $userId)->where('session_id', $sessionId)->lockForUpdate()->first();
            if ($current && $current->revoked_at !== null) return false;
            if (!$current) {
                DB::table('company_user_sessions')->insert([
                    'company_id' => $companyId, 'user_id' => $userId, 'session_id' => $sessionId,
                    'last_activity' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            } else {
                DB::table('company_user_sessions')->where('id', $current->id)->update([
                    'last_activity' => now(), 'updated_at' => now(),
                ]);
            }

            $active = DB::table('company_user_sessions')->where('company_id', $companyId)
                ->where('user_id', $userId)->whereNull('revoked_at')
                ->orderByDesc('last_activity')->orderByDesc('id')->lockForUpdate()->get();
            foreach ($active->slice($limit) as $excess) {
                DB::table('company_user_sessions')->where('id', $excess->id)->update([
                    'revoked_at' => now(), 'updated_at' => now(),
                ]);
            }
            return $active->take($limit)->contains(fn ($row) => hash_equals((string) $row->session_id, $sessionId));
        }, 3);

        if (!$allowed) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return redirect()->route('login')->withErrors([
                'email' => 'Your company account has reached its configured concurrent-session limit. Sign in again after ending another session.',
            ]);
        }

        return $next($request);
    }
}
