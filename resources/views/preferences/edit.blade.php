@extends('layouts.notes')

@section('title', 'Preferences')

@section('content')
<main class="main-content">
    <section class="notes-section" aria-labelledby="prefHeading">
        <div class="section-toolbar">
            <div>
                <p class="eyebrow section-eyebrow">PERSONAL SETTINGS</p>
                <h2 id="prefHeading">Preferences<span class="section-period">.</span></h2>
            </div>
        </div>

        <form class="pref-form" id="prefsForm" action="{{ route('preferences.update') }}" method="POST">
            @csrf
            @method('PUT')

            @if ($errors->any())
                <div class="label-error" role="alert" data-auto-dismiss="5000">{{ $errors->first() }}</div>
            @endif

            <fieldset class="pref-group">
                <legend>Theme</legend>
                <div class="pref-options">
                    @foreach (['light' => ['Light', 'bi-sun'], 'dark' => ['Dark', 'bi-moon-stars']] as $key => [$text, $icon])
                        <label class="pref-option">
                            <input type="radio" name="theme" value="{{ $key }}" @checked(old('theme', $values['theme']) === $key)>
                            <span><i class="bi {{ $icon }}"></i> {{ $text }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset class="pref-group">
                <legend>Note font size</legend>
                <div class="pref-options">
                    @foreach ($fontSizes as $key => $text)
                        <label class="pref-option">
                            <input type="radio" name="font_size" value="{{ $key }}" @checked(old('font_size', $values['font_size']) === $key)>
                            <span>{{ $text }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset class="pref-group">
                <legend>Note color</legend>
                <div class="pref-options">
                    @foreach ($colors as $key => $text)
                        <label class="pref-option pref-color">
                            <input type="radio" name="note_color" value="{{ $key }}" @checked(old('note_color', $values['note_color']) === $key)>
                            <span><i class="pref-swatch" data-swatch="{{ $key }}"></i> {{ $text }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="pref-preview" aria-label="Preview">
                <p class="sidebar-caption">PREVIEW</p>
                <article class="note-card">
                    <div class="note-card-content">
                        <div class="note-copy">
                            <h3 class="note-title">Sample note</h3>
                            <p class="note-excerpt">This is how your notes will look with the selected font size and color.</p>
                        </div>
                    </div>
                </article>
            </div>

            <div class="pref-actions">
                <button class="button-primary" type="submit">Save preferences</button>
            </div>
        </form>
    </section>
</main>
@endsection
