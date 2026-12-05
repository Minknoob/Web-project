<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#080a0e">
    <meta name="note-store-url" content="{{ route('notes.store') }}">
    <meta name="note-offline-url" content="{{ route('notes.offline') }}">
    <meta name="note-update-url-template" content="{{ route('notes.update', '__NOTE_ID__') }}">
    <meta name="note-delete-url-template" content="{{ route('notes.destroy', '__NOTE_ID__') }}">
    <meta name="note-pin-url-template" content="{{ route('notes.pin', '__NOTE_ID__') }}">
    <meta name="note-images-store-url-template" content="{{ route('notes.images.store', '__NOTE_ID__') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <title>Offline Notes — NoteApp</title>
    @vite('resources/js/offline.js')
    <style>
        :root {
            color-scheme: dark;
            font-family: system-ui, sans-serif;
            background: #080a0e;
            color: #f1f3f5;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0 auto;
            max-width: 760px;
            padding: 24px 16px 48px;
        }

        header,
        .note-row,
        .editor-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        header {
            margin-bottom: 20px;
        }

        h1 {
            margin: 0;
            font-size: 1.5rem;
        }

        a,
        button {
            color: #c8ff19;
        }

        a {
            text-decoration: none;
        }

        button,
        input,
        textarea {
            font: inherit;
        }

        button {
            cursor: pointer;
            border: 1px solid #343b46;
            border-radius: 8px;
            background: #171c24;
            padding: 9px 13px;
        }

        button:disabled {
            cursor: not-allowed;
            opacity: .6;
        }

        input,
        textarea {
            width: 100%;
            color: #f1f3f5;
            background: #0b0e13;
            border: 1px solid #343b46;
            border-radius: 8px;
            padding: 11px;
        }

        textarea {
            min-height: 180px;
            resize: vertical;
        }

        label {
            display: block;
            margin: 14px 0 6px;
            color: #9299a5;
        }

        .toolbar {
            display: flex;
            gap: 8px;
            margin-bottom: 12px;
        }

        .toolbar input {
            flex: 1;
        }

        .note-list {
            display: grid;
            gap: 10px;
        }

        .note-row {
            align-items: flex-start;
            border: 1px solid #292f39;
            border-radius: 10px;
            padding: 14px;
        }

        .note-row h2 {
            margin: 0 0 6px;
            font-size: 1rem;
        }

        .note-row p,
        .muted {
            color: #9299a5;
            white-space: pre-wrap;
            overflow-wrap: anywhere;
        }

        .note-row p {
            margin: 0;
            max-height: 5em;
            overflow: hidden;
        }

        .note-row img,
        .editor-image {
            width: 64px;
            height: 64px;
            object-fit: cover;
            border-radius: 6px;
        }

        .note-copy {
            min-width: 0;
            flex: 1;
        }

        .status {
            min-height: 1.5em;
            color: #c8ff19;
        }

        .editor {
            margin-top: 20px;
        }

        .image-list {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 8px;
        }

        [hidden] {
            display: none !important;
        }

        @media (max-width: 520px) {
            header {
                align-items: flex-start;
                flex-direction: column;
            }

            .note-row {
                flex-wrap: wrap;
            }
        }
    </style>
</head>

<body>
    <header>
        <div>
            <h1>Offline Notes</h1>
            <p class="muted">Changes and image uploads sync when you reconnect. Password-protected notes are not stored
                here.</p>
        </div>
        <a href="{{ route('home') }}">Back to NoteApp</a>
    </header>
    <p id="offlineStatus" class="status" role="status" aria-live="polite">Loading saved notes…</p>
    <div class="toolbar">
        <input id="noteFilter" type="search" placeholder="Search saved notes" aria-label="Search saved notes">
        <button id="syncNotes" type="button">Sync now</button>
        <button id="newNote" type="button">New note</button>
    </div>
    <section id="noteList" class="note-list" aria-label="Saved notes"></section>
    <form id="noteEditor" class="editor" hidden>
        <label for="noteTitle">Title</label>
        <input id="noteTitle" type="text" maxlength="255">
        <label for="noteContent">Content</label>
        <textarea id="noteContent"></textarea>
        <label for="noteImages">Attach images (JPG, PNG, WebP; up to 5 MB each)</label>
        <input id="noteImages" type="file" accept="image/jpeg,image/png,image/webp" multiple>
        <div id="imageList" class="image-list"></div>
        <div class="editor-actions">
            <button id="cancelEdit" type="button">Cancel</button>
            <button type="submit">Save on this device</button>
        </div>
    </form>
</body>

</html>