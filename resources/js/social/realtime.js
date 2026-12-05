/**
 * Cộng tác realtime (TV1) – cầu nối giữa trình soạn thảo (TV2) và WebSocket.
 *
 * Giao tiếp bằng 3 CustomEvent trên `document`:
 *   note:opened        (TV2 phát)  { noteId, canEdit }          -> bắt đầu nghe kênh note
 *   note:local-change  (TV2 phát)  { noteId, title, content }   -> gửi cho người khác
 *   note:remote-update (TV1 phát)  { noteId, title, content, fromUserId, fromName }
 * Thêm (tùy chọn): note:closed (TV2 phát) để rời kênh.
 */
import '../core/bootstrap';
import { getEcho } from '../core/echo';

let currentNoteId = null;
let currentCanEdit = false;
let pending = null;
let sendTimer = null;

function leave() {
    if (currentNoteId !== null) {
        const echo = getEcho();
        if (echo) {
            echo.leave(`note.${currentNoteId}`);
        }
    }
    currentNoteId = null;
    pending = null;
    clearTimeout(sendTimer);
}

function flush() {
    if (!pending || pending.noteId !== currentNoteId) {
        return;
    }

    const data = pending;
    pending = null;

    window.axios
        .post(`/notes/${data.noteId}/broadcast`, { title: data.title, content: data.content })
        .catch(() => {
            // Mất mạng hoặc server realtime tắt: bỏ qua, auto-save vẫn lưu nội dung
        });
}

document.addEventListener('note:opened', (event) => {
    const { noteId, canEdit } = event.detail || {};
    if (!noteId) {
        return;
    }

    leave();

    const echo = getEcho();
    if (!echo) {
        return;
    }

    currentNoteId = noteId;
    currentCanEdit = Boolean(canEdit);

    echo.private(`note.${noteId}`).listen('.note.updated', (payload) => {
        document.dispatchEvent(new CustomEvent('note:remote-update', { detail: payload }));
    });
});

document.addEventListener('note:closed', leave);
window.addEventListener('beforeunload', leave);

document.addEventListener('note:local-change', (event) => {
    const detail = event.detail || {};
    if (!currentCanEdit || detail.noteId !== currentNoteId) {
        return;
    }

    pending = detail;
    clearTimeout(sendTimer);
    sendTimer = setTimeout(flush, 250); // gộp các lần gõ liên tiếp
});
