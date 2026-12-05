@extends('layouts.notes')

@section('title', $note->title ?: 'Note')

@push('head')
    <meta name="note-update-url" content="{{ route('notes.update', $note) }}">
@endpush

@section('content')
<main class="main-content">
    <section class="notes-section" data-note-editor data-note-id="{{ $note->id }}"
             data-can-edit="{{ $canEdit ? '1' : '0' }}" data-is-owner="{{ $isOwner ? '1' : '0' }}">

        <div class="section-toolbar">
            <a class="button-secondary" href="{{ $isOwner ? route('home') : route('shared.index') }}">
                <i class="bi bi-arrow-left"></i> Back
            </a>

            <div class="editor-actions">
                @if ($isOwner)
                    @include('labels.picker', ['note' => $note])
                    <button class="button-secondary" type="button" data-bs-toggle="modal" data-bs-target="#shareModal">
                        <i class="bi bi-people"></i> Share
                    </button>
                @endif
            </div>
        </div>

        @unless ($isOwner)
            <div class="verification-alert" role="status">
                <span class="alert-icon"><i class="bi {{ $canEdit ? 'bi-pencil-square' : 'bi-eye' }}"></i></span>
                <span>Note by <strong>{{ $note->user->name }}</strong> — you
                    {{ $canEdit ? 'can edit it' : 'have read-only access' }}.</span>
            </div>
        @endunless

        <div class="note-editor">
            <input class="editor-title-input" id="note-title" type="text" placeholder="Title"
                   value="{{ $note->title }}" @readonly(! $canEdit)>
            <textarea class="editor-content-input" id="note-content" rows="14"
                      placeholder="Start writing..." @readonly(! $canEdit)>{{ $note->content }}</textarea>
            <div class="editor-footer">
                <span class="autosave-status"><i class="bi bi-cloud-check"></i> Auto-save</span>
                <span class="autosave-time" id="autosaveStatus" aria-live="polite"></span>
                <span class="collab-status" id="collabStatus" aria-live="polite"></span>
            </div>
        </div>
    </section>
</main>
@endsection

@push('modals')
    @include('shares.modal', ['note' => $note])
@endpush

@push('scripts')
<script>
    // Chạy sau khi các module Vite (defer) đã nạp xong -> realtime.js đã sẵn sàng nghe sự kiện
    window.addEventListener('DOMContentLoaded', () => {
        const root = document.querySelector('[data-note-editor]');
        const title = document.getElementById('note-title');
        const content = document.getElementById('note-content');
        const status = document.getElementById('autosaveStatus');
        const collab = document.getElementById('collabStatus');
        const noteId = Number(root.dataset.noteId);
        const canEdit = root.dataset.canEdit === '1';
        let saveTimer;

        function save() {
            status.textContent = 'Saving...';
            const updateUrl = document.querySelector('meta[name="note-update-url"]').content;
            window.axios.put(updateUrl, { title: title.value, content: content.value })
                .then(() => { status.textContent = 'Saved'; })
                .catch((error) => {
                    status.textContent = error.response?.data?.message || 'Unable to save. Please try again.';
                });
        }

        if (canEdit) {
            [title, content].forEach((el) => el.addEventListener('input', () => {
                // Báo cho realtime.js (TV1) để phát cho người khác
                document.dispatchEvent(new CustomEvent('note:local-change', {
                    detail: { noteId, title: title.value, content: content.value },
                }));
                clearTimeout(saveTimer);
                saveTimer = setTimeout(save, 600);
            }));
        }

        // Nhận thay đổi từ người khác
        document.addEventListener('note:remote-update', (e) => {
            const d = e.detail;
            if (d.noteId !== noteId) return;
            const apply = (el, value) => {
                if (value == null || el.value === value) return;
                const pos = el.selectionStart;           // giữ vị trí con trỏ
                el.value = value;
                try { el.setSelectionRange(pos, pos); } catch (err) {}
            };
            apply(title, d.title);
            apply(content, d.content);
            collab.textContent = `${d.fromName} just edited this note.`;
        });

        document.dispatchEvent(new CustomEvent('note:opened', { detail: { noteId, canEdit } }));
    });
</script>
@endpush
