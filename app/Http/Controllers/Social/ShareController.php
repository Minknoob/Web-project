<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;

use App\Models\Note;
use App\Models\NoteShare;
use App\Models\User;
use App\Notifications\NoteSharedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** TV1 – Chủ note chia sẻ / đổi quyền / thu hồi. Mọi hàm đều chỉ dành cho chủ note. */
class ShareController extends Controller
{
    public function index(Request $request, Note $note): JsonResponse
    {
        $this->ownerOnly($request, $note);

        return response()->json($this->payload($note));
    }

    public function store(Request $request, Note $note): JsonResponse
    {
        $this->ownerOnly($request, $note);

        // Note đang khóa mật khẩu thì không cho chia sẻ (quy ước PHAN_CONG.md 2.4)
        if ($note->has_password) {
            return response()->json([
                'message' => 'This note is password-protected. Turn off the lock before sharing.',
                'errors'  => ['emails' => ['This note is password-protected.']],
            ], 422);
        }

        $request->validate([
            'emails'     => ['required'],
            'emails.*'   => ['string', 'max:255'],
            'permission' => ['required', Rule::in(NoteShare::PERMISSIONS)],
        ], [
            'emails.required'     => 'Please enter at least one email.',
            'emails.*.string'     => 'Invalid email.',
            'permission.required' => 'Please choose a permission.',
            'permission.in'       => 'Invalid sharing permission.',
        ]);

        $emails = $this->parseEmails($request->input('emails'));
        if (empty($emails)) {
            return $this->emailError('Please enter at least one email.');
        }

        $me = $request->user();
        $problems = [];
        $found = User::whereIn(DB::raw('LOWER(email)'), $emails)->get()
            ->keyBy(fn (User $u) => mb_strtolower($u->email));

        foreach ($emails as $email) {
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $problems[] = "\"{$email}\" is not a valid email.";
            } elseif (mb_strtolower($me->email) === $email) {
                $problems[] = 'You cannot share a note with yourself.';
            } elseif (! $found->has($email)) {
                $problems[] = "No account uses the email \"{$email}\".";
            }
        }

        // Có email sai thì không chia sẻ ai cả, để người dùng sửa rồi gửi lại
        if (! empty($problems)) {
            return $this->emailError($problems);
        }

        foreach ($emails as $email) {
            $recipient = $found[$email];

            $share = NoteShare::updateOrCreate(
                ['note_id' => $note->id, 'shared_with_user_id' => $recipient->id],
                ['permission' => $request->input('permission')]
            );

            // Chỉ báo cho người nhận ở lần chia sẻ đầu tiên
            if ($share->wasRecentlyCreated) {
                $this->notifyRecipient($recipient, $note, $me, $share->permission);
            }
        }

        return response()->json($this->payload($note), 201);
    }

    public function update(Request $request, Note $note, NoteShare $share): JsonResponse
    {
        $this->ownerOnly($request, $note);
        abort_unless((int) $share->note_id === (int) $note->id, 404);

        $data = $request->validate([
            'permission' => ['required', Rule::in(NoteShare::PERMISSIONS)],
        ], ['permission.in' => 'Invalid sharing permission.']);

        $share->update($data);

        return response()->json($this->payload($note));
    }

    public function destroy(Request $request, Note $note, NoteShare $share): JsonResponse
    {
        $this->ownerOnly($request, $note);
        abort_unless((int) $share->note_id === (int) $note->id, 404);

        $share->delete();

        return response()->json($this->payload($note));
    }

    // ------------------------------------------------------------------

    private function ownerOnly(Request $request, Note $note): void
    {
        abort_unless($note->isOwnedBy($request->user()), 403);
    }

    /** Nhận mảng hoặc chuỗi "a@x.com, b@y.com" -> mảng email chữ thường, không trùng. */
    private function parseEmails(mixed $raw): array
    {
        $items = is_array($raw) ? $raw : preg_split('/[\s,;]+/', (string) $raw);

        return collect($items)
            ->map(fn ($e) => mb_strtolower(trim((string) $e)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function emailError(string|array $messages): JsonResponse
    {
        $messages = (array) $messages;

        return response()->json(['message' => $messages[0], 'errors' => ['emails' => $messages]], 422);
    }

    private function notifyRecipient(User $recipient, Note $note, User $sharer, string $permission): void
    {
        try {
            $recipient->notify(new NoteSharedNotification($note, $sharer, $permission));
        } catch (\Throwable $e) {
            // Gửi mail lỗi (SMTP) không được làm hỏng việc chia sẻ; thông báo trong app vẫn đã được lưu
            report($e);
        }
    }

    private function payload(Note $note): array
    {
        $shares = $note->shares()->with('recipient:id,name,email')->orderBy('created_at')->get()
            ->map(fn (NoteShare $s) => [
                'id'            => $s->id,
                'name'          => $s->recipient->name,
                'email'         => $s->recipient->email,
                'permission'    => $s->permission,
                'shared_at'     => $s->created_at->toIso8601String(),
                'shared_at_text' => $s->created_at->format('d/m/Y H:i'),
            ]);

        return ['note_id' => $note->id, 'is_shared' => $shares->isNotEmpty(), 'shares' => $shares];
    }
}
