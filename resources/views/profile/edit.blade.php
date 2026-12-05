@extends('layouts.notes')

@section('title', 'Profile')
@section('hide-topbar-user', true)

@push('head')
    @vite(['resources/sass/edit.scss', 'resources/js/edit.js'])
@endpush

@section('content')
    @php($user = Auth::user())

    <main class="main-content">
        <section class="notes-section profile-page" aria-labelledby="profileHeading">
            <div class="section-toolbar">
                <div>
                    <p class="eyebrow section-eyebrow">PERSONAL SETTINGS</p>
                    <h2 id="profileHeading">Profile<span class="section-period">.</span></h2>
                </div>
            </div>

            <div class="profile-container">
                @if (session('success'))
                    <div class="share-success profile-message" role="status" data-auto-dismiss="5000">
                        {{ session('success') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="label-error profile-message" role="alert" data-auto-dismiss="5000">
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <section class="profile-avatar-section" aria-label="Profile photo">
                    <div class="profile-avatar-wrapper">
                        <span
                            id="avatarFallback"
                            class="{{ $user->avatar ? 'd-none' : '' }} profile-avatar profile-avatar-fallback"
                        >
                            {{ strtoupper(substr($user->name, 0, 1)) }}
                        </span>

                        <img
                            id="avatarPreview"
                            src="{{ $user->avatar ? asset('storage/' . $user->avatar) : '' }}"
                            alt="User avatar"
                            class="profile-avatar"
                            style="{{ $user->avatar ? '' : 'display:none' }}"
                        >

                        <button
                            type="button"
                            class="profile-avatar-edit"
                            aria-label="Change avatar"
                            title="Change avatar"
                            onclick="document.getElementById('avatarInput').click()"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg"
                                width="20" height="20"
                                viewBox="0 0 24 24"
                                fill="none" stroke="currentColor"
                                stroke-width="1.8"
                                stroke-linecap="round"
                                stroke-linejoin="round">
                                <path d="M14 5H10L8 8H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-9a2 2 0 0 0-2-2h-4l-2-3Z"/>
                                <circle cx="12" cy="14" r="3"/>
                            </svg>
                        </button>

                        <form
                            id="avatarForm"
                            action="{{ route('profile.avatar.update') }}"
                            method="POST"
                            enctype="multipart/form-data"
                        >
                            @csrf
                            <input
                                type="file"
                                name="avatar"
                                id="avatarInput"
                                accept="image/png,image/jpeg,image/webp"
                                hidden
                            >
                        </form>
                    </div>

                    <div class="profile-avatar-details">
                        <h3>{{ $user->name }}</h3>
                        <p>{{ $user->email }}</p>

                        @if ($user->avatar)
                            <form
                                action="{{ route('profile.avatar.destroy') }}"
                                method="POST"
                                onsubmit="return confirm('Remove your current avatar?')"
                            >
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="button-secondary profile-remove-avatar">
                                    Remove avatar
                                </button>
                            </form>
                        @endif
                    </div>
                </section>

                <section class="profile-info-card" aria-labelledby="profileInfoHeading">
                    <div class="profile-info-header">
                        <h3 id="profileInfoHeading">Account information</h3>
                        <p>Manage your personal information and account security.</p>
                    </div>

                    <div class="profile-field">
                        <label class="profile-label" for="nameDisplayValue">Username</label>

                        <div class="profile-display" id="nameDisplay">
                            <input
                                type="text"
                                id="nameDisplayValue"
                                class="form-control profile-input"
                                value="{{ $user->name }}"
                                readonly
                            >
                            <button
                                type="button"
                                class="profile-edit-btn"
                                data-toggle-profile-edit="name"
                                aria-label="Edit username"
                                title="Edit username"
                            >
                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                                    fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                    stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="m16.862 4.487 1.687-1.688a2.121 2.121 0 0 1 3 3l-1.688 1.688m-3-3L7.5 13.849a4 4 0 0 0-1 1.697L5.5 19.5l3.954-1a4 4 0 0 0 1.697-1l9.71-9.71m-3-3 3 3"/>
                                </svg>
                            </button>
                        </div>

                        <form
                            action="{{ route('profile.update') }}"
                            method="POST"
                            class="profile-edit-form d-none"
                            id="nameForm"
                        >
                            @csrf
                            @method('PUT')
                            <input
                                type="text"
                                id="nameInput"
                                name="name"
                                class="form-control profile-input"
                                value="{{ $user->name }}"
                                required
                            >
                            <div class="profile-actions">
                                <button type="submit" class="button-primary">Save</button>
                                <button type="button" class="button-secondary" data-toggle-profile-edit="name">
                                    Cancel
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="profile-field">
                        <label class="profile-label" for="emailDisplayValue">Email Address</label>

                        <div class="profile-display" id="emailDisplay">
                            <input
                                type="email"
                                id="emailDisplayValue"
                                class="form-control profile-input"
                                value="{{ $user->email }}"
                                readonly
                            >
                            <button
                                type="button"
                                class="profile-edit-btn"
                                data-toggle-profile-edit="email"
                                aria-label="Edit email"
                                title="Edit email"
                            >
                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                                    fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                    stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="m16.862 4.487 1.687-1.688a2.121 2.121 0 0 1 3 3l-1.688 1.688m-3-3L7.5 13.849a4 4 0 0 0-1 1.697L5.5 19.5l3.954-1a4 4 0 0 0 1.697-1l9.71-9.71m-3-3 3 3"/>
                                </svg>
                            </button>
                        </div>

                        <form
                            action="{{ route('profile.update') }}"
                            method="POST"
                            class="profile-edit-form d-none"
                            id="emailForm"
                        >
                            @csrf
                            @method('PUT')
                            <input
                                type="email"
                                id="emailInput"
                                name="email"
                                class="form-control profile-input"
                                value="{{ $user->email }}"
                                required
                            >
                            <div class="profile-actions">
                                <button type="submit" class="button-primary">Save</button>
                                <button type="button" class="button-secondary" data-toggle-profile-edit="email">
                                    Cancel
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="profile-field">
                        <label class="profile-label" for="passwordDisplayValue">Password</label>

                        <div class="profile-display">
                            <input
                                type="password"
                                id="passwordDisplayValue"
                                class="form-control profile-input"
                                value="••••••••••••"
                                readonly
                            >
                            <a
                                class="profile-edit-btn"
                                href="{{ route('password.request') }}"
                                aria-label="Reset password"
                                title="Reset password"
                            >
                                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20"
                                    fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                    stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                        d="m16.862 4.487 1.687-1.688a2.121 2.121 0 0 1 3 3l-1.688 1.688m-3-3L7.5 13.849a4 4 0 0 0-1 1.697L5.5 19.5l3.954-1a4 4 0 0 0 1.697-1l9.71-9.71m-3-3 3 3"/>
                                </svg>
                            </a>
                        </div>
                    </div>
                </section>
            </div>
        </section>
    </main>
@endsection
