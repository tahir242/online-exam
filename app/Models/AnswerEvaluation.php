<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnswerEvaluation extends Model
{
    public $timestamps = false;

    protected $fillable = ['attempt_question_id', 'evaluator_id', 'stage', 'previous_marks', 'awarded_marks', 'comment', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluator_id');
    }
}
