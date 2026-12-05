<!doctype html>
<html lang="en"
      data-bs-theme="{{ $prefs['theme'] }}"
      data-note-font="{{ $prefs['font_size'] }}"
      data-note-color="{{ $prefs['note_color'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ $prefs['theme'] === 'light' ? '#f5f6f2' : '#080a0e' }}">
    <title>@yield('title', 'My notes')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@300;400;500;600;700&family=Instrument+Serif:ital@0;1&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    @vite(['resources/sass/home.scss', 'resources/sass/social.scss', 'resources/js/social.js'])
    @stack('head')
</head>
<body class="notes-app">
    @php $user = auth()->user(); @endphp

    <nav class="topbar" aria-label="Main navigation">
        <div class="topbar-brand">
            
            {{-- Sidebar Button --}}
            <button class="icon-button mobile-menu-button" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-controls="mobileSidebar" aria-label="Open menu">
                
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" width="25" height="25" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                </svg>

            </button>

            {{-- Brand --}}
            <a class="d-inline-flex align-items-center gap-2"
               href="{{ url('/') }}"
               aria-label="NoteApp - Home">

                {{-- Brand Icon --}}
                <span class="gc-brand-icon" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24"
                         fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M7 4.5h9.5L20 8v11.5H7V4.5Z"
                              stroke="currentColor" stroke-width="1.7"
                              stroke-linejoin="round"/>
                        <path d="M16 4.8V8h3.2M4 8h2M4 12h2M4 16h2M10 12h6M10 15.5h6"
                              stroke="currentColor" stroke-width="1.7"
                              stroke-linecap="round"/>
                    </svg>
                </span>

                {{-- Brand Name --}}
                <span class="gc-brand">Note<span>App</span></span>
            </a>
        </div>


        {{-- Ô tìm kiếm: do trang ghi chú (TV2) cung cấp --}}
        @yield('topbar-search')

        <div class="topbar-actions">

            {{-- Nút đổi kiểu hiển thị lưới/danh sách: do trang ghi chú (TV2) cung cấp --}}
            @yield('topbar-tools')


            {{-- Change Theme --}}
            <button id="themeToggle" class="icon-button theme-toggle" type="button" aria-label="Change to light theme" title="Toggle theme">
                
                <svg class="sun-icon" xmlns="http://www.w3.org/2000/svg" fill="none" width="20" height="20" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-6">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" />
                </svg>

                <svg class="moon-icon d-none" xmlns="http://www.w3.org/2000/svg" fill="none" width="20" height="20" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="size-6">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" />
                </svg>


            </button>

            {{-- Username and Avatar --}}
            @unless (View::hasSection('hide-topbar-user'))
            <div class="dropdown">
                <button class="profile-button dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="User Profile">
                    
                    <div class="profile-avatar-wrapper">
                        <span 
                            class="{{ $user->avatar ? 'd-none' : '' }} profile-avatar profile-avatar-fallback
                                    rounded-circle d-flex align-items-center justify-content-center fw-bold"
                            style="background: #c8ff19; color: #080a0e;">
                            
                            {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                        </span>

                        <img
                            src="{{ $user->avatar
                                ? asset('storage/' . $user->avatar)
                                : '' }}"
                            alt="User avatar"
                            class="profile-avatar"
                            style="{{ $user->avatar ? '' : 'display:none' }}"
                        >
                    </div>
                    
                    {{-- <span class="rounded-circle d-flex align-items-center justify-content-center fw-bold"
                        style="width: 30px; height: 30px; background: #c8ff19; color: #080a0e;">
                        {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                    </span> --}}

                    <span class="username">
                        {{ auth()->user()->name }}
                    </span>
                </button>

                <ul class="dropdown-menu dropdown-menu-end profile-menu">
                    {{-- Email --}}
                    <li>
                        <span class="dropdown-item" style="color:#999999">
                            {{ auth()->user()->email }}
                        </span>
                    </li>
                    
                    {{-- User Profile --}}
                    <li>
                        <a class="dropdown-item" href="{{ route('profile.edit') }}">
                            
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17.982 18.725A7.488 7.488 0 0 0 12 15.75a7.488 7.488 0 0 0-5.982 2.975m11.963 0a9 9 0 1 0-11.963 0m11.963 0A8.966 8.966 0 0 1 12 21a8.966 8.966 0 0 1-5.982-2.275M15 9.75a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                            </svg>

                            Profile
                        </a>
                    </li>


                    <li>
                        <a class="dropdown-item" href="{{ route('preferences.edit') }}">
                            
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" width="20" height="20" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                            </svg>

                            Settings
                        </a>
                    </li>

                    <li><hr class="dropdown-divider"></li>

                    {{-- Sign Out --}}
                    <li>
                        <form action="{{ route('logout') }}" method="POST">
                            @csrf
                            <button type="submit" class="dropdown-item">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9" />
                                </svg>
    
                                Sign out
                            </button>
                        </form>
                    </li>

                </ul>

            </div>
            @endunless
        </div>
    </nav>

    {{-- Thông báo tài khoản chưa kích hoạt (chỉ hiện khi chưa xác thực email) --}}
    @unless ($user->hasVerifiedEmail())
        <div class="verification-alert" role="status" id="verificationAlert">
            <span class="alert-icon"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i></span>
            <span>
                <strong>Your email is not verified yet</strong>
                <span class="alert-detail"> — Check your inbox for the activation link to verify your account.</span>
            </span>
            <form class="verification-form" action="{{ route('verification.send') }}" method="POST">
                @csrf
                <button type="submit" class="alert-link submit" data-loading-text="Sending...">Resend email</button>
            </form>
        </div>
    @endunless

    {{-- Thông báo có note mới được chia sẻ --}}
    @if (($sidebar['unread_shares'] ?? 0) > 0)
        <div class="verification-alert share-alert" role="status">
            <span class="alert-icon"><i class="bi bi-people-fill" aria-hidden="true"></i></span>
            <span>
                <strong>{{ $sidebar['unread_shares'] }} new {{ \Illuminate\Support\Str::plural('note', $sidebar['unread_shares']) }} shared with you</strong>
            </span>
            <a class="alert-link" href="{{ route('shared.index') }}">View now</a>
        </div>
    @endif

    {{-- Lỗi gửi lại mail kích hoạt (SMTP lỗi hoặc bị giới hạn tần suất) --}}
    @if ($errors->has('email'))
        <div class="verification-alert flash-alert flash-alert-error" role="alert" data-auto-dismiss="5000">
            <span class="alert-icon"><i class="bi bi-x-lg" aria-hidden="true"></i></span>
            <span>{{ $errors->first('email') }}</span>
        </div>
    @endif

    @if (session('success'))
        <div class="verification-alert flash-alert" role="status" data-auto-dismiss="5000">
            <span class="alert-icon"><i class="bi bi-check-lg" aria-hidden="true"></i></span>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    <div class="workspace">
        @include('partials.sidebar')

        @yield('content')
    </div>

    @stack('modals')
    @include('labels.modal')

    @stack('scripts')
</body>
</html>
