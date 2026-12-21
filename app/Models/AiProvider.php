<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Connection settings of a generative AI provider. The API key is encrypted with the APP_KEY, is
 * hidden from serialisation and is only read by the server-side drivers through secret().
 */
class AiProvider extends Model
{
    use HasFactory;

    protected $fillable = ['key', 'name', 'driver', 'base_url', 'default_model', 'timeout_seconds', 'is_enabled',
        'available_models', 'last_test_ok', 'last_test_message', 'last_tested_at', 'updated_by'];

    protected $hidden = ['api_key'];

    protected $casts = ['is_enabled' => 'boolean', 'timeout_seconds' => 'integer', 'available_models' => 'array',
        'last_test_ok' => 'boolean', 'last_tested_at' => 'datetime'];

    /** Set (encrypted) or remove the API key. The model still has to be saved. */
    public function setSecret(?string $plain): static
    {
        return $this->forceFill(['api_key' => $plain === null || $plain === '' ? null : Crypt::encryptString($plain)]);
    }

    /** The decrypted API key, or an empty string when none is stored or the APP_KEY has changed. */
    public function secret(): string
    {
        if (! $this->api_key) {
            return '';
        }
        try {
            return Crypt::decryptString($this->api_key);
        } catch (Throwable) {
            return '';
        }
    }

    public function hasSecret(): bool
    {
        return $this->secret() !== '';
    }
}
