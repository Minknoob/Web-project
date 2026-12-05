{{-- Sidebar (TV1): menu chính + nhãn. Dùng chung cho desktop và offcanvas trên điện thoại. --}}
<aside class="sidebar sidebar-desktop" aria-label="Notes navigation">
    <div class="sidebar-inner">
        @include('partials.sidebar-links', ['mobile' => false])
    </div>
</aside>

<div class="offcanvas offcanvas-start mobile-sidebar" tabindex="-1" id="mobileSidebar" aria-labelledby="mobileSidebarTitle">
    <div class="offcanvas-header">
        <h2 class="offcanvas-title brand-mark" id="mobileSidebarTitle">
            <span class="brand-icon"><i class="bi bi-journal-bookmark-fill"></i></span> Note<span class="brand-accent">App</span>
        </h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close menu"></button>
    </div>
    <div class="offcanvas-body">
        @include('partials.sidebar-links', ['mobile' => true])
    </div>
</div>
