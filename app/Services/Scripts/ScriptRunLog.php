<?php

namespace App\Services\Scripts;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

class ScriptRunLog
{
    private const HISTORY_LIMIT = 100;

    public function record(array $result, ?string $ip = null): void
    {
        $entries = $this->read($this->runsPath());

        $entries[] = [
            'task' => (string) ($result['task'] ?? 'unknown'),
            'status' => (string) ($result['status'] ?? 'error'),
            'http' => (int) ($result['http'] ?? 500),
            'message' => Str::limit((string) ($result['message'] ?? ''), 300),
            'started_at' => $result['started_at'] ?? now()->toIso8601String(),
            'duration' => $result['duration'] ?? null,
            'ip' => $ip,
            'commands' => array_map(fn (array $command): array => [
                'command' => (string) ($command['command'] ?? ''),
                'exit_code' => (int) ($command['exit_code'] ?? 0),
                'output' => Str::limit((string) ($command['output'] ?? ''), 2000),
            ], array_values((array) ($result['commands'] ?? []))),
        ];

        $this->write($this->runsPath(), array_slice($entries, -self::HISTORY_LIMIT));
    }

    public function recent(int $limit = 20): array
    {
        return array_slice(array_reverse($this->read($this->runsPath())), 0, max(1, $limit));
    }

    public function heartbeat(array $result): void
    {
        $this->write($this->heartbeatPath(), [
            'at' => now()->toIso8601String(),
            'status' => (string) ($result['status'] ?? 'error'),
            'message' => Str::limit((string) ($result['message'] ?? ''), 300),
            'duration' => $result['duration'] ?? null,
        ]);
    }

    public function heartbeatState(): ?array
    {
        $state = $this->readOne($this->heartbeatPath());

        if ($state === null || ! isset($state['at'], $state['status'])) {
            return null;
        }

        return [
            'at' => (string) $state['at'],
            'status' => (string) $state['status'],
            'message' => (string) ($state['message'] ?? ''),
            'duration' => isset($state['duration']) ? (float) $state['duration'] : null,
        ];
    }

    public function heartbeatAt(): ?Carbon
    {
        $state = $this->heartbeatState();
        if ($state === null) {
            return null;
        }

        try {
            return Carbon::parse($state['at']);
        } catch (Throwable) {
            return null;
        }
    }

    public function heartbeatAgeMinutes(): ?int
    {
        $at = $this->heartbeatAt();

        return $at === null ? null : (int) $at->diffInMinutes(now());
    }

    public function heartbeatIsStale(): bool
    {
        $age = $this->heartbeatAgeMinutes();
        if ($age === null) {
            return true;
        }

        return $age > max(1, (int) config('scripts.heartbeat_stale_minutes', 10));
    }

    private function read(string $path): array
    {
        if ($path === '' || ! is_file($path)) {
            return [];
        }

        try {
            $decoded = json_decode((string) file_get_contents($path), true);
        } catch (Throwable) {
            return [];
        }

        return is_array($decoded) ? array_values($decoded) : [];
    }

    private function readOne(string $path): ?array
    {
        if ($path === '' || ! is_file($path)) {
            return null;
        }

        try {
            $decoded = json_decode((string) file_get_contents($path), true);
        } catch (Throwable) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    private function write(string $path, array $value): void
    {
        if ($path === '') {
            return;
        }

        try {
            $encoded = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (! is_string($encoded)) {
                return;
            }

            $dir = dirname($path);
            File::ensureDirectoryExists($dir);

            $tmp = $dir.DIRECTORY_SEPARATOR.'.'.basename($path).'.'.getmypid().'.'.bin2hex(random_bytes(4)).'.tmp';
            if (file_put_contents($tmp, $encoded, LOCK_EX) === false) {
                @unlink($tmp);

                return;
            }

            if (! @rename($tmp, $path)) {
                @unlink($path);
                if (! @rename($tmp, $path)) {
                    @unlink($tmp);
                }
            }
        } catch (Throwable) {
            // Never fail the task if storage is read-only or full.
        }
    }

    private function runsPath(): string
    {
        return (string) config('scripts.runs_path');
    }

    private function heartbeatPath(): string
    {
        return (string) config('scripts.heartbeat_path');
    }
}
