<?php

namespace App\Notifications;

use App\Models\Note;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NoteSharedNotification extends Notification
{
    public function __construct(
        public Note $note,
        public User $sharer,
        public string $permission,
    ) {
    }

    public function via(object $notifiable): array
    {
        // 'database' chạy trước 'mail': mail lỗi thì thông báo trong app vẫn còn
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $title = $this->note->title ?? '';
        $perm = $this->permission === 'edit' ? 'edit' : 'read-only';

        return (new MailMessage)
            ->subject("{$this->sharer->name} shared a note with you")
            ->greeting("Hello {$notifiable->name},")
            ->line("{$this->sharer->name} ({$this->sharer->email}) shared the note \"{$title}\" with you.")
            ->line("Your permission: {$perm}.")
            ->action('View shared notes', route('shared.index'));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'note_id'       => $this->note->id,
            'note_title'    => $this->note->title,
            'sharer_name'   => $this->sharer->name,
            'sharer_email'  => $this->sharer->email,
            'permission'    => $this->permission,
        ];
    }
}
