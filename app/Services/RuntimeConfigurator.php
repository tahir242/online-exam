<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Applies database settings to the runtime configuration on every request.
 *
 * Redis safety: cache/queue/session are switched to Redis only when enabled in settings AND a
 * recent connectivity probe succeeded. The probe result is cached for 30 s in the local file
 * store, so an unreachable Redis server degrades the application to database drivers instead
 * of taking it down.
 */
class RuntimeConfigurator
{
    public function __construct(private SettingsService $settings) {}

    public function apply(): void
    {
        try {
            $s = $this->settings->all();
        } catch (Throwable $e) {
            Log::error('Runtime configuration skipped', ['error' => $e->getMessage()]);

            return;
        }

        config([
            'app.name' => $s['general']['app_name'] ?: config('app.name'),
            'session.lifetime' => max(5, (int) $s['general']['session_timeout']),
            'mail.from.address' => $s['mail']['from_email'] ?: config('mail.from.address'),
            'mail.from.name' => $s['mail']['from_name'] ?: config('mail.from.name'),
        ]);

        $this->applyRedis($s['redis']);
    }

    public function redisConfig(array $r): array
    {
        return [
            'host' => $r['host'], 'port' => (int) $r['port'],
            'username' => $r['username'] ?: null, 'password' => $r['password'] ?: null,
            'database' => (int) $r['database'], 'timeout' => (float) $r['timeout'],
            'read_write_timeout' => 5,
        ];
    }

    private function applyRedis(array $r): void
    {
        $wanted = $r['use_for_cache'] || $r['use_for_queue'] || $r['use_for_session'];

        config([
            'database.redis.client' => 'predis',
            'database.redis.default' => $this->redisConfig($r),
            'database.redis.cache' => array_merge($this->redisConfig($r), ['database' => (int) $r['cache_database']]),
        ]);

        if (! $wanted || ! $this->redisHealthy($r)) {
            return;
        }

        if ($r['use_for_cache']) {
            config(['cache.default' => 'redis']);
        }
        if ($r['use_for_queue']) {
            config(['queue.default' => 'redis']);
        }
        if ($r['use_for_session']) {
            config(['session.driver' => 'redis', 'session.connection' => 'default']);
        }
    }

    private function redisHealthy(array $r): bool
    {
        $key = 'redis_probe.'.md5($r['host'].':'.$r['port'].':'.$r['database']);

        return Cache::store('file')->remember($key, 30, function () use ($r) {
            $result = app(RedisDiagnostics::class)->test($r);
            if (! $result['ok']) {
                Log::warning('Redis unavailable – falling back to database drivers', ['error' => $result['message']]);
            }

            return $result['ok'];
        });
    }
}
