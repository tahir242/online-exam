<?php

namespace App\Services;

use Predis\Client;
use Throwable;

class RedisDiagnostics
{
    /** @return array{ok: bool, message: string, info?: array} */
    public function test(array $r): array
    {
        try {
            $params = ['scheme' => 'tcp', 'host' => $r['host'], 'port' => (int) $r['port'],
                'database' => (int) ($r['database'] ?? 0), 'timeout' => (float) ($r['timeout'] ?? 2), 'read_write_timeout' => 3];
            if (! empty($r['password'])) {
                $params['password'] = $r['password'];
            }
            if (! empty($r['username'])) {
                $params['username'] = $r['username'];
            }
            $client = new Client($params);
            $pong = (string) $client->ping();
            $info = $client->info('server');
            $server = $info['Server'] ?? $info;
            $client->disconnect();

            return ['ok' => true, 'message' => 'Connected ('.$pong.')', 'info' => [
                'version' => $server['redis_version'] ?? 'unknown',
                'mode' => $server['redis_mode'] ?? 'unknown',
                'uptime_days' => $server['uptime_in_days'] ?? null,
            ]];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}
