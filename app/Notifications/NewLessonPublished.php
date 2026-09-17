<?php

namespace App\Notifications;

use App\Models\Lesson;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NewLessonPublished extends Notification
{
    use Queueable;

    public function __construct(public Lesson $lesson) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $this->lesson->loadMissing('module.course');

        return [
            'kind' => 'new_lesson',
            'title' => 'Nouvelle leçon disponible',
            'message' => $this->lesson->title.' a été ajoutée au cours '.$this->lesson->module->course->name.'.',
            'url' => route('etudiant.courses.index', ['course' => $this->lesson->module->course_id]),
            'available_from' => $this->lesson->available_from?->toDateTimeString(),
            'due_at' => $this->lesson->due_at?->toDateTimeString(),
        ];
    }
}
