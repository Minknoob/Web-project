{{-- Gắn nhãn cho note (TV1). TV2 nhúng trong màn hình sửa note:
     @include('labels.picker', ['note' => $note])
     Chỉ chủ note mới thấy. Gọi PUT /notes/{id}/labels mỗi khi tick / bỏ tick. --}}
@if ($note->isOwnedBy(auth()->user()))
    @php
        $allLabels = auth()->user()->labels()->orderBy('name')->get(['id', 'name']);
        $checkedIds = $note->labels()->pluck('labels.id')->all();
    @endphp
    <div class="dropdown label-picker" data-label-picker data-note-id="{{ $note->id }}"
         data-checked='@json($checkedIds)'>
        <button class="button-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown"
                data-bs-auto-close="outside" aria-expanded="false">
            <i class="bi bi-tag"></i> <span data-label-picker-summary>Labels</span>
        </button>
        <div class="dropdown-menu label-picker-menu" data-label-picker-menu>
            @forelse ($allLabels as $label)
                <label class="label-picker-item">
                    <input type="checkbox" value="{{ $label->id }}" @checked(in_array($label->id, $checkedIds))>
                    <span>{{ $label->name }}</span>
                </label>
            @empty
                <p class="label-picker-empty">No labels yet. Create one under "Manage labels".</p>
            @endforelse
        </div>
    </div>
@endif
