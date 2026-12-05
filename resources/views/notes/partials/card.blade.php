{{-- ======================= TV2 SỞ HỮU =======================
     Bản tối thiểu do TV1 viết để trang "Được chia sẻ với tôi" dùng được.
     TV2 thay bằng thẻ note thật. Giữ nguyên: class `note-card`, `data-note-id`,
     và vùng `.note-badges` chứa icon ghim / chia sẻ / khóa (hiện ở cả grid và list).
     Biến: $note (App\Models\Note), $readonly (bool, mặc định false) --}}
@php $readonly = $readonly ?? false; @endphp
<article class="note-card{{ $note->has_password ? ' note-card-locked' : '' }}" data-note-id="{{ $note->id }}">
    <div class="note-card-content">
        <div class="note-meta-icons note-badges" aria-label="Note status">
            @if ($note->is_pinned)
                <span class="status-icon status-pinned" title="Pinned" aria-label="Pinned"><i class="bi bi-pin-angle-fill"></i></span>
            @endif
            @if ($note->is_shared)
                <span class="status-icon" title="Shared" aria-label="Shared"><i class="bi bi-people-fill"></i></span>
            @endif
            @if ($note->has_password)
                <span class="status-icon lock-status" title="Locked" aria-label="Locked"><i class="bi bi-lock-fill"></i></span>
            @endif
        </div>

        <div class="note-copy">
            <h3 class="note-title">
                <a class="stretched-link" href="{{ route('notes.show', $note) }}">{{ $note->title }}</a>
            </h3>
            <p class="note-excerpt">
                {{ $note->has_password ? 'Content hidden to protect privacy.' : \Illuminate\Support\Str::limit(strip_tags((string) $note->content), 160) }}
            </p>
        </div>

        <div class="note-footer">
            <div class="note-labels">
                @unless ($readonly)
                    @foreach ($note->labels as $label)
                        <span class="note-label" data-label-id="{{ $label->id }}">{{ $label->name }}</span>
                    @endforeach
                @endunless
            </div>
            <span class="note-updated">{{ $note->updated_at?->diffForHumans() }}</span>
        </div>
    </div>
</article>
