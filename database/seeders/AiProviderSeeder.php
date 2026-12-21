<?php

namespace Database\Seeders;

use App\Models\AiProvider;
use Illuminate\Database\Seeder;

/** Idempotent: adds missing providers (disabled) and never changes existing ones. */
class AiProviderSeeder extends Seeder
{
    public function run(): void
    {
        // During an upgrade, migrations run while the configuration cached by the previous release is still active.
        $presets = config('ai.providers') ?? (require config_path('ai.php'))['providers'];
        foreach ($presets as $key => $preset) {
            AiProvider::firstOrCreate(['key' => $key], $preset);
        }
    }
}
