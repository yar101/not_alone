<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class ProfileModerationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $decision,
        public ?string $comment = null,
        public array $fieldComments = [],
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $title = match ($this->decision) {
            'approved' => 'Изменения профиля одобрены',
            'has_remarks' => 'По изменениям профиля есть замечания',
            default => 'Изменения профиля отклонены',
        };

        $body = $this->comment ?: match ($this->decision) {
            'approved' => 'Ваши обновления профиля опубликованы.',
            'has_remarks' => 'Пожалуйста, исправьте отмеченные поля профиля.',
            default => 'Обновления профиля не прошли модерацию.',
        };

        return [
            'type' => 'profile_moderation',
            'decision' => $this->decision,
            'title' => $title,
            'body' => $body,
            'field_comments' => $this->fieldComments,
        ];
    }
}
