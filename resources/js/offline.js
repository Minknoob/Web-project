import {
    cacheServerNotes,
    listOfflineImages,
    listOfflineNotes,
    newLocalNoteId,
    queueOfflineImages,
    removeOfflineImage,
    saveOfflineNote,
    syncOfflineNotes
} from './offline-notes';
import { isServerConnected, monitorServerConnection } from './core/server-health';

const userId = window.localStorage.getItem('noteapp-offline-user-id');
const $status = document.getElementById('offlineStatus');
const $list = document.getElementById('noteList');
const $editor = document.getElementById('noteEditor');
const $title = document.getElementById('noteTitle');
const $content = document.getElementById('noteContent');
const $fileInput = document.getElementById('noteImages');
const $imageList = document.getElementById('imageList');
const $filter = document.getElementById('noteFilter');
let editingNote = null;
let selectedFiles = [];
let listObjectUrls = [];
let editorObjectUrls = [];
let isSyncing = false;

function revokeObjectUrls(urls) {
    urls.forEach(function (url) {
        URL.revokeObjectURL(url);
    });
    urls.length = 0;
}

function statusMessage(message) {
    $status.textContent = message;
}

function makeImage(blob, className, urls) {
    const image = document.createElement('img');
    const url = URL.createObjectURL(blob);
    urls.push(url);
    image.src = url;
    image.alt = 'Attached note image';
    image.className = className;
    return image;
}

async function renderNotes() {
    revokeObjectUrls(listObjectUrls);
    const notes = await listOfflineNotes(userId);
    const query = $filter.value.trim().toLocaleLowerCase();
    $list.replaceChildren();

    for (const note of notes) {
        if (query && !(note.title + ' ' + note.content).toLocaleLowerCase().includes(query)) {
            continue;
        }
        const row = document.createElement('article');
        row.className = 'note-row';
        const copy = document.createElement('div');
        copy.className = 'note-copy';
        const title = document.createElement('h2');
        title.textContent = note.title || '';
        const content = document.createElement('p');
        content.textContent = note.content || '';
        copy.append(title, content);
        const images = await listOfflineImages(note.localId);
        if (images.length > 0) {
            copy.append(makeImage(images[0].blob, '', listObjectUrls));
        }
        const edit = document.createElement('button');
        edit.type = 'button';
        edit.textContent = 'Edit';
        edit.addEventListener('click', function () {
            openEditor(note);
        });
        const state = document.createElement('span');
        state.className = 'muted';
        state.textContent = note.pendingSync || images.some(function (image) { return image.pending; })
            ? 'Waiting to sync'
            : 'Saved on this device';
        row.append(copy, state, edit);
        $list.append(row);
    }

    if ($list.children.length === 0) {
        const empty = document.createElement('p');
        empty.className = 'muted';
        empty.textContent = query ? 'No matching offline notes.' : 'No notes are saved on this device yet.';
        $list.append(empty);
    }
}

async function showEditorImages() {
    revokeObjectUrls(editorObjectUrls);
    $imageList.replaceChildren();
    const images = editingNote ? await listOfflineImages(editingNote.localId) : [];
    images.forEach(function (image) {
        const wrapper = document.createElement('div');
        wrapper.append(makeImage(image.blob, 'editor-image', editorObjectUrls));
        if (image.pending) {
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.textContent = 'Remove';
            remove.addEventListener('click', async function () {
                await removeOfflineImage(image.id);
                await showEditorImages();
            });
            wrapper.append(remove);
        }
        $imageList.append(wrapper);
    });
    selectedFiles.forEach(function (file) {
        const wrapper = document.createElement('div');
        wrapper.append(makeImage(file, 'editor-image', editorObjectUrls));
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.textContent = 'Remove';
        remove.addEventListener('click', async function () {
            selectedFiles = selectedFiles.filter(function (candidate) {
                return candidate !== file;
            });
            await showEditorImages();
        });
        wrapper.append(remove);
        $imageList.append(wrapper);
    });
}

async function openEditor(note) {
    editingNote = note || null;
    selectedFiles = [];
    $fileInput.value = '';
    $title.value = note?.title || '';
    $content.value = note?.content || '';
    $editor.hidden = false;
    await showEditorImages();
    $title.focus();
}

async function refreshServerCache() {
    const response = await fetch(document.querySelector('meta[name="note-offline-url"]').content, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' }
    });
    if (!response.ok) {
        throw new Error('Unable to refresh the offline notes cache.');
    }
    const data = await response.json();
    await cacheServerNotes(userId, data.notes || []);
}

async function syncNow() {
    if (!isServerConnected() || isSyncing || !userId) {
        statusMessage(isServerConnected()
            ? 'Offline account information is unavailable.'
            : 'Server unavailable — changes will sync when the connection is restored.');
        return;
    }

    isSyncing = true;
    statusMessage('Syncing notes and images…');
    try {
        const result = await syncOfflineNotes(userId);
        await refreshServerCache();
        await renderNotes();
        if (result.errors.length > 0) {
            statusMessage(result.errors[0].message + ' Pending changes are kept on this device.');
        } else if (result.syncedNotes || result.syncedImages) {
            statusMessage('Synced ' + result.syncedNotes + ' note(s) and ' + result.syncedImages + ' image(s).');
        } else {
            statusMessage('Everything is up to date.');
        }
    } catch (error) {
        if (!isServerConnected() || error instanceof TypeError || !error.response) {
            statusMessage('Server unavailable — saved notes are available; changes will sync when the connection is restored.');
        } else {
            console.error('Unable to sync offline notes.', error);
            statusMessage(error.message || 'Unable to sync. Changes remain on this device.');
        }
    } finally {
        isSyncing = false;
    }
}

document.getElementById('newNote').addEventListener('click', function () {
    openEditor(null);
});

document.getElementById('cancelEdit').addEventListener('click', function () {
    $editor.hidden = true;
    editingNote = null;
    selectedFiles = [];
    revokeObjectUrls(editorObjectUrls);
});

document.getElementById('syncNotes').addEventListener('click', syncNow);
$filter.addEventListener('input', renderNotes);

$fileInput.addEventListener('change', async function () {
    const files = Array.from($fileInput.files || []);
    const currentImages = editingNote ? await listOfflineImages(editingNote.localId) : [];
    const invalid = files.find(function (file) {
        return !['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024;
    });
    if (invalid) {
        statusMessage('Choose JPG, PNG, or WebP images no larger than 5 MB each.');
        $fileInput.value = '';
        return;
    }
    if (currentImages.length + selectedFiles.length + files.length > 10) {
        statusMessage('Each note can have up to 10 images.');
        $fileInput.value = '';
        return;
    }
    selectedFiles = selectedFiles.concat(files);
    $fileInput.value = '';
    await showEditorImages();
});

$editor.addEventListener('submit', async function (event) {
    event.preventDefault();
    const title = $title.value.trim();
    const content = $content.value.trim();
    if (!title && !content) {
        statusMessage('Please enter a title or note content.');
        return;
    }

    try {
        const localId = editingNote?.localId || newLocalNoteId();
        const serverId = editingNote?.serverId || null;
        await saveOfflineNote(userId, localId, { serverId, title, content });
        await queueOfflineImages(userId, localId, selectedFiles);
        $editor.hidden = true;
        editingNote = null;
        selectedFiles = [];
        revokeObjectUrls(editorObjectUrls);
        await renderNotes();
        statusMessage('Saved on this device. Changes will sync when you reconnect.');
        if (isServerConnected()) {
            syncNow();
        }
    } catch (error) {
        console.error('Unable to save an offline note.', error);
        statusMessage(error.message || 'Unable to save this note on the device.');
    }
});

monitorServerConnection(function (connected) {
    if (connected) {
        syncNow();
    } else {
        statusMessage('Server unavailable — saved notes remain on this device.');
    }
});

if (!userId) {
    statusMessage('Open NoteApp while signed in and connected to the server once to prepare offline access.');
    document.getElementById('newNote').disabled = true;
    document.getElementById('syncNotes').disabled = true;
} else {
    renderNotes()
        .then(function () {
            if (isServerConnected()) {
                return syncNow();
            }
            statusMessage('Server unavailable — saved notes are available on this device.');
        })
        .catch(function (error) {
            console.error('Unable to load offline notes.', error);
            statusMessage(error.message || 'Unable to load notes stored on this device.');
        });
}
