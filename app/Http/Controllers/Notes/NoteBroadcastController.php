<?php

namespace App\Http\Controllers\Notes;

use App\Http\Controllers\Controller;

use App\Events\NoteContentChanged;
use App\Models\Note;
use Illuminate\Http\Request;

/**
 * TV1 – Cộng tác realtime.
 * Việc LƯU note vẫn do TV2 (auto-save); controller này chỉ phát thay đổi
 * tới những người khác đang mở cùng note qua WebSocket (Reverb).
 */
class NoteBroadcastController extends Controller
{
    public function store(Request $request, Note $note)
    {
        $user = $request->user();

        // Chủ note hoặc người được chia sẻ quyền "edit" mới được phát thay đổi
        abort_unless($note->canBeEditedBy($user), 403);

        $data = $request->validate([
            'title'   => ['nullable', 'string', 'max:255'],
            'content' => ['nullable', 'string', 'max:500000'],
        ]);

        broadcast(new NoteContentChanged(
            $note->id,
            $data['title'] ?? null,
            $data['content'] ?? null,
            $user->id,
            $user->name,
        ))->toOthers();

        return response()->noContent();
    }
}
