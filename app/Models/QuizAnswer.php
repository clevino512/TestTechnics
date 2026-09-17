<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuizAnswer extends Model
{
    protected $fillable = ['quiz_attempt_id', 'question_id', 'option_id', 'is_correct'];

    protected $casts = ['is_correct' => 'boolean'];

    public function option(): BelongsTo
    {
        return $this->belongsTo(AssessmentOption::class, 'option_id');
    }
}
