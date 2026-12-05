<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Phát ngay (không qua queue) để người cùng sửa thấy thay đổi gần như tức thì. */
class NoteContentChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(
        public int $noteId,
        public ?string $title,
        public ?string $content,
        public int $userId,
        public string $userName,
    ) {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('note.'.$this->noteId)];
    }

    public function broadcastAs(): string
    {
        return 'note.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'noteId'     => $this->noteId,
            'title'      => $this->title,
            'content'    => $this->content,
            'fromUserId' => $this->userId,
            'fromName'   => $this->userName,
        ];
    }
}
