@php
    /** Các nhãn đang được chọn để lọc (?labels[]=1&labels[]=2) */
    $selectedLabels = collect((array) request()->query('labels', []))
        ->map(fn ($v) => (int) $v)->filter()->unique()->values()->all();
    $onHome = request()->routeIs('home');
    $unread = $sidebar['unread_shares'] ?? 0;
@endphp

<p class="sidebar-caption">YOUR WORKSPACE</p>

<a class="sidebar-link {{ $onHome && empty($selectedLabels) ? 'is-selected' : '' }}" href="{{ route('home') }}">
    <i class="bi bi-journal-text"></i><span>All notes</span>
    <span class="sidebar-count">{{ $sidebar['notes_count'] ?? 0 }}</span>
</a>

<a class="sidebar-link {{ request()->routeIs('shared.index') ? 'is-selected' : '' }}" href="{{ route('shared.index') }}">
    <i class="bi bi-people"></i><span>Shared with me</span>
    <span class="sidebar-count {{ $unread > 0 ? 'sidebar-count-new' : '' }}">{{ $sidebar['shared_count'] ?? 0 }}</span>
</a>

<div class="sidebar-section-heading">
    <p class="sidebar-caption">YOUR LABELS</p>
    <button class="tiny-icon-button" type="button" aria-label="Add label"
            data-bs-toggle="modal" data-bs-target="#labelsModal"><i class="bi bi-plus"></i></button>
</div>

{{-- labels.js vẽ lại danh sách này sau mỗi lần thêm / đổi tên / xóa nhãn --}}
<div class="label-list" data-label-list data-home-url="{{ route('home') }}">
    @forelse ($labels as $label)
        @php
            $next = in_array($label->id, $selectedLabels)
                ? array_values(array_diff($selectedLabels, [$label->id]))
                : array_merge($selectedLabels, [$label->id]);
        @endphp
        <a class="sidebar-link label-filter {{ in_array($label->id, $selectedLabels) ? 'is-selected' : '' }}"
           href="{{ route('home', empty($next) ? [] : ['labels' => $next]) }}"
           data-label-id="{{ $label->id }}">
            <span class="label-dot label-dot-{{ $loop->index % 5 }}"></span>
            <span>{{ $label->name }}</span>
            <span class="sidebar-count">{{ $label->notes_count }}</span>
        </a>
    @empty
        <p class="sidebar-empty">No labels yet.</p>
    @endforelse
</div>

<button class="sidebar-link manage-labels" type="button" data-bs-toggle="modal" data-bs-target="#labelsModal">
    <i class="bi bi-sliders2"></i><span>Manage labels</span>
</button>
