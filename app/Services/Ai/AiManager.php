<?php

namespace App\Services\Ai;

use App\Models\AiProvider;
use App\Services\SettingsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Resolves providers to their drivers and decides which provider serves which feature. */
class AiManager
{
    public const GENERATION = 'generation';

    public const MARKING = 'marking';

    public function __construct(private SettingsService $settings) {}

    public function driver(AiProvider $provider): AiDriver
    {
        $class = self::driverClass($provider->driver);

        return new $class($provider);
    }

    /** @return class-string<AiDriver> */
    public static function driverClass(string $driver): string
    {
        return config('ai.drivers')[$driver] ?? throw new InvalidArgumentException("Unknown AI driver \"{$driver}\".");
    }

    /** @return Collection<int, AiProvider> */
    public function enabledProviders(): Collection
    {
        return AiProvider::where('is_enabled', true)->orderBy('id')->get();
    }

    /** The provider chosen for a feature, or null when the feature or the provider is switched off. */
    public function providerFor(string $feature): ?AiProvider
    {
        if (! $this->settings->get("ai.{$feature}_enabled")) {
            return null;
        }

        return AiProvider::where('key', (string) $this->settings->get("ai.{$feature}_provider"))->where('is_enabled', true)->first();
    }

    public function available(string $feature): bool
    {
        return $this->providerFor($feature) !== null;
    }

    /**
     * Whether background jobs are waiting while no worker takes them, so AI requests would never start.
     * Known for the database queue only.
     */
    public function workerStopped(): bool
    {
        if (config('queue.default') !== 'database') {
            return false;
        }
        $jobs = DB::connection(config('queue.connections.database.connection'))->table(config('queue.connections.database.table', 'jobs'));

        return (clone $jobs)->whereNull('reserved_at')->where('available_at', '<', now()->subMinutes(2)->timestamp)->exists()
            // A long job keeps the others waiting although the worker is fine.
            && (clone $jobs)->where('reserved_at', '>', now()->subHour()->timestamp)->doesntExist();
    }
}
