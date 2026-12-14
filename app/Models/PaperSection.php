<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaperSection extends Model
{
    protected $fillable = ['paper_id', 'title', 'instructions', 'sort_order', 'total_marks', 'pick_count'];

    protected $casts = ['total_marks' => 'decimal:2'];

    public function paper(): BelongsTo
    {
        return $this->belongsTo(Paper::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class)->orderBy('sort_order');
    }
}
