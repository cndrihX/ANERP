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
     * Apply the first active company SMTP profile associated with this login.
     * The guest recovery page runs before a company has been selected.
     */
    private function applyAccountMailProfile(string $email): void
    {
        $user = DB::table('users')->where('email', $email)->first(['id']);
        if (!$user) return;

        $row = DB::table('company_user')
            ->join('company_system_settings', 'company_system_settings.company_id', '=', 'company_user.company_id')
            ->where('company_user.user_id', $user->id)
            ->where('company_user.is_active', true)
            ->orderBy('company_user.company_id')
            ->value('company_system_settings.settings');

        $settings = is_array($row) ? $row : (json_decode((string) $row, true) ?: []);
        $smtp = $settings['smtp'] ?? [];
        if (empty($smtp['host']) || empty($smtp['from_address'])) return;

        $password = '';
        if (!empty($smtp['password_encrypted'])) {
            try {
                $password = Crypt::decryptString((string) $smtp['password_encrypted']);
            } catch (Throwable $exception) {
                report($exception);
                throw new \RuntimeException('The saved company SMTP password cannot be decrypted.');
            }
        }

        Config::set('mail.default', 'smtp');
        Config::set('mail.mailers.smtp', array_merge(config('mail.mailers.smtp', []), [
            'transport' => 'smtp',
            'host' => (string) $smtp['host'],
            'port' => (int) ($smtp['port'] ?? 587),
            'encryption' => ($smtp['encryption'] ?? 'tls') === 'none' ? null : ($smtp['encryption'] ?? 'tls'),
            'username' => $smtp['username'] ?? null,
            'password' => $password,
            'timeout' => 15,
        ]));
        Config::set('mail.from', [
            'address' => (string) $smtp['from_address'],
            'name' => (string) ($smtp['from_name'] ?? 'ANERP'),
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
