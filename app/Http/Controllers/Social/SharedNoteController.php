<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;

use App\Notifications\NoteSharedNotification;
use Illuminate\Http\Request;

/** TV1 – Trang "Được chia sẻ với tôi". */
class SharedNoteController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $shares = $user->receivedShares()
            ->with(['note' => fn ($q) => $q->withCount('shares'), 'note.user:id,name,email,avatar'])
            ->latest('created_at')
            ->get()
            ->filter(fn ($share) => $share->note !== null);

        // Đã vào trang này thì coi như đã xem các thông báo chia sẻ
        $user->unreadNotifications()
            ->where('type', NoteSharedNotification::class)
            ->update(['read_at' => now()]);

        return view('shares.index', ['shares' => $shares]);
    }
}
