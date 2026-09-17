<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class StudentProgressCompleted extends Notification
{
    use Queueable;

    public function __construct(
        public User $student,
        public string $courseName,
        public string $itemType,
        public string $itemName,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'progress_completed',
            'title' => ucfirst($this->itemType).' terminé'.($this->itemType === 'leçon' ? 'e' : ''),
            'message' => $this->student->name.' a terminé '.$this->itemType.' « '.$this->itemName.' » dans '.$this->courseName.'.',
            'url' => route('professeur.dashboard'),
        ];
    }
}
