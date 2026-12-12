<?php

namespace App\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class CompanyNotificationService
{
    private const MAX_ATTEMPTS = 5;
    private const RETRY_MINUTES = [2, 5, 15, 60];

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
            ->leftJoin('employees', function ($join): void {
                $join->on('employees.user_id', '=', 'company_user.user_id')
                    ->on('employees.company_id', '=', 'company_user.company_id');
            })
            ->where('company_user.company_id', $companyId)
            ->where('company_user.is_active', true)
            ->whereIn('company_user.role_code', $roleCodes)
            ->selectRaw("users.id, COALESCE(NULLIF(employees.email, ''), users.email) AS email")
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
    ): int {
        $notificationId = (int) DB::table('company_notifications')->insertGetId([
            'company_id' => $companyId,
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'email_status' => 'pending',
            'sms_status' => 'pending',
            'email_attempt_count' => 0,
            'sms_attempt_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // First attempts are immediate so approvals and urgent dashboard events
        // are not delayed. Failed transient sends are retried by the scheduler.
        $this->attemptEmail($notificationId);
        $this->attemptSms($notificationId);

        return $notificationId;
    }

    private function safeDeliveryError(Throwable $exception): string
    {
        return mb_substr(class_basename($exception) . ': delivery failed', 0, 180);
    }

    private function claimAttempt(int $notificationId, string $channel): ?object
    {
        $statusColumn = $channel . '_status';
        $countColumn = $channel . '_attempt_count';
        $nextColumn = 'next_' . $channel . '_attempt_at';
        $attemptedColumn = $channel . '_attempted_at';

        return DB::transaction(function () use (
            $notificationId, $channel, $statusColumn, $countColumn, $nextColumn, $attemptedColumn
        ): ?object {
            $row = DB::table('company_notifications')->where('id', $notificationId)->lockForUpdate()->first();
            if (!$row || !in_array($row->{$statusColumn}, ['pending', 'failed'], true)) return null;
            if ((int) $row->{$countColumn} >= self::MAX_ATTEMPTS) return null;
            if ($row->{$statusColumn} === 'failed'
                && (!$row->{$nextColumn} || now()->lt(\Illuminate\Support\Carbon::parse($row->{$nextColumn})))) {
                return null;
            }

            DB::table('company_notifications')->where('id', $notificationId)->update([
                $statusColumn => 'sending',
                $countColumn => (int) $row->{$countColumn} + 1,
                $attemptedColumn => now(),
                $nextColumn => null,
                $channel . '_error' => null,
                'updated_at' => now(),
            ]);

            return DB::table('company_notifications')->where('id', $notificationId)->first();
        }, 1);
    }

    private function completeAttempt(int $notificationId, string $channel, string $status, ?string $messageId = null): void
    {
        $values = [
            $channel . '_status' => $status,
            'next_' . $channel . '_attempt_at' => null,
            $channel . '_error' => null,
            'updated_at' => now(),
        ];
        if ($messageId !== null && $messageId !== '') {
            $values[$channel . '_provider_message_id'] = mb_substr($messageId, 0, 255);
        }
        DB::table('company_notifications')->where('id', $notificationId)->update($values);
    }

    private function failAttempt(int $notificationId, object $row, string $channel, string $error): void
    {
        $attempt = (int) $row->{$channel . '_attempt_count'};
        $terminal = $attempt >= self::MAX_ATTEMPTS;
        $delay = self::RETRY_MINUTES[min(max($attempt - 1, 0), count(self::RETRY_MINUTES) - 1)];
        DB::table('company_notifications')->where('id', $notificationId)->update([
            $channel . '_status' => $terminal ? 'permanently_failed' : 'failed',
            'next_' . $channel . '_attempt_at' => $terminal ? null : now()->addMinutes($delay),
            $channel . '_error' => mb_substr($error, 0, 180),
            'updated_at' => now(),
        ]);
    }

    private function skipAttempt(int $notificationId, string $channel, string $reason): void
    {
        DB::table('company_notifications')->where('id', $notificationId)->update([
            $channel . '_status' => 'skipped',
            'next_' . $channel . '_attempt_at' => null,
            $channel . '_error' => mb_substr($reason, 0, 180),
            'updated_at' => now(),
        ]);
    }

    private function skipUnattempted(int $notificationId, string $channel, string $reason): void
    {
        DB::table('company_notifications')
            ->where('id', $notificationId)
            ->whereIn($channel . '_status', ['pending', 'failed'])
            ->update([
                $channel . '_status' => 'skipped',
                'next_' . $channel . '_attempt_at' => null,
                $channel . '_error' => mb_substr($reason, 0, 180),
                'updated_at' => now(),
            ]);
    }

    private function applyCompanySmtp(int $companyId): void
    {
        $raw = DB::table('company_system_settings')->where('company_id', $companyId)->value('settings');
        $settings = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $smtp = $settings['smtp'] ?? [];
        if (empty($smtp['host']) || empty($smtp['from_address'])) {
            throw new \RuntimeException('No company SMTP profile is configured.');
        }

        $password = '';
        if (!empty($smtp['password_encrypted'])) {
            $password = Crypt::decryptString((string) $smtp['password_encrypted']);
        }
        Config::set('mail.default', 'smtp');
        Config::set('mail.mailers.smtp', array_merge(config('mail.mailers.smtp', []), [
            'transport' => 'smtp',
            'host' => (string) $smtp['host'],
            'port' => (int) ($smtp['port'] ?? 587),
            'encryption' => ($smtp['encryption'] ?? 'tls') === 'none' ? null : ($smtp['encryption'] ?? 'tls'),
            'username' => !empty($smtp['username']) ? (string) $smtp['username'] : null,
            'password' => $password,
            'timeout' => 15,
        ]));
        Config::set('mail.from', [
            'address' => (string) $smtp['from_address'],
            'name' => (string) ($smtp['from_name'] ?? 'ANERP'),
        ]);
        Mail::purge('smtp');
    }

    private function attemptEmail(int $notificationId): void
    {
        $row = $this->claimAttempt($notificationId, 'email');
        if (!$row) return;

        $employeeEmail = DB::table('employees')->where('company_id', $row->company_id)
            ->where('user_id', $row->user_id)->whereNotNull('email')->where('email', '!=', '')->value('email');
        $userEmail = DB::table('users')->where('id', $row->user_id)->value('email');
        $email = strtolower(trim((string) ($employeeEmail ?: $userEmail ?: '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->skipAttempt($notificationId, 'email', 'No valid active user email address is available.');
            return;
        }

        try {
            $this->applyCompanySmtp((int) $row->company_id);
            $sent = Mail::mailer('smtp')->raw((string) $row->message, static function ($mail) use ($email, $row): void {
                $mail->to($email)->subject((string) $row->title);
            });
            $messageId = null;
            if (is_object($sent) && method_exists($sent, 'getMessageId')) {
                $messageId = (string) $sent->getMessageId();
            }
            $this->completeAttempt($notificationId, 'email', 'accepted', $messageId);
        } catch (Throwable $exception) {
            report($exception);
            $this->failAttempt($notificationId, $row, 'email', $this->safeDeliveryError($exception));
        }
    }

    private function attemptSms(int $notificationId): void
    {
        // Do not consume a retry attempt when no gateway or recipient exists.
        // Mark only pending/failed rows so a concurrent sender that already
        // claimed the notification cannot be overwritten as skipped.
        $pending = DB::table('company_notifications')->where('id', $notificationId)->first();
        if (!$pending || !in_array($pending->sms_status, ['pending', 'failed'], true)) return;

        $raw = DB::table('company_system_settings')->where('company_id', $pending->company_id)->value('settings');
        $settings = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $sms = $settings['notifications'] ?? [];
        if (empty($sms['sms_enabled']) || empty($sms['sms_endpoint'])) {
            $this->skipUnattempted($notificationId, 'sms', 'SMS gateway is not enabled for this company.');
            return;
        }

        $phone = DB::table('employees')
            ->where('company_id', $pending->company_id)
            ->where('user_id', $pending->user_id)
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->value('phone');
        if (!$phone) {
            $this->skipUnattempted($notificationId, 'sms', 'No linked employee phone number is available.');
            return;
        }

        $row = $this->claimAttempt($notificationId, 'sms');
        if (!$row) return;

        $parts = parse_url((string) $sms['sms_endpoint']);
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host'])) {
            $this->failAttempt($notificationId, $row, 'sms', 'The configured SMS endpoint must use HTTPS.');
            return;
        }

        try {
            $token = '';
            if (!empty($sms['sms_token_encrypted'])) {
                $token = Crypt::decryptString((string) $sms['sms_token_encrypted']);
            }
            $client = Http::acceptJson()->asJson()->timeout(10);
            if ($token !== '') $client = $client->withToken($token);
            $response = $client->post((string) $sms['sms_endpoint'], [
                'to' => (string) $phone,
                'from' => (string) ($sms['sms_sender'] ?? 'ANERP'),
                'message' => (string) $row->message,
            ]);
            if (!$response->successful()) {
                $this->failAttempt($notificationId, $row, 'sms', 'SMS gateway returned HTTP ' . $response->status() . '.');
                return;
            }
            $responseData = $response->json();
            $messageId = is_array($responseData)
                ? (string) ($responseData['message_id'] ?? $responseData['id'] ?? '')
                : '';
            $this->completeAttempt($notificationId, 'sms', 'accepted', $messageId);
        } catch (Throwable $exception) {
            report($exception);
            $this->failAttempt($notificationId, $row, 'sms', $this->safeDeliveryError($exception));
        }
    }

    public function retryDueDeliveries(int $limit = 100): int
    {
        $limit = max(1, min(500, $limit));
        $rows = DB::table('company_notifications')
            ->where(function ($query): void {
                $query->where(function ($q): void {
                    $q->where('email_status', 'failed')
                        ->where('email_attempt_count', '<', self::MAX_ATTEMPTS)
                        ->whereNotNull('next_email_attempt_at')
                        ->where('next_email_attempt_at', '<=', now());
                })->orWhere(function ($q): void {
                    $q->where('sms_status', 'failed')
                        ->where('sms_attempt_count', '<', self::MAX_ATTEMPTS)
                        ->whereNotNull('next_sms_attempt_at')
                        ->where('next_sms_attempt_at', '<=', now());
                });
            })
            ->orderBy('created_at')
            ->limit($limit)
            ->get();

        $attempted = 0;
        foreach ($rows as $row) {
            if ($row->email_status === 'failed' && $row->next_email_attempt_at
                && now()->greaterThanOrEqualTo(\Illuminate\Support\Carbon::parse($row->next_email_attempt_at))) {
                $this->attemptEmail((int) $row->id);
                $attempted++;
            }
            if ($row->sms_status === 'failed' && $row->next_sms_attempt_at
                && now()->greaterThanOrEqualTo(\Illuminate\Support\Carbon::parse($row->next_sms_attempt_at))) {
                $this->attemptSms((int) $row->id);
                $attempted++;
            }
        }
        return $attempted;
    }

    public function applyProviderReceipt(int $companyId, string $channel, string $rawBody, string $signature): bool
    {
        if (!in_array($channel, ['email', 'sms'], true) || $signature === '') return false;
        $raw = DB::table('company_system_settings')->where('company_id', $companyId)->value('settings');
        $settings = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $encryptedSecret = $settings['notifications']['delivery_webhook_secret_encrypted'] ?? null;
        if (!$encryptedSecret) return false;
        try {
            $secret = Crypt::decryptString((string) $encryptedSecret);
        } catch (Throwable $exception) {
            report($exception);
            return false;
        }
        $expected = hash_hmac('sha256', $rawBody, $secret);
        if (!hash_equals($expected, trim($signature))) return false;

        try {
            $payload = json_decode($rawBody, true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return false;
        }
        if (!is_array($payload)) return false;
        $messageId = trim((string) ($payload['message_id'] ?? ''));
        $providerStatus = strtolower(trim((string) ($payload['status'] ?? '')));
        if ($messageId === '' || !in_array($providerStatus, ['delivered', 'failed', 'bounced', 'undelivered'], true)) return false;

        $status = $providerStatus === 'delivered' ? 'delivered' : 'failed';
        $messageColumn = $channel . '_provider_message_id';
        $statusColumn = $channel . '_status';
        $deliveredColumn = $channel . '_delivered_at';
        $errorColumn = $channel . '_error';

        return DB::transaction(function () use (
            $companyId, $messageId, $status, $messageColumn, $statusColumn, $deliveredColumn, $errorColumn
        ): bool {
            $row = DB::table('company_notifications')
                ->where('company_id', $companyId)
                ->where($messageColumn, $messageId)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();
            if (!$row) return false;
            if (in_array($row->{$statusColumn}, ['delivered'], true)) return true;

            DB::table('company_notifications')->where('id', $row->id)->update([
                $statusColumn => $status,
                $deliveredColumn => $status === 'delivered' ? now() : null,
                $errorColumn => $status === 'failed' ? 'Provider reported delivery failure.' : null,
                'next_' . ($messageColumn === 'email_provider_message_id' ? 'email' : 'sms') . '_attempt_at' => null,
                'updated_at' => now(),
            ]);
            return true;
        }, 1);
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
