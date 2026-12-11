<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

final class PasswordResetController extends Controller
{
    public function requestForm()
    {
        return view('auth.forgot-password');
    }

    /**
     * Resolve the company SMTP profile without silently choosing an arbitrary
     * server when one login belongs to multiple companies.
     *
     * A unique sender-domain match is preferred. If there is no unique match,
     * only identical active SMTP profiles are considered unambiguous.
     */
    private function applyAccountMailProfile(string $email): void
    {
        $user = DB::table('users')->where('email', $email)->first(['id']);
        if (!$user) return;

        $rows = DB::table('company_user')
            ->join('company_system_settings', 'company_system_settings.company_id', '=', 'company_user.company_id')
            ->where('company_user.user_id', $user->id)
            ->where('company_user.is_active', true)
            ->orderBy('company_user.company_id')
            ->get(['company_user.company_id', 'company_system_settings.settings']);

        $profiles = [];
        foreach ($rows as $row) {
            $settings = is_array($row->settings)
                ? $row->settings
                : (json_decode((string) $row->settings, true) ?: []);
            $smtp = $settings['smtp'] ?? [];
            if (empty($smtp['host']) || empty($smtp['from_address'])) continue;

            $password = '';
            if (!empty($smtp['password_encrypted'])) {
                try {
                    $password = Crypt::decryptString((string) $smtp['password_encrypted']);
                } catch (Throwable $exception) {
                    report($exception);
                    continue;
                }
            }

            $profile = [
                'host' => (string) $smtp['host'],
                'port' => (int) ($smtp['port'] ?? 587),
                'encryption' => (string) ($smtp['encryption'] ?? 'tls'),
                'username' => (string) ($smtp['username'] ?? ''),
                'password' => $password,
                'from_address' => (string) $smtp['from_address'],
                'from_name' => (string) ($smtp['from_name'] ?? 'ANERP'),
            ];
            $profile['fingerprint'] = hash('sha256', json_encode($profile, JSON_THROW_ON_ERROR));
            $profile['company_id'] = (int) $row->company_id;
            $profiles[] = $profile;
        }

        if ($profiles === []) {
            throw new \RuntimeException(
                'No active company SMTP profile is configured for this account. Ask a Company Owner to configure SMTP before requesting password recovery.'
            );
        }

        $emailDomain = strtolower((string) substr(strrchr($email, '@') ?: '', 1));
        $domainMatches = array_values(array_filter($profiles, static function (array $profile) use ($emailDomain): bool {
            $senderDomain = strtolower((string) substr(strrchr($profile['from_address'], '@') ?: '', 1));
            return $emailDomain !== '' && $senderDomain !== '' && $senderDomain === $emailDomain;
        }));

        $candidates = $domainMatches !== [] ? $domainMatches : $profiles;
        $fingerprints = array_values(array_unique(array_column($candidates, 'fingerprint')));
        if (count($fingerprints) > 1) {
            throw new \RuntimeException(
                'This login belongs to multiple companies with different SMTP profiles and no unique sender-domain match. '
                . 'Ask a Company Owner to confirm the recovery-mail profile before requesting another reset link.'
            );
        }

        $selected = $candidates[0];
        Config::set('mail.default', 'smtp');
        Config::set('mail.mailers.smtp', array_merge(config('mail.mailers.smtp', []), [
            'transport' => 'smtp',
            'host' => $selected['host'],
            'port' => $selected['port'],
            'encryption' => $selected['encryption'] === 'none' ? null : $selected['encryption'],
            'username' => $selected['username'] !== '' ? $selected['username'] : null,
            'password' => $selected['password'],
            'timeout' => 15,
        ]));
        Config::set('mail.from', [
            'address' => $selected['from_address'],
            'name' => $selected['from_name'],
        ]);
        Mail::purge('smtp');
    }

    public function sendResetLink(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        $email = strtolower(trim($data['email']));

        try {
            $this->applyAccountMailProfile($email);
            Password::sendResetLink(['email' => $email]);
        } catch (Throwable $exception) {
            report($exception);
            // Do not reveal whether the email belongs to a company account.
        }

        return back()->with('status',
            'If this email belongs to an active ANERP account, a password recovery link has been sent using the associated company email settings.');
    }

    public function resetForm(Request $request, string $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:14', 'max:200', 'confirmed'],
        ]);

        $status = Password::reset($data, function ($user, string $password): void {
            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
            ])->save();

            if (DB::getSchemaBuilder()->hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            $companyIds = DB::table('company_user')
                ->where('user_id', $user->id)
                ->pluck('company_id');
            foreach ($companyIds as $companyId) {
                DB::table('audit_events')->insert([
                    'company_id' => $companyId,
                    'user_id' => $user->id,
                    'event' => 'ACCOUNT PASSWORD RESET',
                    'auditable_type' => 'users',
                    'auditable_id' => $user->id,
                    'before_data' => null,
                    'after_data' => json_encode(['method' => 'password_recovery_email'], JSON_THROW_ON_ERROR),
                    'ip_address' => request()->ip(),
                    'created_at' => now(),
                ]);
            }
        });

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('status', 'Your ANERP password has been reset. Sign in with your new password.');
        }

        throw ValidationException::withMessages(['email' => __($status)]);
    }
}
