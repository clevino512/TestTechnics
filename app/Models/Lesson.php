<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lesson extends Model
{
    protected $fillable = [
        'title',
        'description',
        'file_path',
        'duration',
        'position',
        'is_published',
        'available_from',
        'due_at',
        'lesson_type_id',
        'module_id',
    ];

    protected $casts = [
        'duration' => 'decimal:2',
        'position' => 'integer',
        'is_published' => 'boolean',
        'available_from' => 'datetime',
        'due_at' => 'datetime',
    ];

    public function module(): BelongsTo
    {
        return $this->belongsTo(CourseModule::class, 'module_id');
    }

    public function lessonType(): BelongsTo
    {
        return $this->belongsTo(LessonType::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(LessonFile::class)->orderBy('position');
    }
}
