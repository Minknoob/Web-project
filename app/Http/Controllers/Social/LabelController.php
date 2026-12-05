<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;

use App\Models\Label;
use App\Models\Note;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** TV1 – Quản lý nhãn (xem, thêm, đổi tên, xóa) và gắn nhãn vào note. */
class LabelController extends Controller
{
    private const MESSAGES = [
        'name.required' => 'Please enter a label name.',
        'name.max'      => 'Label names can be at most 50 characters.',
        'name.unique'   => 'You already have a label with this name.',
    ];

    public function index(Request $request): JsonResponse
    {
        return response()->json(['labels' => $this->labelsOf($request)]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:50',
                Rule::unique('labels', 'name')->where('user_id', $request->user()->id),
            ],
        ], self::MESSAGES);

        $request->user()->labels()->create($data);

        return response()->json(['labels' => $this->labelsOf($request)], 201);
    }

    public function update(Request $request, Label $label): JsonResponse
    {
        $this->ownLabel($request, $label);
        $request->merge(['name' => trim((string) $request->input('name'))]);

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:50',
                Rule::unique('labels', 'name')
                    ->where('user_id', $request->user()->id)
                    ->ignore($label->id),
            ],
        ], self::MESSAGES);

        // Đổi tên ở đây là đủ: note chỉ tham chiếu nhãn qua id nên tự hiển thị tên mới
        $label->update($data);

        return response()->json(['labels' => $this->labelsOf($request)]);
    }

    public function destroy(Request $request, Label $label): JsonResponse
    {
        $this->ownLabel($request, $label);

        // Chỉ gỡ liên kết, KHÔNG xóa note
        $label->notes()->detach();
        $label->delete();

        return response()->json(['labels' => $this->labelsOf($request)]);
    }

    /** PUT /notes/{note}/labels  – gắn nhãn cho note (chỉ chủ note). */
    public function sync(Request $request, Note $note): JsonResponse
    {
        abort_unless($note->isOwnedBy($request->user()), 403);

        $request->validate([
            'label_ids'   => ['present', 'array'],
            'label_ids.*' => ['integer'],
        ]);

        // Chỉ nhận nhãn của chính user, bỏ qua id lạ
        $ids = $request->user()->labels()
            ->whereIn('id', $request->input('label_ids', []))
            ->pluck('id')
            ->all();

        $note->labels()->sync($ids);

        return response()->json([
            'note_id' => $note->id,
            'labels'  => $note->labels()->orderBy('name')->get(['labels.id', 'labels.name']),
        ]);
    }

    private function ownLabel(Request $request, Label $label): void
    {
        abort_unless((int) $label->user_id === (int) $request->user()->id, 403);
    }

    private function labelsOf(Request $request)
    {
        return $request->user()->labels()
            ->withCount('notes')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Label $l) => ['id' => $l->id, 'name' => $l->name, 'notes_count' => $l->notes_count]);
    }
}
