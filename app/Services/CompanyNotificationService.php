<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class CompanyNotificationService
{
    public function notifyRole(
        int $companyId,
        array $roleCodes,
        string $type,
        string $title,
        string $message,
        array $data = []
    ): int {
        $roleCodes = array_values(array_unique(array_filter($roleCodes, 'is_string')));
        if ($roleCodes === []) return 0;

        $users = DB::table('company_user')
            ->join('users', 'users.id', '=', 'company_user.user_id')
            ->where('company_user.company_id', $companyId)
            ->where('company_user.is_active', true)
            ->whereIn('company_user.role_code', $roleCodes)
            ->select(['users.id', 'users.name', 'users.email'])
            ->get();

        $sent = 0;
        foreach ($users as $user) {
            $this->notifyUser($companyId, (int) $user->id, (string) $user->email, $type, $title, $message, $data);
            $sent++;
        }
        return $sent;
    }

    public function notifyUser(
        int $companyId,
        int $userId,
        string $email,
        string $type,
        string $title,
        string $message,
        array $data = []
    ): void {
        DB::table('company_notifications')->insert([
            'company_id' => $companyId,
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                Mail::raw($message, static function ($mail) use ($email, $title): void {
                    $mail->to($email)->subject($title);
                });
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        $settingsRaw = DB::table('company_system_settings')->where('company_id', $companyId)->value('settings');
        $settings = is_array($settingsRaw) ? $settingsRaw : (json_decode((string) $settingsRaw, true) ?: []);
        $sms = $settings['notifications'] ?? [];
        if (empty($sms['sms_enabled']) || empty($sms['sms_endpoint'])) return;

        $phone = DB::table('employees')
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->value('phone');
        if (!$phone) return;

        $parts = parse_url((string) $sms['sms_endpoint']);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host'])) {
            return;
        }

        $token = '';
        if (!empty($sms['sms_token_encrypted'])) {
            try {
                $token = Crypt::decryptString((string) $sms['sms_token_encrypted']);
            } catch (Throwable $exception) {
                report($exception);
                return;
            }
        }

        try {
            $client = Http::acceptJson()->asJson()->timeout(10);
            if ($token !== '') $client = $client->withToken($token);
            $response = $client->post((string) $sms['sms_endpoint'], [
                'to' => (string) $phone,
                'from' => (string) ($sms['sms_sender'] ?? 'ANERP'),
                'message' => $message,
            ]);
            if (!$response->successful()) {
                report(new \RuntimeException('Configured ANERP SMS gateway returned HTTP ' . $response->status() . '.'));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function unreadCount(int $companyId, int $userId): int
    {
        return DB::table('company_notifications')
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->count();
    }

    public function markRead(int $companyId, int $userId, int $notificationId): void
    {
        DB::table('company_notifications')
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->where('id', $notificationId)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);
    }
}
