<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ApplianceTaskRunLogger
{
    public function start(string $taskKey, array $details = []): string
    {
        $id = (string) Str::uuid();
        $startedAt = now()->utc();
        DB::table('appliance_task_runs')->insert([
            'run_id' => $id,
            'task_key' => $taskKey,
            'status' => 'running',
            'started_at' => $startedAt,
            'finished_at' => null,
            'duration_ms' => null,
            'details' => json_encode($this->safe($details), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            'created_at' => $startedAt,
        ]);
        return $id;
    }

    public function succeeded(string $id, array $details = []): void
    {
        $this->finish($id, 'succeeded', $details);
    }

    public function failed(string $id, Throwable|string $failure): void
    {
        $message = $failure instanceof Throwable ? $failure->getMessage() : $failure;
        $this->finish($id, 'failed', ['failure_summary' => $this->redact($message)]);
    }

    public function snapshot(int $limit = 30): array
    {
        $rows = DB::table('appliance_task_runs')
            ->orderByDesc('started_at')
            ->limit(500)
            ->get();

        $attempts = [];
        $successes = [];
        $recent = [];
        foreach ($rows as $row) {
            $details = is_array($row->details)
                ? $row->details
                : (json_decode((string) $row->details, true) ?: []);
            $record = [
                'run_id' => (string) $row->run_id,
                'task_key' => (string) $row->task_key,
                'status' => (string) $row->status,
                'started_at' => (string) $row->started_at,
                'finished_at' => $row->finished_at !== null ? (string) $row->finished_at : null,
                'duration_ms' => $row->duration_ms !== null ? (int) $row->duration_ms : null,
                'details' => $details,
            ];
            $recent[] = $record;
            if (!isset($attempts[$record['task_key']])) {
                $attempts[$record['task_key']] = $record;
            }
            if ($record['status'] === 'succeeded' && !isset($successes[$record['task_key']])) {
                $successes[$record['task_key']] = $record;
            }
        }

        return [
            'recent' => array_slice($recent, 0, max(1, min(100, $limit))),
            'latest_attempts' => $attempts,
            'latest_successes' => $successes,
        ];
    }

    private function finish(string $id, string $status, array $details): void
    {
        $row = DB::table('appliance_task_runs')->where('run_id', $id)->first(['started_at']);
        if (!$row) return;

        $finished = now()->utc();
        $started = Carbon::parse((string) $row->started_at, 'UTC')->utc();
        DB::table('appliance_task_runs')->where('run_id', $id)->update([
            'status' => $status,
            'finished_at' => $finished,
            'duration_ms' => (int) max(0, $started->diffInMilliseconds($finished)),
            'details' => json_encode($this->safe($details), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
        ]);
    }

    private function safe(array $details): array
    {
        $result = [];
        foreach (array_slice($details, 0, 30, true) as $key => $value) {
            $name = (string) $key;
            if (preg_match('/password|token|secret|private.?key|credential|authorization|cookie|app.?key/i', $name)) {
                $result[$name] = '[REDACTED]';
            } elseif (is_string($value)) {
                $result[$name] = $this->redact($value);
            } elseif (is_scalar($value) || $value === null) {
                $result[$name] = $value;
            } else {
                $result[$name] = '[OMITTED]';
            }
        }
        return $result;
    }

    private function redact(string $value): string
    {
        $value = preg_replace('/(password|passwd|token|secret|authorization|cookie|app[_-]?key)\s*[:=]\s*[^\s,;]+/i', '$1=[REDACTED]', $value) ?? '[REDACTED]';
        return mb_substr($value, 0, 600);
    }
}
