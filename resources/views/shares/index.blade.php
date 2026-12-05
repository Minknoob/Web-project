@extends('layouts.notes')

@section('title', 'Shared with me')

@section('content')
<main class="main-content">
    <section class="notes-section" aria-labelledby="sharedHeading">
        <div class="section-toolbar">
            <div>
                <p class="eyebrow section-eyebrow">COLLABORATION</p>
                <h2 id="sharedHeading">Shared with me<span class="section-period">.</span></h2>
            </div>
        </div>

        @if ($shares->isEmpty())
            <div class="empty-state">
                <div class="empty-illustration" aria-hidden="true">
                    <div class="empty-sheet"><i class="bi bi-people"></i><span></span><span></span><span></span></div>
                </div>
                <h3>No notes have been shared with you yet</h3>
                <p>When someone shares a note with your email, it will appear here.</p>
            </div>
        @else
            <div class="notes-results" id="sharedResults" data-view="grid">
                <section class="note-group" aria-label="Shared notes">
                    <div class="note-grid">
                        @foreach ($shares as $share)
                            <div class="shared-item">
                                @include('notes.partials.card', ['note' => $share->note, 'readonly' => true])

                                <div class="shared-meta">
                                    <span class="share-badge share-badge-{{ $share->permission }}">
                                        <i class="bi {{ $share->permission === 'edit' ? 'bi-pencil-square' : 'bi-eye' }}"></i>
                                        {{ $share->permission === 'edit' ? 'Editable' : 'Read-only' }}
                                    </span>
                                    <span class="shared-by" title="{{ $share->note->user->email }}">
                                        Shared by <strong>{{ $share->note->user->name }}</strong>
                                    </span>
                                    <time class="shared-at" datetime="{{ $share->created_at->toIso8601String() }}">
                                        {{ $share->created_at->format('d/m/Y H:i') }}
                                    </time>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            </div>
        @endif
    </section>
</main>
@endsection

@push('scripts')
<script>
    // Dùng lại kiểu hiển thị (lưới/danh sách) mà người dùng đã chọn ở trang ghi chú
    try {
        const v = localStorage.getItem('noteapp-view');
        const el = document.getElementById('sharedResults');
        if (el && (v === 'list' || v === 'grid')) el.dataset.view = v;
    } catch (e) {}
</script>
@endpush
