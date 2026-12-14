<?php

namespace App\Support;

use App\Services\SettingsService;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/** Presentation helpers. Values are stored in UTC and shown in the configured display time zone. */
final class Format
{
    public static function tz(): string
    {
        return (string) app(SettingsService::class)->get('general.timezone', config('examination.display_timezone', 'UTC'));
    }

    public static function local(?CarbonInterface $value): ?CarbonInterface
    {
        return $value?->copy()->setTimezone(self::tz());
    }

    public static function dateTime(mixed $value): string
    {
        if (! $value) {
            return '—';
        }
        $s = app(SettingsService::class);

        return self::local(Carbon::parse($value))->format($s->get('general.date_format').' '.$s->get('general.time_format'));
    }

    public static function date(mixed $value): string
    {
        return $value ? self::local(Carbon::parse($value))->format(app(SettingsService::class)->get('general.date_format')) : '—';
    }

    public static function time(mixed $value): string
    {
        return $value ? self::local(Carbon::parse($value))->format(app(SettingsService::class)->get('general.time_format')) : '—';
    }

    /**
     * The time alone when it falls on the same day as $sameDayAs (default: today, in the display
     * time zone), otherwise date and time, so a time is never read against the wrong day.
     */
    public static function moment(mixed $value, mixed $sameDayAs = null): string
    {
        if (! $value) {
            return '—';
        }
        $day = self::local(Carbon::parse($sameDayAs ?? now()))->toDateString();

        return self::local(Carbon::parse($value))->toDateString() === $day ? self::time($value) : self::dateTime($value);
    }

    /** Value for <input type="datetime-local"> in display time zone. */
    public static function inputDateTime(?CarbonInterface $value): string
    {
        return $value ? self::local($value)->format('Y-m-d\TH:i') : '';
    }

    /** Parse a datetime-local input given in the display time zone into UTC. */
    public static function parseLocal(?string $value): ?Carbon
    {
        return $value ? Carbon::parse($value, self::tz())->utc() : null;
    }

    public static function marks(mixed $value): string
    {
        if ($value === null) {
            return '—';
        }
        $f = (float) $value;

        return rtrim(rtrim(number_format($f, 2, '.', ''), '0'), '.');
    }

    public static function duration(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return trim(($h ? $h.' h ' : '').($m ? $m.' min' : ''));
    }
}
