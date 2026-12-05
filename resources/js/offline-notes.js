const DATABASE_NAME = 'note-app-offline';
const DATABASE_VERSION = 1;
const NOTES_STORE = 'notes';
const IMAGES_STORE = 'images';

function openDatabase() {
    return new Promise(function (resolve, reject) {
        const request = indexedDB.open(DATABASE_NAME, DATABASE_VERSION);
        request.onupgradeneeded = function () {
            const database = request.result;
            const notes = database.createObjectStore(NOTES_STORE, { keyPath: 'localId' });
            notes.createIndex('userId', 'userId', { unique: false });
            const images = database.createObjectStore(IMAGES_STORE, { keyPath: 'id' });
            images.createIndex('userId', 'userId', { unique: false });
            images.createIndex('localId', 'localId', { unique: false });
        };
        request.onsuccess = function () {
            resolve(request.result);
        };
        request.onerror = function () {
            reject(request.error || new Error('Unable to open the offline notes database.'));
        };
    });
}

function transact(storeName, mode, action) {
    return openDatabase().then(function (database) {
        return new Promise(function (resolve, reject) {
            const transaction = database.transaction(storeName, mode);
            const store = transaction.objectStore(storeName);
            let result;
            try {
                result = action(store);
            } catch (error) {
                database.close();
                reject(error);
                return;
            }
            transaction.oncomplete = function () {
                database.close();
                resolve(result);
            };
            transaction.onerror = transaction.onabort = function () {
                const error = transaction.error || new Error('Unable to save offline data.');
                database.close();
                reject(error);
            };
        });
    });
}

function requestResult(request) {
    return new Promise(function (resolve, reject) {
        request.onsuccess = function () {
            resolve(request.result);
        };
        request.onerror = function () {
            reject(request.error || new Error('Unable to read offline data.'));
        };
    });
}

function uniqueId() {
    if (crypto.randomUUID) {
        return crypto.randomUUID();
    }
    return Array.from(crypto.getRandomValues(new Uint8Array(16)))
        .map(function (value) {
            return value.toString(16).padStart(2, '0');
        })
        .join('');
}

export function localNoteId(serverId) {
    return 'note-' + String(serverId);
}

export function newLocalNoteId() {
    return 'local-' + uniqueId();
}

export async function listOfflineNotes(userId) {
    const database = await openDatabase();
    try {
        const transaction = database.transaction(NOTES_STORE, 'readonly');
        const notes = await requestResult(transaction.objectStore(NOTES_STORE).index('userId').getAll(String(userId)));
        return notes.sort(function (a, b) {
            return String(b.updatedAt || '').localeCompare(String(a.updatedAt || ''));
        });
    } finally {
        database.close();
    }
}

export async function listPendingOfflineNotes(userId) {
    const notes = await listOfflineNotes(userId);
    const pending = [];
    for (const note of notes) {
        const images = await listOfflineImages(note.localId);
        if (note.pendingSync || note.pendingDelete || note.pendingPinSync
            || images.some(function (image) { return image.pending; })) {
            pending.push(note);
        }
    }
    return pending;
}

export async function listOfflineImages(localId) {
    const database = await openDatabase();
    try {
        const transaction = database.transaction(IMAGES_STORE, 'readonly');
        return await requestResult(transaction.objectStore(IMAGES_STORE).index('localId').getAll(localId));
    } finally {
        database.close();
    }
}

export async function saveOfflineNote(userId, localId, values) {
    const database = await openDatabase();
    let current;
    try {
        current = await requestResult(database.transaction(NOTES_STORE, 'readonly')
            .objectStore(NOTES_STORE).get(localId));
    } finally {
        database.close();
    }
    const note = {
        ...current,
        localId,
        userId: String(userId),
        serverId: values.serverId === undefined ? (current?.serverId || null) : values.serverId,
        title: String(values.title || ''),
        content: String(values.content || ''),
        isPinned: values.isPinned === undefined ? Boolean(current?.isPinned) : Boolean(values.isPinned),
        serverPinned: values.serverPinned === undefined
            ? Boolean(current?.serverPinned ?? current?.isPinned)
            : Boolean(values.serverPinned),
        updatedAt: new Date().toISOString(),
        pendingSync: true
    };

    await transact(NOTES_STORE, 'readwrite', function (store) {
        store.put(note);
    });
    return note;
}

export async function cacheSyncedNote(userId, serverNote) {
    const notes = await listOfflineNotes(userId);
    const existing = notes.find(function (note) {
        return String(note.serverId) === String(serverNote.id);
    });
    const localId = existing?.localId || localNoteId(serverNote.id);
    await transact(NOTES_STORE, 'readwrite', function (store) {
        store.put({
            ...existing,
            localId,
            userId: String(userId),
            serverId: String(serverNote.id),
            title: serverNote.title || '',
            content: serverNote.content || '',
            updatedAt: serverNote.updated_at || new Date().toISOString(),
            isPinned: Boolean(serverNote.is_pinned),
            serverPinned: Boolean(serverNote.is_pinned),
            pendingSync: false,
            pendingDelete: false,
            pendingPinSync: false
        });
    });
}

export async function queueOfflineImages(userId, localId, files) {
    const current = await listOfflineImages(localId);
    if (current.length + files.length > 10) {
        throw new Error('Each note can have up to 10 images.');
    }
    await transact(IMAGES_STORE, 'readwrite', function (store) {
        files.forEach(function (file) {
            store.put({
                id: localId + ':pending:' + uniqueId(),
                localId,
                userId: String(userId),
                name: file.name,
                type: file.type,
                blob: file,
                pending: true
            });
        });
    });
}

export async function removeOfflineImage(imageId) {
    await transact(IMAGES_STORE, 'readwrite', function (store) {
        store.delete(imageId);
    });
}

export async function removeOfflineNote(userId, localId) {
    const notes = await listOfflineNotes(userId);
    const serverId = String(localId).startsWith('note-') ? String(localId).slice(5) : null;
    const note = notes.find(function (item) {
        return item.localId === localId || (serverId && String(item.serverId) === serverId);
    });
    if (!note) {
        return;
    }

    await transact(NOTES_STORE, 'readwrite', function (store) {
        store.delete(note.localId);
    });
    const images = await listOfflineImages(note.localId);
    await transact(IMAGES_STORE, 'readwrite', function (store) {
        images.filter(function (image) {
            return image.userId === String(userId);
        }).forEach(function (image) {
            store.delete(image.id);
        });
    });
}

export async function queueOfflineNoteDelete(userId, localId) {
    const notes = await listOfflineNotes(userId);
    const note = notes.find(function (item) {
        return item.localId === localId;
    });
    if (!note) {
        return;
    }
    if (!note.serverId) {
        await removeOfflineNote(userId, localId);
        return;
    }

    note.pendingDelete = true;
    note.pendingSync = false;
    note.pendingPinSync = false;
    await transact(NOTES_STORE, 'readwrite', function (store) {
        store.put(note);
    });
}

export async function setOfflineNotePinned(userId, localId, isPinned) {
    const notes = await listOfflineNotes(userId);
    const note = notes.find(function (item) {
        return item.localId === localId;
    });
    if (!note) {
        throw new Error('Unable to find the offline note to pin.');
    }

    note.isPinned = Boolean(isPinned);
    note.pendingPinSync = note.isPinned !== Boolean(note.serverPinned);
    note.updatedAt = new Date().toISOString();
    await transact(NOTES_STORE, 'readwrite', function (store) {
        store.put(note);
    });
}

export async function cacheServerNotes(userId, notes) {
    const remoteIds = new Set(notes.map(function (note) {
        return String(note.id);
    }));
    const existingNotes = await listOfflineNotes(userId);

    for (const note of notes) {
        const existing = existingNotes.find(function (item) {
            return String(item.serverId) === String(note.id);
        });
        const localId = existing?.localId || localNoteId(note.id);
        const current = existing;
        if (current?.pendingSync || current?.pendingDelete || current?.pendingPinSync) {
            continue;
        }

        const localImages = await listOfflineImages(localId);
        const imageRecords = await Promise.all((note.images || []).map(async function (image) {
            let blob = localImages.find(function (item) {
                return String(item.serverImageId) === String(image.id);
            })?.blob;
            if (!blob) {
                const response = await fetch(image.url, { credentials: 'same-origin' });
                if (!response.ok) {
                    throw new Error('Unable to cache an attached image.');
                }
                blob = await response.blob();
            }
            return {
                id: localId + ':remote:' + String(image.id),
                localId,
                userId: String(userId),
                serverImageId: String(image.id),
                url: image.url,
                blob,
                pending: false
            };
        }));

        await transact(NOTES_STORE, 'readwrite', function (store) {
            store.put({
                localId,
                userId: String(userId),
                serverId: String(note.id),
                title: note.title || '',
                content: note.content || '',
                updatedAt: note.updated_at || new Date().toISOString(),
                isPinned: Boolean(note.is_pinned),
                serverPinned: Boolean(note.is_pinned),
                pendingSync: false
            });
        });

        const keepIds = new Set(imageRecords.map(function (image) { return image.id; }));
        await transact(IMAGES_STORE, 'readwrite', function (store) {
            localImages.forEach(function (image) {
                if (!image.pending && !keepIds.has(image.id)) {
                    store.delete(image.id);
                }
            });
            imageRecords.forEach(function (image) {
                store.put(image);
            });
        });
    }

    const localNotes = await listOfflineNotes(userId);
    for (const note of localNotes) {
        if (note.serverId && !remoteIds.has(String(note.serverId)) && !note.pendingSync) {
            const images = await listOfflineImages(note.localId);
            if (!images.some(function (image) { return image.pending; })) {
                await removeOfflineNote(userId, note.localId);
            }
        }
    }
}

function csrfHeaders() {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    const xsrfToken = document.cookie.split('; ').find(function (cookie) {
        return cookie.startsWith('XSRF-TOKEN=');
    })?.slice('XSRF-TOKEN='.length);

    return {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
        ...(xsrfToken ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrfToken) } : {})
    };
}

function appendOfflineImages(formData, images) {
    images.forEach(function (image) {
        const ext = (image.type || '').split('/')[1] || 'png';
        const fallbackName = 'offline-image.' + (ext === 'jpeg' ? 'jpg' : ext);
        formData.append('images[]', image.blob, image.name || fallbackName);
    });
}

async function sendJson(url, method, payload) {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            ...csrfHeaders(),
            'Content-Type': 'application/json'
        },
        body: JSON.stringify(payload)
    });
    const body = await response.json().catch(function () { return {}; });
    if (!response.ok) {
        const error = new Error(body.message || 'Unable to sync this note.');
        error.status = response.status;
        throw error;
    }
    return body;
}

async function sendNoteForm(url, note, images) {
    const formData = new FormData();
    formData.append('title', note.title || '');
    formData.append('content', note.content || '');
    appendOfflineImages(formData, images);

    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: csrfHeaders(),
        body: formData
    });
    const body = await response.json().catch(function () { return {}; });
    if (!response.ok) {
        const error = new Error(body.message || 'Unable to sync this note.');
        error.status = response.status;
        throw error;
    }
    return body;
}

async function sendImages(url, images) {
    const formData = new FormData();
    appendOfflineImages(formData, images);

    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: csrfHeaders(),
        body: formData
    });
    const body = await response.json().catch(function () { return {}; });
    if (!response.ok) {
        const error = new Error(body.message || 'Unable to sync attached images.');
        error.status = response.status;
        throw error;
    }
    return body;
}

async function markImagesSynced(localId, pendingImages, savedImages) {
    if (!Array.isArray(savedImages) || savedImages.length !== pendingImages.length) {
        throw new Error('The server did not confirm every attached image. They remain saved on this device.');
    }
    const byId = new Map(savedImages.map(function (image, index) {
        return [pendingImages[index].id, image];
    }));
    await transact(IMAGES_STORE, 'readwrite', function (store) {
        pendingImages.forEach(function (image) {
            const savedImage = byId.get(image.id);
            store.delete(image.id);
            store.put({
                ...image,
                id: localId + ':remote:' + String(savedImage.id),
                serverImageId: String(savedImage.id),
                url: savedImage.url,
                pending: false
            });
        });
    });
}

export async function syncOfflineNotes(userId) {
    const result = { syncedNotes: 0, syncedImages: 0, errors: [] };
    const storeUrl = document.querySelector('meta[name="note-store-url"]')?.content;
    const updateTemplate = document.querySelector('meta[name="note-update-url-template"]')?.content;
    const deleteTemplate = document.querySelector('meta[name="note-delete-url-template"]')?.content;
    const pinTemplate = document.querySelector('meta[name="note-pin-url-template"]')?.content;
    const imageTemplate = document.querySelector('meta[name="note-images-store-url-template"]')?.content;
    const notes = await listOfflineNotes(userId);

    for (const note of notes) {
        const images = await listOfflineImages(note.localId);
        if (!note.pendingSync && !note.pendingDelete && !note.pendingPinSync
            && !images.some(function (image) { return image.pending; })) {
            continue;
        }

        try {
            if (note.pendingDelete) {
                if (note.serverId) {
                    await sendJson(deleteTemplate.replace('__NOTE_ID__', encodeURIComponent(note.serverId)), 'DELETE', {});
                    result.syncedNotes += 1;
                }
                await removeOfflineNote(userId, note.localId);
                continue;
            }

            let pendingImages = images.filter(function (image) { return image.pending; });
            let noteSynced = false;
            const hasEmptyText = !String(note.title || '').trim() && !String(note.content || '').trim();

            if (note.serverId && note.pendingSync && hasEmptyText && pendingImages.length > 0) {
                const savedImages = await sendImages(
                    imageTemplate.replace('__NOTE_ID__', encodeURIComponent(note.serverId)),
                    pendingImages
                );
                await markImagesSynced(note.localId, pendingImages, savedImages.images);
                result.syncedImages += pendingImages.length;
                pendingImages = [];
            }

            if (note.pendingSync) {
                const createWithImages = !note.serverId && pendingImages.length > 0;
                const saved = note.serverId
                    ? await sendJson(updateTemplate.replace('__NOTE_ID__', encodeURIComponent(note.serverId)), 'PUT', {
                        title: note.title,
                        content: note.content
                    })
                    : (createWithImages
                        ? await sendNoteForm(storeUrl, note, pendingImages)
                        : await sendJson(storeUrl, 'POST', {
                            title: note.title,
                            content: note.content
                        }));
                note.serverId = String(saved.note.id);
                note.updatedAt = saved.note.updated_at || new Date().toISOString();
                note.pendingSync = false;
                note.serverPinned = Boolean(saved.note.is_pinned);
                await transact(NOTES_STORE, 'readwrite', function (store) {
                    store.put(note);
                });
                if (createWithImages) {
                    await markImagesSynced(note.localId, pendingImages, saved.note?.images);
                    result.syncedImages += pendingImages.length;
                    pendingImages = [];
                }
                result.syncedNotes += 1;
                noteSynced = true;
            }

            if (note.pendingPinSync) {
                if (note.isPinned !== Boolean(note.serverPinned)) {
                    await sendJson(pinTemplate.replace('__NOTE_ID__', encodeURIComponent(note.serverId)), 'POST', {});
                }
                note.serverPinned = Boolean(note.isPinned);
                note.pendingPinSync = false;
                await transact(NOTES_STORE, 'readwrite', function (store) {
                    store.put(note);
                });
                if (!noteSynced) {
                    result.syncedNotes += 1;
                }
            }

            if (pendingImages.length > 0) {
                const savedImages = await sendImages(
                    imageTemplate.replace('__NOTE_ID__', encodeURIComponent(note.serverId)),
                    pendingImages
                );
                await markImagesSynced(note.localId, pendingImages, savedImages.images);
                result.syncedImages += pendingImages.length;
            }
        } catch (error) {
            if (error.status === 423) {
                await removeOfflineNote(userId, note.localId);
            }
            result.errors.push({
                localId: note.localId,
                message: error.message || 'Unable to sync this note.'
            });
        }
    }
    return result;
}

export async function registerOfflineWorker() {
    if (!('serviceWorker' in navigator)) {
        return;
    }
    await navigator.serviceWorker.register('/sw.js', { scope: '/' });
}
