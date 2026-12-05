import './core/bootstrap';
import { isServerConnected, monitorServerConnection } from './core/server-health';
import {
    cacheServerNotes,
    cacheSyncedNote,
    listOfflineImages,
    listOfflineNotes,
    listPendingOfflineNotes,
    localNoteId,
    newLocalNoteId,
    queueOfflineNoteDelete,
    queueOfflineImages,
    registerOfflineWorker,
    removeOfflineNote,
    saveOfflineNote,
    setOfflineNotePinned,
    syncOfflineNotes
} from './offline-notes';

$(function () {
    const $results = $('#notesResults');
    const $search = $('#noteSearch');
    const $empty = $('#emptyState');
    const viewKey = 'noteapp-homecopy-view';
    const draftKey = 'noteapp-homecopy-draft';
    let activeFilter = 'all';
    let activeLabel = '';
    let newestFirst = true;
    let searchResultIds = null;
    let searchRequestId = 0;
    let cardToDelete = null;
    let searchTimer;
    let saveTimer;
    let editingNote = null;
    let autosaveTimer;
    let autosaveInProgress = false;
    let autosaveQueued = false;
    let autosavePromise = Promise.resolve();
    let createdNoteNeedsRefresh = false;
    let pendingImageFiles = [];
    let pendingImageUrls = [];
    const offlineImageUrls = new Map();
    let imageViewerTrigger = null;
    let lockCard = null;
    let lockMode = '';
    let pendingLockedAction = null;
    const offlineUserId = $('meta[name="offline-user-id"]').attr('content');
    let offlineSyncInProgress = false;
    let pendingOfflineCount = 0;
    let offlineStatusDetail = '';
    let offlineStatusTimer;

    function noteUrl(templateName, noteId, imageId) {
        let url = $('meta[name="' + templateName + '"]').attr('content')
            .replace('__NOTE_ID__', encodeURIComponent(noteId));
        if (imageId !== undefined) {
            url = url.replace('__IMAGE_ID__', encodeURIComponent(imageId));
        }
        return url;
    }

    function showOfflineStatus(message) {
        offlineStatusDetail = message || '';
        window.clearTimeout(offlineStatusTimer);
        renderOfflineStatus();
        if (offlineStatusDetail) {
            offlineStatusTimer = window.setTimeout(function () {
                offlineStatusDetail = '';
                renderOfflineStatus();
            }, 5000);
        }
    }

    function renderOfflineStatus() {
        const connected = isServerConnected();
        const status = connected
            ? (pendingOfflineCount
                ? `You are online · ${pendingOfflineCount} notes need syncing.`
                : 'You are online · All notes are synced.')
            : `You are offline · ${pendingOfflineCount} notes are waiting to sync.`;
        $('#offlineStatus').text(offlineStatusDetail ? status + ' ' + offlineStatusDetail : status);
        $('#offlineStatusBar').prop('hidden', connected && pendingOfflineCount === 0 && !offlineStatusDetail);
        $('#offlineStatusIcon')
            .toggleClass('bi-wifi', connected)
            .toggleClass('bi-wifi-off', !connected);
        $('body').toggleClass('is-offline', !connected);
        $('#syncOfflineNotes')
            .prop('hidden', !connected || pendingOfflineCount === 0)
            .prop('disabled', offlineSyncInProgress)
            .text(offlineSyncInProgress ? 'Syncing…' : `Sync ${pendingOfflineCount} notes`);
    }

    function findOfflineCard(note) {
        return $results.find('.note-card').filter(function () {
            const $card = $(this);
            return $card.attr('data-offline-local-id') === note.localId
                || (note.serverId && $card.attr('data-server-id') === String(note.serverId));
        }).first();
    }

    function createOfflineCard(note) {
        const $card = $('<article>', { class: 'note-card' });
        const $body = $('<div>', { class: 'note-card-content' });
        const $icons = $('<div>', { class: 'note-meta-icons note-badges', 'aria-label': 'Note status' });
        const $copy = $('<div>', { class: 'note-copy' });
        const $title = $('<h3>', { class: 'note-title' });
        const $excerpt = $('<p>', { class: 'note-excerpt' });
        const $footer = $('<div>', { class: 'note-footer' });
        const $labels = $('<div>', { class: 'note-labels' });
        const $updated = $('<span>', { class: 'note-updated' });
        const $sync = $('<span>', { class: 'note-sync-status', text: 'Not synced' });
        const $actions = $('<div>', { class: 'note-hover-actions' });

        $('<button>', {
            type: 'button',
            class: 'quick-action pin-note',
            'aria-label': 'Pin note',
            title: 'Pin'
        }).append($('<i>', { class: 'bi bi-pin-angle' })).appendTo($actions);
        $('<button>', {
            type: 'button',
            class: 'quick-action lock-note',
            'aria-label': 'Lock note',
            title: 'Lock note'
        }).append($('<i>', { class: 'bi bi-lock' })).appendTo($actions);
        $('<button>', {
            type: 'button',
            class: 'quick-action edit-note',
            'aria-label': 'Edit note',
            title: 'Edit'
        }).append($('<i>', { class: 'bi bi-pencil' })).appendTo($actions);
        $('<button>', {
            type: 'button',
            class: 'quick-action delete-note',
            'aria-label': 'Delete note',
            title: 'Delete'
        }).append($('<i>', { class: 'bi bi-trash3' })).appendTo($actions);

        $copy.append($title, $excerpt);
        $footer.append($labels, $updated, $sync);
        $body.append($icons, $copy, $footer, $actions);
        $card.append($body);
        $results.find('.note-group[data-group="other"] .note-grid').append($card);
        return $card;
    }

    async function applyOfflineImages($card, localId) {
        const images = await listOfflineImages(localId);
        const image = images.find(function (item) { return item.blob; });
        if (!image) {
            $card.children('.note-thumbnail').remove();
            $card.removeClass('note-card-image-only');
            return;
        }

        const previousUrl = offlineImageUrls.get(localId);
        if (previousUrl) {
            URL.revokeObjectURL(previousUrl);
        }
        const imageUrl = URL.createObjectURL(image.blob);
        offlineImageUrls.set(localId, imageUrl);
        let $thumbnail = $card.children('.note-thumbnail');
        if (!$thumbnail.length) {
            $thumbnail = $('<div>', { class: 'note-thumbnail' }).prependTo($card);
            $('<img>', { class: 'note-thumbnail-image', alt: 'Attached image' }).appendTo($thumbnail);
        }
        $thumbnail.find('.note-thumbnail-image').attr('src', imageUrl);
        $thumbnail.find('.note-image-count').remove();
        if (images.length > 1) {
            $('<span>', { class: 'note-image-count', text: '+' + (images.length - 1) }).appendTo($thumbnail);
        }
        const hasText = Boolean(
            String($card.attr('data-title') || '').trim()
            || String($card.attr('data-content') || '').trim()
        );
        $card.toggleClass('note-card-image-only', !hasText);
    }

    function applyOfflineNoteToCard($card, note) {
        const noteId = note.serverId || note.localId;
        const needsSync = Boolean(note.needsSync);
        $card.attr({
            'data-note-id': noteId,
            'data-offline-local-id': note.localId,
            'data-server-id': note.serverId || '',
            'data-offline-note': 'true',
            'data-pending-sync': needsSync ? 'true' : 'false',
            'data-title': note.title || '',
            'data-content': note.content || '',
            'data-search': (note.title || '') + ' ' + (note.content || ''),
            'data-pinned': note.isPinned ? 'true' : 'false',
            'data-updated-at': note.updatedAt || '',
            'data-shared': 'false',
            'data-locked': 'false',
            'data-unlocked': 'true',
            'data-has-password': 'false',
            'data-update-url': note.serverId ? noteUrl('note-update-url-template', note.serverId) : '',
            'data-delete-url': note.serverId ? noteUrl('note-delete-url-template', note.serverId) : '',
            'data-pin-url': note.serverId ? noteUrl('note-pin-url-template', note.serverId) : ''
        }).data({
            'note-id': noteId,
            'offline-local-id': note.localId,
            'server-id': note.serverId || '',
            title: note.title || '',
            content: note.content || '',
            'update-url': note.serverId ? noteUrl('note-update-url-template', note.serverId) : '',
            'delete-url': note.serverId ? noteUrl('note-delete-url-template', note.serverId) : '',
            'pin-url': note.serverId ? noteUrl('note-pin-url-template', note.serverId) : ''
        });
        $card.find('.note-title').text(note.title || '');
        $card.find('.note-excerpt').text(note.content || '');
        if (note.updatedAt) {
            $card.find('.note-updated').text(new Date(note.updatedAt).toLocaleString());
        }
        $card.find('.note-updated').toggle(!needsSync);
        $card.find('.note-sync-status').prop('hidden', !needsSync);
        $card.find('.note-meta-icons .status-pinned').remove();
        if (note.isPinned) {
            $card.find('.note-meta-icons').prepend(
                '<span class="status-icon status-pinned" title="Pinned" aria-label="Pinned"><i class="bi bi-pin-angle-fill"></i></span>'
            );
        }
        $card.find('.pin-note')
            .attr('aria-label', note.isPinned ? 'Unpin note' : 'Pin note')
            .find('.bi').toggleClass('bi-pin-angle', !note.isPinned).toggleClass('bi-pin-angle-fill', Boolean(note.isPinned));
        moveCardToGroup($card);
    }

    function hasServerLabelFilter() {
        return Array.from(new URLSearchParams(window.location.search).keys()).some(function (key) {
            return key === 'labels' || key.startsWith('labels[');
        });
    }

    async function refreshOfflineInterface(hydrateNotes) {
        const notes = await listOfflineNotes(offlineUserId);
        const pending = await listPendingOfflineNotes(offlineUserId);
        const pendingIds = new Set(pending.map(function (note) { return note.localId; }));
        pendingOfflineCount = pending.length;

        if (hydrateNotes) {
            for (const note of notes) {
                const $card = findOfflineCard(note);
                if (note.pendingDelete) {
                    $card.remove();
                    continue;
                }
                const shouldHydrate = !isServerConnected() || note.pendingSync || note.pendingPinSync
                    || pendingIds.has(note.localId) || ($card.length && $card.attr('data-offline-note') === 'true');
                if (!shouldHydrate) {
                    continue;
                }
                if (hasServerLabelFilter() && isServerConnected() && !$card.length) {
                    continue;
                }
                const targetCard = $card.length ? $card : createOfflineCard(note);
                applyOfflineNoteToCard(targetCard, {
                    ...note,
                    needsSync: pendingIds.has(note.localId)
                });
                await applyOfflineImages(targetCard, note.localId);
            }
            $results.find('.note-group').each(function () {
                $(this).toggle($(this).find('.note-card').length > 0);
            });
            filterNotes();
        }

        renderOfflineStatus();
    }

    async function togglePinOffline($card) {
        if ($card.attr('data-has-password') === 'true') {
            showOfflineStatus('Password-protected notes cannot be changed while offline.');
            return;
        }
        const localId = $card.attr('data-offline-local-id')
            || localNoteId($card.attr('data-server-id') || $card.attr('data-note-id'));
        const serverId = $card.attr('data-server-id') || null;
        const notes = await listOfflineNotes(offlineUserId);
        if (!notes.some(function (note) { return note.localId === localId; })) {
            const wasPinned = $card.attr('data-pinned') === 'true';
            await saveOfflineNote(offlineUserId, localId, {
                serverId,
                title: $card.attr('data-title') || '',
                content: $card.attr('data-content') || '',
                isPinned: wasPinned,
                serverPinned: wasPinned
            });
        }
        await setOfflineNotePinned(
            offlineUserId,
            localId,
            $card.attr('data-pinned') !== 'true'
        );
        const note = (await listOfflineNotes(offlineUserId)).find(function (item) {
            return item.localId === localId;
        });
        applyOfflineNoteToCard($card, { ...note, needsSync: true });
        $('#editorPinActionText').text(note.isPinned ? 'Unpin note' : 'Pin note');
        await refreshOfflineInterface(false);
    }

    async function cacheRemoteNotes() {
        const response = await axios.get($('meta[name="note-offline-url"]').attr('content'));
        await cacheServerNotes(offlineUserId, response.data.notes || []);
    }

    async function syncOfflineQueue() {
        if (!isServerConnected() || offlineSyncInProgress || !offlineUserId) {
            return;
        }
        offlineSyncInProgress = true;
        renderOfflineStatus();
        try {
            if (document.getElementById('editorModal').classList.contains('show')) {
                window.clearTimeout(autosaveTimer);
                await autosaveNote();
            }
            const result = await syncOfflineNotes(offlineUserId);
            if (editingNote?.localId) {
                const syncedNote = (await listOfflineNotes(offlineUserId)).find(function (note) {
                    return note.localId === editingNote.localId;
                });
                if (syncedNote?.serverId) {
                    editingNote.serverId = syncedNote.serverId;
                    editingNote.id = syncedNote.serverId;
                    editingNote.updateUrl = noteUrl('note-update-url-template', syncedNote.serverId);
                }
            }
            if (result.errors.length > 0) {
                showOfflineStatus(`Unable to sync ${result.errors.length} notes. Your data is still saved on this device.`);
            } else if (result.syncedNotes > 0) {
                showOfflineStatus(`Synced ${result.syncedNotes} notes.`);
            } else if (result.syncedImages > 0) {
                showOfflineStatus(`Synced ${result.syncedImages} images.`);
            }
            try {
                await cacheRemoteNotes();
            } catch (error) {
                console.error('Unable to refresh the offline note cache after syncing.', error);
            }
            await refreshOfflineInterface(!hasServerLabelFilter());
        } catch (error) {
            if (!isServerConnected() || error instanceof TypeError || !error.response) {
                showOfflineStatus('Connection lost during sync. Your changes are still saved on this device.');
            } else {
                console.error('Unable to prepare offline notes.', error);
                showOfflineStatus('Unable to sync notes. Please try again.');
            }
        } finally {
            offlineSyncInProgress = false;
            renderOfflineStatus();
        }
    }

    async function initializeOfflineSupport() {
        try {
            window.localStorage.setItem('noteapp-offline-user-id', String(offlineUserId));
        } catch (error) {
            console.warn('Unable to remember the offline account on this device.', error);
        }
        registerOfflineWorker().catch(function (error) {
            console.error('Unable to register the offline service worker.', error);
            showOfflineStatus('Unable to enable offline mode in this browser.');
        });
        try {
            await refreshOfflineInterface(false);
        } catch (error) {
            console.error('Unable to load offline notes.', error);
            showOfflineStatus('Unable to read notes saved on this device.');
        }
    }

    function queueEditorChangesOffline(payload) {
        if (editingNote?.isProtected) {
            return Promise.reject(new Error('Password-protected notes cannot be saved offline.'));
        }
        const serverId = editingNote?.serverId || null;
        const localId = editingNote?.localId || (serverId ? localNoteId(serverId) : newLocalNoteId());
        return saveOfflineNote(offlineUserId, localId, {
            serverId: serverId ? String(serverId) : null,
            title: payload.title,
            content: payload.content
        }).then(function (savedNote) {
            return queueOfflineImages(offlineUserId, localId, pendingImageFiles).then(function () {
                return savedNote;
            });
        }).then(async function (savedNote) {
            const current = editingNote;
            const noteId = serverId || localId;
            const note = {
                localId,
                serverId,
                title: payload.title,
                content: payload.content,
                isPinned: current?.card?.attr('data-pinned') === 'true',
                updatedAt: savedNote.updatedAt,
                pendingSync: true,
                needsSync: true
            };
            const $card = current?.card || findOfflineCard(note);
            const card = $card.length ? $card : createOfflineCard(note);
            editingNote = {
                id: noteId,
                localId,
                serverId,
                card,
                updateUrl: serverId ? noteUrl('note-update-url-template', serverId) : null,
                isProtected: false
            };
            applyOfflineNoteToCard(card, note);
            await applyOfflineImages(card, localId);
            clearPendingImages();
            window.localStorage.removeItem(draftKey);
            $('#autosaveStatus').text('Saved on this device · waiting to sync.');
            showOfflineStatus('Note saved on this device.');
            return refreshOfflineInterface(false);
        });
    }

    $('#syncOfflineNotes').on('click', syncOfflineQueue);

    document.addEventListener('click', function (event) {
        if (isServerConnected() || !(event.target instanceof Element)) {
            return;
        }
        const target = event.target.closest('a, button');
        if (!target) {
            return;
        }

        const noteCard = target.closest('.note-card');
        const editorMenuAction = target.closest('#editorActionsMenu')
            && target.matches('#editorPinAction, #editorDeleteAction');
        const allowed = target.matches('.create-note-trigger, #emptyAdd, .view-option, .sort-button, #syncOfflineNotes')
            || target.closest('.sidebar-link[data-filter], .label-filter')
            || (noteCard && !target.matches('a, .lock-note'))
            || (target.closest('#editorModal') && !target.closest('#editorActionsMenu'))
            || editorMenuAction
            || (target.closest('#deleteModal') && (target.id === 'confirmDelete' || target.hasAttribute('data-bs-dismiss')))
            || (target.hasAttribute('data-bs-dismiss') && target.closest('.modal'))
            || target.closest('#imageViewer');
        if (allowed) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
        showOfflineStatus('This action requires an internet connection.');
    }, true);

    document.addEventListener('submit', function (event) {
        if (!isServerConnected() && !event.target.matches('#editorForm')) {
            event.preventDefault();
            event.stopImmediatePropagation();
            showOfflineStatus('This action requires an internet connection.');
        }
    }, true);

    function clearPendingImages() {
        pendingImageUrls.forEach(function (url) {
            URL.revokeObjectURL(url);
        });
        pendingImageUrls = [];
        pendingImageFiles = [];
        $('#noteImages').val('');
        $('#noteImagePreview').empty();
        updateImagesFrameVisibility();
    }

    function updateImagesFrameVisibility() {
        const hasImages = $('#existingNoteImages .note-image-item, #noteImagePreview .note-image-item').length > 0;
        $('#noteImagesFrame').toggleClass('d-none', !hasImages);
    }

    function setView(view) {
        const selectedView = view === 'list' ? 'list' : 'grid';
        $results.attr('data-view', selectedView);
        $('.view-option').each(function () {
            const selected = $(this).data('view') === selectedView;
            $(this).toggleClass('is-active', selected).attr('aria-pressed', selected ? 'true' : 'false');
        });
        try {
            localStorage.setItem(viewKey, selectedView);
        } catch (error) {
            console.warn('Unable to save the selected view.', error);
        }
    }

    function updateEmptyState() {
        const isEmpty = $results.find('.note-card[data-filter-visible="true"]').length === 0;
        $empty.toggleClass('d-none', !isEmpty);
        $results.toggleClass('d-none', isEmpty);
        if (isEmpty) {
            const hasSearch = String($search.val() || '').trim().length > 0;
            $('#emptyTitle').text(hasSearch ? 'No notes found' : "You don't have any notes yet");
            $

            $('#emptyDescription').text(hasSearch
                ? 'Try another keyword or choose a label to narrow your search.'
                : 'Write your first note to capture an idea.');
        }
    }

    function filterNotes() {
        const query = String($search.val() || '').trim().toLocaleLowerCase('en');
        $results.find('.note-card').each(function () {
            const $card = $(this);
            const labels = String($card.data('labels') || '').split('|');
            const matchesSearch = searchResultIds === null
                ? (!query || String($card.attr('data-search') || '').toLocaleLowerCase('en').includes(query.toLocaleLowerCase('en')))
                : searchResultIds.has(String($card.data('note-id')));
            const matchesFilter = activeFilter !== 'shared' || $card.data('shared') === true || $card.attr('data-shared') === 'true';
            const matchesLabel = !activeLabel || labels.includes(activeLabel);
            const matches = matchesSearch && matchesFilter && matchesLabel;
            $card.attr('data-filter-visible', matches ? 'true' : 'false').toggle(matches);
        });
        $results.find('.note-group').each(function () {
            $(this).toggle($(this).find('.note-card[data-filter-visible="true"]').length > 0);
        });
        updateEmptyState();
    }

    function labelFilterName($link) {
        return $link.find('span').not('.label-dot, .sidebar-count').first().text().trim();
    }

    function setFilter(filter, label) {
        activeFilter = filter || 'all';
        activeLabel = label || '';
        $('.sidebar-link[data-filter], .label-filter').removeClass('is-selected');
        if (activeLabel) {
            $('.label-filter').filter(function () {
                return labelFilterName($(this)) === activeLabel;
            }).addClass('is-selected');
            $('#activeFilterLabel').text(activeLabel);
        } else {
            $('.sidebar-link[data-filter="' + activeFilter + '"]').addClass('is-selected');
            $('#activeFilterLabel').text(activeFilter === 'shared' ? 'shared with me' : 'recent');
        }
        filterNotes();
    }

    function moveCardToGroup($card) {
        const isPinned = $card.attr('data-pinned') === 'true';
        const target = isPinned ? 'pinned' : 'other';
        $card.appendTo($results.find('.note-group[data-group="' + target + '"] .note-grid'));
        sortNotes();
        $results.find('.note-group').each(function () {
            $(this).toggle($(this).find('.note-card').length > 0);
        });
        filterNotes();
    }

    function sortNotes() {
        $results.find('.note-grid').each(function () {
            const cards = $(this).children('.note-card').get();
            cards.sort(function (left, right) {
                const leftDate = Date.parse($(left).attr('data-updated-at') || '') || 0;
                const rightDate = Date.parse($(right).attr('data-updated-at') || '') || 0;
                return newestFirst ? rightDate - leftDate : leftDate - rightDate;
            });
            $(this).append(cards);
        });
    }

    $('.view-option').on('click', function () {
        setView($(this).data('view'));
    });

    $('.sort-button').on('click', function () {
        newestFirst = !newestFirst;
        const label = newestFirst ? 'Newest' : 'Oldest';
        $(this).find('span').text(label);
        $(this).attr('aria-label', 'Sort notes by ' + label.toLocaleLowerCase() + ' first');
        sortNotes();
    });

    $('.sidebar-link[data-filter]').on('click', function (event) {
        event.preventDefault();
        setFilter($(this).attr('data-filter'), '');
    });

    $(document).on('click', '.label-filter', function (event) {
        if (isServerConnected()) {
            return;
        }
        event.preventDefault();
        const clickedLabel = labelFilterName($(this));
        setFilter('all', activeLabel === clickedLabel ? '' : clickedLabel);
    });

    $search.on('input', function () {
        window.clearTimeout(searchTimer);
        const query = String($search.val() || '').trim();
        if (!isServerConnected()) {
            searchResultIds = null;
            filterNotes();
            return;
        }
        const requestId = ++searchRequestId;
        searchTimer = window.setTimeout(function () {
            axios.get($('meta[name="notes-index-url"]').attr('content'), {
                params: { search: query }
            })
                .then(function (response) {
                    if (requestId !== searchRequestId) {
                        return;
                    }

                    searchResultIds = new Set(
                        response.data.notes.map(function (note) {
                            return String(note.id);
                        })
                    );
                    filterNotes();
                })
                .catch(function (error) {
                    if (requestId !== searchRequestId) {
                        return;
                    }

                    if (!isServerConnected()) {
                        searchResultIds = null;
                        filterNotes();
                        return;
                    }
                    console.error('Unable to search notes.', error);
                    window.alert(error.response?.data?.message || 'Unable to search notes. Please try again.');
                });
        }, 300);
    });

    $(document).on('keydown', function (event) {
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            $search.trigger('focus');
        }
    });

    $('#verificationAlert .alert-close').on('click', function () {
        $('#verificationAlert').addClass('d-none');
    });

    $results.on('click', '.pin-note', function () {
        const $card = $(this).closest('.note-card');
        if (!isServerConnected() || !$card.attr('data-server-id')) {
            if ($card.attr('data-has-password') === 'true') {
                showOfflineStatus('Password-protected notes cannot be changed while offline.');
                return;
            }
            togglePinOffline($card).catch(function (error) {
                console.error('Unable to queue the offline pin change.', error);
                showOfflineStatus('Unable to save the pin change on this device.');
            });
            return;
        }
        axios.post($card.data('pin-url'))
            .then(function (response) {
                const pinned = response.data.pinned;
                $card.attr('data-pinned', pinned ? 'true' : 'false');
                $card.find('.pin-note').attr('aria-label', pinned ? 'Unpin note' : 'Pin note');
                $card.find('.pin-note .bi').toggleClass('bi-pin-angle', !pinned).toggleClass('bi-pin-angle-fill', pinned);
                $card.find('.note-meta-icons .status-pinned').remove();
                if (pinned) {
                    $card.find('.note-meta-icons').prepend('<span class="status-icon status-pinned" title="Pinned" aria-label="Pinned"><i class="bi bi-pin-angle-fill"></i></span>');
                }
                moveCardToGroup($card);
                cacheRemoteNotes().catch(function (error) {
                    console.error('Unable to refresh cached note pin state.', error);
                });
            })
            .catch(function (error) {
                console.error('Unable to update the pinned status.', error);
                window.alert(error.response?.data?.message || 'Unable to pin the note.');
            });
    });

    function openLockModal($card, mode) {
        lockCard = $card;
        lockMode = mode;
        $('#noteLockError').addClass('d-none').text('');
        $('#oldNotePassword, #notePassword, #newNotePassword, #confirmNotePassword').val('');

        const hasPassword = $card.attr('data-has-password') === 'true';
        $('#oldPasswordField').toggleClass('d-none', mode !== 'change');
        $('#currentPasswordField').toggleClass('d-none', mode !== 'unlock' && mode !== 'disable');
        $('#newPasswordFields').toggleClass('d-none', mode !== 'enable' && mode !== 'change');
        $('#disableNoteLock').toggleClass('d-none', mode !== 'manage');
        $('#changeNotePassword').toggleClass('d-none', mode !== 'manage');

        if (mode === 'unlock') {
            $('#noteLockTitle').text('Unlock note');
            $('#noteLockDescription').text('Enter the note password to view and edit this note.');
            $('#submitNoteLock').text('Unlock');
        } else if (mode === 'disable') {
            $('#noteLockTitle').text('Remove password');
            $('#noteLockDescription').text('Enter the current password to remove protection.');
            $('#submitNoteLock').text('Remove password');
        } else if (mode === 'change') {
            $('#noteLockTitle').text('Change note password');
            $('#noteLockDescription').text('Verify your current password and enter a new one.');
            $('#submitNoteLock').text('Change password');
        } else if (mode === 'manage') {
            $('#noteLockTitle').text('Note password');
            $('#noteLockDescription').text('This note is protected by a password.');
            $('#submitNoteLock').addClass('d-none');
        } else {
            $('#noteLockTitle').text('Protect note');
            $('#noteLockDescription').text('Enter a new password and confirm it.');
            $('#submitNoteLock').text('Protect note');
        }

        if (mode === 'enable') {
            $('#submitNoteLock').removeClass('d-none');
        } else if (mode !== 'manage') {
            $('#submitNoteLock').removeClass('d-none');
        }
        bootstrap.Modal.getOrCreateInstance(document.getElementById('noteLockModal')).show();
    }

    function requireUnlocked($card, action) {
        if ($card.attr('data-has-password') !== 'true' || $card.attr('data-unlocked') === 'true') {
            action();
            return;
        }
        if (!isServerConnected()) {
            showOfflineStatus('Password-protected notes must be online to unlock.');
            return;
        }
        pendingLockedAction = action;
        openLockModal($card, 'unlock');
    }

    $results.on('click', '.lock-note', function (event) {
        event.stopPropagation();
        const $card = $(this).closest('.note-card');
        if (!isServerConnected() || !$card.attr('data-server-id')) {
            showOfflineStatus('Password actions require a synced note.');
            return;
        }
        openLockModal($card, $card.attr('data-has-password') === 'true' ? 'manage' : 'enable');
    });

    $('#changeNotePassword').on('click', function () {
        openLockModal(lockCard, 'change');
    });

    $('#disableNoteLock').on('click', function () {
        openLockModal(lockCard, 'disable');
    });

    $results.on('click', '.delete-note', function (event) {
        event.stopPropagation();
        const $card = $(this).closest('.note-card');
        requireUnlocked($card, function () {
            cardToDelete = $card;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteModal')).show();
        });
    });

    $('#editorPinAction').on('click', function () {
        if (!editingNote?.card) return;
        const $card = editingNote.card;
        if (!isServerConnected() || !editingNote.serverId) {
            togglePinOffline($card).catch(function (error) {
                console.error('Unable to queue the offline pin change.', error);
                showOfflineStatus('Unable to save the pin change on this device.');
            });
            return;
        }
        axios.post($card.data('pin-url'))
            .then(function (response) {
                const pinned = response.data.pinned;
                $card.attr('data-pinned', pinned ? 'true' : 'false');
                $card.find('.pin-note').attr('aria-label', pinned ? 'Unpin note' : 'Pin note');
                $card.find('.pin-note .bi')
                    .toggleClass('bi-pin-angle', !pinned)
                    .toggleClass('bi-pin-angle-fill', pinned);
                $card.find('.note-meta-icons .status-pinned').remove();
                if (pinned) {
                    $card.find('.note-meta-icons').prepend(
                        '<span class="status-icon status-pinned" title="Pinned" aria-label="Pinned"><i class="bi bi-pin-angle-fill"></i></span>'
                    );
                }
                $('#editorPinActionText').text(pinned ? 'Unpin note' : 'Pin note');
                $('#editorPinAction i')
                    .toggleClass('bi-pin-angle', !pinned)
                    .toggleClass('bi-pin-angle-fill', pinned);
                moveCardToGroup($card);
                cacheRemoteNotes().catch(function (error) {
                    console.error('Unable to refresh cached note pin state.', error);
                });
            })
            .catch(function (error) {
                window.alert(error.response?.data?.message || 'Unable to pin the note.');
            });
    });

    $('#editorLockAction').on('click', function () {
        if (!editingNote?.card) return;
        if (!isServerConnected() || !editingNote.serverId) {
            showOfflineStatus('Password actions require a synced note.');
            return;
        }
        const $card = editingNote.card;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('editorModal')).hide();
        window.setTimeout(function () {
            openLockModal(
                $card,
                $card.attr('data-has-password') === 'true' ? 'disable' : 'enable'
            );
        }, 150);
    });

    $('#editorChangePasswordAction').on('click', function () {
        if (!editingNote?.card) return;
        if (!isServerConnected() || !editingNote.serverId) {
            showOfflineStatus('Password actions require a synced note.');
            return;
        }
        const $card = editingNote.card;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('editorModal')).hide();
        window.setTimeout(function () {
            openLockModal($card, 'change');
        }, 150);
    });

    $('#editorDeleteAction').on('click', function () {
        if (!editingNote?.card) return;
        cardToDelete = editingNote.card;
        bootstrap.Modal.getOrCreateInstance(document.getElementById('editorModal')).hide();
        window.setTimeout(function () {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteModal')).show();
        }, 150);
    });

    function openEditModal($card) {
        const serverId = $card.attr('data-server-id') || null;
        const localId = $card.attr('data-offline-local-id')
            || (serverId ? localNoteId(serverId) : null);
        editingNote = {
            id: serverId || $card.attr('data-note-id'),
            serverId,
            localId,
            card: $card,
            updateUrl: serverId ? noteUrl('note-update-url-template', serverId) : null,
            isProtected: $card.attr('data-has-password') === 'true'
        };
        if (editingNote.isProtected) {
            window.localStorage.removeItem(draftKey);
        }
        $('#editorActionsMenu').removeClass('d-none');
        const isPinned = $card.attr('data-pinned') === 'true';
        $('#editorPinActionText').text(isPinned ? 'Unpin note' : 'Pin note');
        $('#editorPinAction i')
            .toggleClass('bi-pin-angle', !isPinned)
            .toggleClass('bi-pin-angle-fill', isPinned);
        const hasPassword = $card.attr('data-has-password') === 'true';
        $('#editorLockActionText').text(hasPassword ? 'Remove password' : 'Protect note');
        $('#editorLockActionIcon')
            .toggleClass('bi-lock', !hasPassword)
            .toggleClass('bi-unlock', hasPassword);
        $('#editorChangePasswordAction').toggleClass('d-none', !hasPassword);
        $('#editorWorkspaceAction')
            .attr('href', serverId ? noteUrl('note-show-url-template', serverId) : '#')
            .toggleClass('d-none', !serverId);
        $('#editorModalTitle').text('Edit Note');
        $('#editorNoteTitle').val($card.data('title') || '');
        $('#editorNoteContent').val($card.data('content') || '');
        $('#autosaveStatus').text('Editing note');
        clearPendingImages();
        loadExistingImages($card);
        window.clearTimeout(saveTimer);
        window.clearTimeout(autosaveTimer);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('editorModal')).show();
    }

    function appendExistingNoteImage(image) {
        const $item = $('<div>', {
            class: 'note-image-item',
            'data-image-id': image.id
        });
        $('<img>', {
            src: image.url,
            alt: 'Attached note image',
            class: 'image-preview-trigger',
            tabindex: 0,
            role: 'button',
            'aria-label': 'Open image at full size'
        }).appendTo($item);
        $('<button>', {
            type: 'button',
            class: 'note-image-remove remove-existing-note-image',
            text: '×',
            'aria-label': 'Delete image'
        }).appendTo($item);
        $item.appendTo('#existingNoteImages');
    }

    function syncCardThumbnail($card) {
        if (!$card || !$card.length) {
            return;
        }
        const $items = $('#existingNoteImages .note-image-item');
        if (!$items.length) {
            $card.children('.note-thumbnail').remove();
            $card.removeClass('note-card-image-only');
            return;
        }
        const firstSrc = $items.first().find('img').attr('src');
        if (!firstSrc) {
            return;
        }
        let $thumbnail = $card.children('.note-thumbnail');
        if (!$thumbnail.length) {
            $thumbnail = $('<div>', { class: 'note-thumbnail' }).prependTo($card);
            $('<img>', { class: 'note-thumbnail-image', alt: 'Attached image' }).appendTo($thumbnail);
        }
        $thumbnail.find('.note-thumbnail-image').attr('src', firstSrc);
        $thumbnail.find('.note-image-count').remove();
        if ($items.length > 1) {
            $('<span>', { class: 'note-image-count', text: '+' + ($items.length - 1) }).appendTo($thumbnail);
        }
        const hasText = Boolean(
            String($card.attr('data-title') || '').trim()
            || String($card.attr('data-content') || '').trim()
        );
        $card.toggleClass('note-card-image-only', !hasText);
    }

    function loadExistingImages($card) {
        $('#existingNoteImages').empty();
        updateImagesFrameVisibility();
        if (!isServerConnected() || $card.attr('data-offline-note') === 'true') {
            const localId = $card.attr('data-offline-local-id');
            listOfflineImages(localId)
                .then(function (images) {
                    images.forEach(function (image) {
                        const src = image.url || URL.createObjectURL(image.blob);
                        if (!image.url) {
                            pendingImageUrls.push(src);
                        }
                        $('<div>', { class: 'note-image-item', 'data-image-id': image.serverImageId || '' })
                            .append($('<img>', {
                                src,
                                alt: 'Attached note image',
                                class: 'image-preview-trigger',
                                tabindex: 0,
                                role: 'button',
                                'aria-label': 'Open image at full size'
                            }))
                            .appendTo('#existingNoteImages');
                    });
                    updateImagesFrameVisibility();
                })
                .catch(function (error) {
                    console.error('Unable to load cached note images.', error);
                    $('#autosaveStatus').text('Unable to load attached images.');
                });
            return;
        }

        const noteId = $card.attr('data-server-id') || $card.attr('data-note-id');
        axios.get(noteUrl('note-show-url-template', noteId))
            .then(function (response) {
                (response.data.note.images || []).forEach(appendExistingNoteImage);
                updateImagesFrameVisibility();
            })
            .catch(function (error) {
                console.error('Unable to load note images.', error);
                $('#autosaveStatus').text('Unable to load attached images.');
            });
    }

    $('#noteImages').on('change', function () {
        const files = Array.from(this.files || []);
        const invalidFile = files.find(function (file) {
            return !['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024;
        });
        if (invalidFile) {
            window.alert('Only JPG, PNG, or WebP images up to 5 MB each are allowed.');
            this.value = '';
            return;
        }
        if (pendingImageFiles.length + files.length > 10) {
            window.alert('Each note can have up to 10 images.');
            this.value = '';
            return;
        }

        pendingImageFiles = pendingImageFiles.concat(files);
        this.value = '';
        renderPendingImages();
        window.clearTimeout(autosaveTimer);
        autosaveTimer = window.setTimeout(autosaveNote, 1000);
    });

    function renderPendingImages() {
        pendingImageUrls.forEach(function (url) {
            URL.revokeObjectURL(url);
        });
        pendingImageUrls = [];
        const $preview = $('#noteImagePreview').empty();
        pendingImageFiles.forEach(function (file, index) {
            const imageUrl = URL.createObjectURL(file);
            pendingImageUrls.push(imageUrl);
            const $item = $('<div>', {
                class: 'note-image-item',
                'data-file-index': index
            });
            $('<img>', {
                src: imageUrl,
                alt: 'Image preview',
                class: 'image-preview-trigger',
                tabindex: 0,
                role: 'button',
                'aria-label': 'Open image at full size'
            }).appendTo($item);
            $('<button>', {
                type: 'button',
                class: 'note-image-remove remove-pending-note-image',
                text: '×',
                'aria-label': 'Remove this image'
            }).appendTo($item);
            $preview.append($item);
        });
        updateImagesFrameVisibility();
    }

    $('#noteImagePreview').on('click', '.remove-pending-note-image', function () {
        const index = Number($(this).closest('.note-image-item').data('file-index'));
        pendingImageFiles.splice(index, 1);
        renderPendingImages();
    });

    $('#existingNoteImages').on('click', '.remove-existing-note-image', function () {
        if (!isServerConnected()) {
            showOfflineStatus('Deleting attached images requires an internet connection.');
            return;
        }
        const $item = $(this).closest('.note-image-item');
        const url = noteUrl(
            'note-image-delete-url-template',
            editingNote.id,
            $item.data('image-id')
        );
        $(this).prop('disabled', true);
        axios.delete(url)
            .then(function () {
                $item.remove();
                updateImagesFrameVisibility();
                if (editingNote?.card) {
                    syncCardThumbnail(editingNote.card);
                }
            })
            .catch(function (error) {
                console.error('Unable to delete note image.', error);
                window.alert(error.response?.data?.message || 'Unable to delete the image.');
                $item.find('.note-image-remove').prop('disabled', false);
            });
    });

    function openImageViewer(imageUrl, trigger) {
        imageViewerTrigger = trigger;
        $('#imageViewerContent').attr('src', imageUrl);
        $('#imageViewer').removeClass('d-none');
        $('#closeImageViewer').trigger('focus');
    }

    function closeImageViewer() {
        $('#imageViewer').addClass('d-none');
        $('#imageViewerContent').attr('src', '');
        if (imageViewerTrigger) {
            imageViewerTrigger.focus();
            imageViewerTrigger = null;
        }
    }

    $('#editorModal').on('click', '.image-preview-trigger', function () {
        openImageViewer(this.src, this);
    });

    $('#editorModal').on('keydown', '.image-preview-trigger', function (event) {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            openImageViewer(this.src, this);
        }
    });

    $('#closeImageViewer').on('click', closeImageViewer);
    $('#imageViewer').on('click', function (event) {
        if (event.target === this) {
            closeImageViewer();
        }
    });

    $(document).on('keydown', function (event) {
        if (event.key === 'Escape' && !$('#imageViewer').hasClass('d-none')) {
            closeImageViewer();
        }
    });

    function uploadNoteImages(noteId) {
        const files = pendingImageFiles.slice();
        if (!files || files.length === 0) {
            return Promise.resolve();
        }

        const formData = new FormData();
        Array.from(files).forEach(function (file) {
            formData.append('images[]', file);
        });

        return axios.post(noteUrl('note-images-store-url-template', noteId), formData);
    }

    $results.on('click', '.edit-note', function (event) {
        event.stopPropagation();
        const $card = $(this).closest('.note-card');
        requireUnlocked($card, function () {
            openEditModal($card);
        });
    });

    $results.on('click', '.note-card', function (event) {
        if ($(event.target).closest('.note-hover-actions').length) {
            return;
        }
        const $card = $(this);
        requireUnlocked($card, function () {
            openEditModal($card);
        });
    });

    $('#noteLockForm').on('submit', function (event) {
        event.preventDefault();
        if (!lockCard) return;

        const noteId = lockCard.data('note-id');
        let url;
        let method;
        let payload = {};

        if (lockMode === 'unlock') {
            url = noteUrl('note-unlock-check-url-template', noteId);
            method = axios.post;
            payload.password = $('#notePassword').val();
        } else if (lockMode === 'enable') {
            url = noteUrl('note-lock-url-template', noteId);
            method = axios.post;
            payload.password = $('#newNotePassword').val();
            payload.password_confirmation = $('#confirmNotePassword').val();
        } else if (lockMode === 'change') {
            url = noteUrl('note-lock-change-url-template', noteId);
            method = axios.put;
            payload.old_password = $('#oldNotePassword').val();
            payload.password = $('#newNotePassword').val();
            payload.password_confirmation = $('#confirmNotePassword').val();
        } else if (lockMode === 'disable') {
            url = noteUrl('note-lock-remove-url-template', noteId);
            method = axios.delete;
            payload.password = $('#notePassword').val();
        } else {
            return;
        }

        $('#submitNoteLock').prop('disabled', true);
        const request = lockMode === 'disable'
            ? axios.delete(url, { data: payload })
            : method(url, payload);

        request
            .then(function (response) {
                removeOfflineNote(offlineUserId, localNoteId(noteId))
                    .catch(function (error) {
                        console.error('Unable to remove a protected note from the offline cache.', error);
                    })
                    .then(function () {
                        if (lockMode === 'unlock') {
                            lockCard.attr('data-unlocked', 'true');
                            lockCard.attr('data-title', response.data.note.title || '');
                            lockCard.attr('data-content', response.data.note.content || '');
                            lockCard.attr('data-search', (response.data.note.title || '') + ' ' + (response.data.note.content || ''));
                            lockCard.find('.note-title').text(response.data.note.title || '');
                            lockCard.find('.note-excerpt').text(response.data.note.content || '');
                            bootstrap.Modal.getOrCreateInstance(document.getElementById('noteLockModal')).hide();
                            if (pendingLockedAction) {
                                const action = pendingLockedAction;
                                pendingLockedAction = null;
                                action();
                            }
                        } else {
                            window.location.reload();
                        }
                    });
            })
            .catch(function (error) {
                const errors = error.response?.data?.errors;
                const message = errors
                    ? Object.values(errors)[0][0]
                    : (error.response?.data?.message || 'Unable to update note password settings.');
                $('#noteLockError').text(message).removeClass('d-none');
            })
            .finally(function () {
                $('#submitNoteLock').prop('disabled', false);
            });
    });

    $('#noteLockModal').on('hidden.bs.modal', function () {
        if (lockMode === 'unlock') {
            pendingLockedAction = null;
        }
        $('#noteLockError').addClass('d-none').text('');
    });

    $('#confirmDelete').on('click', function () {
        if (cardToDelete) {
            const $card = cardToDelete;
            const localId = $card.attr('data-offline-local-id')
                || localNoteId($card.attr('data-server-id') || $card.attr('data-note-id'));
            const serverId = $card.attr('data-server-id') || null;
            const queueDelete = async function () {
                if ($card.attr('data-has-password') === 'true') {
                    throw new Error('Password-protected notes cannot be deleted offline.');
                }
                const notes = await listOfflineNotes(offlineUserId);
                if (!notes.some(function (note) { return note.localId === localId; }) && serverId) {
                    await saveOfflineNote(offlineUserId, localId, {
                        serverId,
                        title: $card.attr('data-title') || '',
                        content: $card.attr('data-content') || ''
                    });
                }
                await queueOfflineNoteDelete(offlineUserId, localId);
                $card.remove();
                cardToDelete = null;
                bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteModal')).hide();
                $results.find('.note-group').each(function () {
                    $(this).toggle($(this).find('.note-card').length > 0);
                });
                filterNotes();
                await refreshOfflineInterface(false);
            };

            if (!isServerConnected() || !serverId) {
                if ($card.attr('data-has-password') === 'true') {
                    showOfflineStatus('Password-protected notes must be online to delete.');
                    return;
                }
                queueDelete().catch(function (error) {
                    console.error('Unable to queue the offline note deletion.', error);
                    showOfflineStatus('Unable to save the delete action on this device.');
                });
                return;
            }
            const deleteUrl = cardToDelete.data('delete-url');
            axios.delete(deleteUrl)
                .then(function () {
                    cardToDelete = null;
                    removeOfflineNote(offlineUserId, localId).catch(function (error) {
                        console.error('Unable to remove the deleted note from the offline cache.', error);
                    });
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteModal')).hide();
                    window.location.reload();
                })
                .catch(function (error) {
                    if (!error.response || !isServerConnected()) {
                        queueDelete().catch(function (storageError) {
                            console.error('Unable to queue the offline note deletion.', storageError);
                            showOfflineStatus('Unable to save the delete action on this device.');
                        });
                        return;
                    }
                    console.error('Unable to delete note.', error);
                    window.alert(error.response?.data?.message || 'Unable to delete the note.');
                });
        }
    });

    $('.create-note-trigger').on('click', function () {
        window.clearTimeout(autosaveTimer);
        window.clearTimeout(saveTimer);
        editingNote = null;
        autosaveQueued = false;
        $('#editorActionsMenu').addClass('d-none');
        $('#editorModalTitle').text('Add New Note');
        $('#existingNoteImages').empty();
        clearPendingImages();
        const draft = readDraft();
        $('#editorNoteTitle').val(draft.title || '');
        $('#editorNoteContent').val(draft.content || '');
        $('#autosaveStatus').text(draft.title || draft.content ? 'Draft saved on this device' : 'Saved automatically');
        bootstrap.Modal.getOrCreateInstance(document.getElementById('editorModal')).show();
    });

    function readDraft() {
        try {
            return JSON.parse(localStorage.getItem(draftKey) || '{}');
        } catch (error) {
            console.warn('Unable to read the saved draft.', error);
            return {};
        }
    }

    function saveDraft() {
        if (editingNote?.isProtected) {
            window.localStorage.removeItem(draftKey);
            return;
        }
        const draft = {
            title: $('#editorNoteTitle').val(),
            content: $('#editorNoteContent').val()
        };
        try {
            localStorage.setItem(draftKey, JSON.stringify(draft));
            $('#autosaveStatus').text('Saved on this device');
        } catch (error) {
            $('#autosaveStatus').text('Unable to save draft');
            console.warn('Unable to save draft.', error);
        }
    }

    async function persistEditorChanges() {
        const payload = {
            title: $('#editorNoteTitle').val(),
            content: $('#editorNoteContent').val(),
        };

        const hasExistingImages = Boolean(editingNote && $('#existingNoteImages .note-image-item').length > 0);
        if (!payload.title.trim() && !payload.content.trim() && pendingImageFiles.length === 0 && !hasExistingImages) {
            $('#autosaveStatus').text('Enter a title, content, or attach an image to save this note.');
            return;
        }

        if (!isServerConnected() || (editingNote && !editingNote.serverId)) {
            try {
                await queueEditorChangesOffline(payload);
            } catch (error) {
                console.error('Unable to save the note offline.', error);
                $('#autosaveStatus').text(error.message || 'Unable to save the note offline.');
            }
            return;
        }

        $('#autosaveStatus').text('Saving...');

        try {
            let response;
            let uploadedWithStore = false;
            if (editingNote) {
                response = await axios.put(editingNote.updateUrl, payload);
            } else {
                const storePayload = pendingImageFiles.length > 0
                    ? (function () {
                        const formData = new FormData();
                        formData.append('title', payload.title || '');
                        formData.append('content', payload.content || '');
                        pendingImageFiles.forEach(function (file) {
                            formData.append('images[]', file);
                        });
                        uploadedWithStore = true;
                        return formData;
                    })()
                    : payload;
                response = await axios.post($('meta[name="note-store-url"]').attr('content'), storePayload);
                const noteId = response.data.note?.id;
                if (!noteId) {
                    throw new Error('The note ID was not returned after saving.');
                }
                editingNote = {
                    id: noteId,
                    serverId: String(noteId),
                    localId: localNoteId(noteId),
                    card: null,
                    updateUrl: noteUrl('note-update-url-template', noteId)
                };
                createdNoteNeedsRefresh = true;
                $('#editorModalTitle').text('Edit Note');
                window.localStorage.removeItem(draftKey);
                if (uploadedWithStore) {
                    (response.data.note?.images || []).forEach(appendExistingNoteImage);
                    clearPendingImages();
                }
            }

            const noteId = editingNote.id;
            let imagesWaitingToSync = false;
            if (!uploadedWithStore && pendingImageFiles.length > 0) {
                const files = pendingImageFiles.slice();
                try {
                    const uploadResponse = await uploadNoteImages(noteId);
                    (uploadResponse?.data?.images || []).forEach(appendExistingNoteImage);
                    clearPendingImages();
                    if (editingNote.card) {
                        syncCardThumbnail(editingNote.card);
                    }
                } catch (error) {
                    if (error.response || editingNote.isProtected) {
                        throw error;
                    }
                    const localId = localNoteId(noteId);
                    await saveOfflineNote(offlineUserId, localId, {
                        serverId: String(noteId),
                        title: payload.title,
                        content: payload.content
                    });
                    await queueOfflineImages(offlineUserId, localId, files);
                    clearPendingImages();
                    imagesWaitingToSync = true;
                    $('#autosaveStatus').text('Note saved; images are waiting to sync.');
                }
            }

            if (!editingNote.isProtected) {
                await cacheSyncedNote(offlineUserId, response.data.note);
            }
            if (editingNote.card) {
                editingNote.card
                    .attr('data-title', payload.title)
                    .attr('data-content', payload.content)
                    .attr('data-search', payload.title + ' ' + payload.content)
                    .attr('data-pending-sync', imagesWaitingToSync ? 'true' : 'false')
                    .attr('data-updated-at', response.data.note?.updated_at || '')
                    .data('title', payload.title)
                    .data('content', payload.content);
                editingNote.card.find('.note-title').text(payload.title || '');
                editingNote.card.find('.note-excerpt').text(payload.content || '');
                editingNote.card.find('.note-sync-status').prop('hidden', !imagesWaitingToSync);
                editingNote.card.find('.note-updated').toggle(!imagesWaitingToSync);
                const hasText = Boolean(payload.title.trim() || payload.content.trim());
                editingNote.card.toggleClass(
                    'note-card-image-only',
                    !hasText && editingNote.card.children('.note-thumbnail').length > 0
                );
                sortNotes();
            }
            await refreshOfflineInterface(false);
            if (!pendingImageFiles.length) {
                window.localStorage.removeItem(draftKey);
                $('#autosaveStatus').text(imagesWaitingToSync
                    ? 'Note saved; images are waiting to sync.'
                    : (isServerConnected() ? 'Saved automatically' : 'Saved on this device; waiting to sync.'));
            }
        } catch (error) {
            if (!error.response && !editingNote) {
                try {
                    await queueEditorChangesOffline(payload);
                } catch (storageError) {
                    console.error('Unable to save the note offline.', storageError);
                    $('#autosaveStatus').text(storageError.message || 'Unable to save the note offline.');
                }
                return;
            }
            if (!error.response && editingNote && !editingNote.isProtected) {
                try {
                    await queueEditorChangesOffline(payload);
                } catch (storageError) {
                    console.error('Unable to save the note offline.', storageError);
                    $('#autosaveStatus').text(storageError.message || 'Unable to save the note offline.');
                }
                return;
            }
            const message = error.response?.data?.message
                || (error.response?.data?.errors ? Object.values(error.response.data.errors)[0][0] : null)
                || error.message
                || 'Unable to save the note.';
            $('#autosaveStatus').text(message);
        }
    }

    function autosaveNote() {
        if (autosaveInProgress) {
            autosaveQueued = true;
            return autosavePromise;
        }

        autosaveInProgress = true;
        autosavePromise = (async function () {
            do {
                autosaveQueued = false;
                await persistEditorChanges();
            } while (autosaveQueued);
        })().finally(function () {
            autosaveInProgress = false;
        });
        return autosavePromise;
    }

    $('#editorNoteTitle, #editorNoteContent').on('input', function () {
        $('#autosaveStatus').text(editingNote?.isProtected && !isServerConnected()
            ? 'Password-protected notes cannot be saved offline.'
            : 'Saving...');
        window.clearTimeout(saveTimer);
        if (editingNote?.isProtected) {
            window.localStorage.removeItem(draftKey);
        } else {
            saveTimer = window.setTimeout(saveDraft, 400);
        }
        window.clearTimeout(autosaveTimer);
        autosaveTimer = window.setTimeout(autosaveNote, 1000);
    });

    $('#editorModal').on('hidden.bs.modal', async function () {
        window.clearTimeout(saveTimer);
        window.clearTimeout(autosaveTimer);
        $('#editorActionsMenu').addClass('d-none');
        const wasProtected = editingNote?.isProtected === true;
        const wasNewDraft = !editingNote && !wasProtected;
        const hasDraftContent = Boolean(
            String($('#editorNoteTitle').val() || '').trim()
            || String($('#editorNoteContent').val() || '').trim()
            || pendingImageFiles.length > 0
        );
        if (!wasProtected && (editingNote || hasDraftContent)) {
            await autosaveNote();
        }
        if (editingNote?.card && editingNote.card.attr('data-has-password') === 'true' && isServerConnected()) {
            axios.post(noteUrl(
                'note-unlock-session-clear-url-template',
                editingNote.card.data('note-id')
            ));
            editingNote.card.attr('data-unlocked', 'false');
            editingNote.card.attr('data-locked', 'true');
        }
        if (wasProtected) {
            window.localStorage.removeItem(draftKey);
        }
        if (editingNote) {
            window.localStorage.removeItem(draftKey);
        } else if (wasNewDraft) {
            saveDraft();
        }
        editingNote = null;
        $('#editorNoteTitle').val('');
        $('#editorNoteContent').val('');
        $('#editorModalTitle').text('Add New Note');
        if (createdNoteNeedsRefresh) {
            createdNoteNeedsRefresh = false;
            window.location.reload();
        }
    });

    try {
        const savedView = localStorage.getItem(viewKey);
        setView(savedView || 'grid');
    } catch (error) {
        console.warn('Unable to read saved display preferences.', error);
        setView('grid');
    }

    sortNotes();
    filterNotes();
    renderOfflineStatus();
    monitorServerConnection(function (connected) {
        renderOfflineStatus();
        if (connected) {
            syncOfflineQueue();
            return;
        }

        searchResultIds = null;
        filterNotes();
        refreshOfflineInterface(true).catch(function (error) {
            console.error('Unable to load notes after losing the server connection.', error);
            showOfflineStatus('Unable to read notes saved on this device.');
        });
    });
    window.addEventListener('beforeunload', function () {
        offlineImageUrls.forEach(function (url) {
            URL.revokeObjectURL(url);
        });
    });
    initializeOfflineSupport();
});
