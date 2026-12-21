<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Writes the application audit trail (database) and mirrors it to the PSR-3 "audit" log channel. */
class AuditLogger
{
    private const REDACT = ['password', 'remember_token', 'client_secret', 'smtp_password', 'api_key'];

    public function log(string $event, ?Model $subject = null, array $old = [], array $new = [], ?string $description = null, ?int $userId = null): AuditLog
    {
        $request = request();
        $entry = AuditLog::create([
            'user_id' => $userId ?? auth()->id(),
            'event' => $event,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'old_values' => $old ? $this->redact($old) : null,
            'new_values' => $new ? $this->redact($new) : null,
            'description' => $description ? Str::limit($description, 250) : null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
            'created_at' => now(),
        ]);

        Log::channel('audit')->info($event, [
            'user_id' => $entry->user_id,
            'subject' => $entry->auditable_type ? $entry->auditable_type.'#'.$entry->auditable_id : null,
            'description' => $description,
            'ip' => $entry->ip_address,
        ]);

        return $entry;
    }

    /** Log the dirty attributes of a model that is about to be / was just saved. */
    public function changes(string $event, Model $model, ?string $description = null): void
    {
        $changes = $model->getChanges();
        unset($changes['updated_at']);
        if (! $changes && ! $model->wasRecentlyCreated) {
            return;
        }
        $old = array_intersect_key($model->getOriginal(), $changes);
        $this->log($event, $model, $old, $model->wasRecentlyCreated ? $model->attributesToArray() : $changes, $description);
    }

    /**
     * Compare two attribute arrays and return only the changed keys as [old, new].
     * Dates are compared by value; numeric strings by numeric value.
     *
     * @return array{0: array, 1: array}
     */
    public static function diff(array $old, array $new): array
    {
        $norm = fn ($v) => match (true) {
            $v instanceof \DateTimeInterface => $v->format('c'),
            is_bool($v) => (int) $v,
            is_numeric($v) => (float) $v,
            default => $v,
        };
        $o = [];
        $n = [];
        foreach ($new as $k => $v) {
            if ($norm($old[$k] ?? null) !== $norm($v)) {
                $o[$k] = $old[$k] ?? null;
                $n[$k] = $v;
            }
        }

        return [$o, $n];
    }

    private function redact(array $values): array
    {
        foreach ($values as $k => $v) {
            if (in_array($k, self::REDACT, true)) {
                $values[$k] = '[redacted]';
            }
        }

        return $values;
    }
}
