<?php

namespace App\Http\Controllers;

use App\Models\Note;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class NoteController extends Controller
{
    private const UNLOCKED_NOTES_SESSION_KEY = 'unlocked_note_passwords';

    public function index(Request $request): View|JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
        ]);
        $search = trim($validated['search'] ?? '');

        $notes = Auth::user()
            ->notes()
            ->with('images')
            ->when($search !== '', function (Builder $query) use ($search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('title', 'like', '%' . $search . '%')
                        ->orWhere('content', 'like', '%' . $search . '%');
                });
            })
            ->orderByDesc('is_pinned')
            ->orderByDesc('pinned_at')
            ->orderByDesc('updated_at')
            ->get();

        if ($request->wantsJson()) {
            $unlockedIds = array_map('strval', $request->session()->get(self::UNLOCKED_NOTES_SESSION_KEY, []));
            $notes = $notes->map(function (Note $note) use ($unlockedIds) {
                $locked = $note->has_password && ! in_array((string) $note->id, $unlockedIds, true);
                return [
                    'id' => $note->id,
                    'title' => $locked ? '' : $note->title,
                    'content' => $locked ? '' : $note->content,
                    'has_password' => $note->has_password,
                    'locked' => $locked,
                ];
            });
            return response()->json(['notes' => $notes]);
        }

        return view('home', compact('notes'));
    }

    public function show(Note $note): JsonResponse
    {
        $this->authorizeNote($note);
        $this->requireUnlocked($note);
        $note->load('images');

        return response()->json(['note' => $note]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'content' => ['nullable', 'string'],
        ]);

        $title = trim((string) ($validated['title'] ?? ''));
        $content = trim((string) ($validated['content'] ?? ''));

        if ($title === '' && $content === '') {
            return response()->json([
                'message' => 'Please enter a title or note content.',
            ], 422);
        }

        $note = Auth::user()->notes()->create([
            'title' => $title !== '' ? $title : '',
            'content' => $content,
        ]);

        return response()->json([
            'message' => 'Note saved.',
            'note' => $note,
        ], 201);
    }

    public function togglePin(Note $note): JsonResponse
    {
        $this->authorizeNote($note);

        $isPinned = ! $note->is_pinned;
        $note->update([
            'is_pinned' => $isPinned,
            'pinned_at' => $isPinned ? now() : null,
        ]);

        return response()->json([
            'message' => $isPinned ? 'Note pinned.' : 'Note unpinned.',
            'pinned' => $isPinned,
        ]);
    }

    public function update(Request $request, Note $note): JsonResponse
    {
        $this->authorizeNote($note);
        $this->requireUnlocked($note);

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'content' => ['nullable', 'string'],
        ]);

        $title = trim((string) ($validated['title'] ?? ''));
        $content = trim((string) ($validated['content'] ?? ''));

        if ($title === '' && $content === '') {
            return response()->json([
                'message' => 'Please enter a title or note content.',
            ], 422);
        }

        $note->update([
            'title' => $title !== '' ? $title : 'New Note',
            'content' => $content,
        ]);

        return response()->json([
            'message' => 'Note updated.',
            'note' => $note,
        ]);
    }

    public function destroy(Note $note): JsonResponse
    {
        $this->authorizeNote($note);
        $this->requireUnlocked($note);

        foreach ($note->images as $image) {
            Storage::disk('public')->delete($image->path);
        }

        $note->delete();

        return response()->json(['message' => 'Note deleted.']);
    }

    public function lock(Request $request, Note $note): JsonResponse
    {
        $this->authorizeNote($note);
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:4', 'confirmed'],
        ]);

        if ($note->has_password) {
            return response()->json(['message' => 'This note is already password-protected.'], 422);
        }

        $note->update(['password' => Hash::make($validated['password'])]);
        $this->forgetUnlocked($note);

        return response()->json([
            'message' => 'Password protection enabled.',
            'has_password' => true,
        ]);
    }

    public function changePassword(Request $request, Note $note): JsonResponse
    {
        $this->authorizeNote($note);
        $validated = $request->validate([
            'old_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:4', 'confirmed'],
        ]);

        if (! $note->has_password) {
            return response()->json(['message' => 'This note is not password-protected.'], 422);
        }
        if (! Hash::check($validated['old_password'], $note->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'old_password' => 'The current password is incorrect.',
            ]);
        }

        $note->update(['password' => Hash::make($validated['password'])]);
        $this->forgetUnlocked($note);

        return response()->json([
            'message' => 'Note password changed.',
            'has_password' => true,
        ]);
    }

    public function unlockCheck(Request $request, Note $note): JsonResponse
    {
        $this->authorizeNote($note);
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! $note->has_password) {
            return response()->json(['message' => 'This note is not password-protected.', 'unlocked' => true]);
        }
        if (! Hash::check($validated['password'], $note->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'password' => 'The note password is incorrect.',
            ]);
        }

        $unlocked = $request->session()->get(self::UNLOCKED_NOTES_SESSION_KEY, []);
        $unlocked[] = (string) $note->id;
        $request->session()->put(self::UNLOCKED_NOTES_SESSION_KEY, array_values(array_unique($unlocked)));

        return response()->json([
            'message' => 'Note unlocked.',
            'unlocked' => true,
            'note' => $note->load('images'),
        ]);
    }

    public function unlock(Request $request, Note $note): JsonResponse
    {
        $this->authorizeNote($note);
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! $note->has_password) {
            return response()->json(['message' => 'This note is not password-protected.'], 422);
        }
        if (! Hash::check($validated['password'], $note->password)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'password' => 'The note password is incorrect.',
            ]);
        }

        $note->update(['password' => null]);
        $this->forgetUnlocked($note);

        return response()->json([
            'message' => 'Password protection removed.',
            'has_password' => false,
        ]);
    }

    public function clearUnlockSession(Request $request, Note $note): JsonResponse
    {
        $this->authorizeNote($note);
        $this->forgetUnlocked($note);

        return response()->json(['message' => 'The note unlock session has ended.']);
    }

    private function authorizeNote(Note $note): void
    {
        abort_unless($note->user_id === Auth::id(), 403);
    }

    private function requireUnlocked(Note $note): void
    {
        if (! $note->has_password) {
            return;
        }

        $unlockedIds = array_map('strval', request()->session()->get(self::UNLOCKED_NOTES_SESSION_KEY, []));
        abort_unless(in_array((string) $note->id, $unlockedIds, true), 423, 'This note is locked.');
    }

    private function forgetUnlocked(Note $note): void
    {
        $unlocked = request()->session()->get(self::UNLOCKED_NOTES_SESSION_KEY, []);
        $unlocked = array_values(array_filter(
            array_map('strval', $unlocked),
            fn (string $id) => $id !== (string) $note->id
        ));
        request()->session()->put(self::UNLOCKED_NOTES_SESSION_KEY, $unlocked);
    }
}
