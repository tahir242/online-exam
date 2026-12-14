<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DataTransfer extends Model
{
    protected $fillable = ['user_id', 'direction', 'type', 'status', 'original_name', 'file_path', 'result_path',
        'options', 'summary', 'total_rows', 'processed_rows', 'failed_rows', 'error', 'completed_at'];

    protected $casts = ['options' => 'array', 'summary' => 'array', 'completed_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
