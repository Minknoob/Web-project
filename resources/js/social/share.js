// Chia sẻ note (TV1): modal chia sẻ cho chủ note.
import '../core/bootstrap';

$(function () {
    const modalEl = document.querySelector('[data-share-modal]');
    if (!modalEl) {
        return; // trang không có note của chính user (hoặc không phải chủ note)
    }

    const $modal = $(modalEl);
    const noteId = $modal.data('note-id');
    const $form = $modal.find('[data-share-form]');
    const $emails = $modal.find('#shareEmails');
    const $perm = $modal.find('#sharePermission');
    const $error = $modal.find('[data-share-error]');
    const $success = $modal.find('[data-share-success]');
    const $list = $modal.find('[data-share-list]');
    const $empty = $modal.find('[data-share-empty]');

    let shares = [];
    let confirmId = null; // id lượt chia sẻ đang chờ xác nhận thu hồi
    let successTimer = null;

    function showError(messages) {
        const list = [].concat(messages || []).filter(Boolean);
        $error.empty().toggleClass('d-none', list.length === 0);
        list.forEach((m) => $error.append($('<div>').text(m)));
    }

    function showSuccess(message) {
        window.clearTimeout(successTimer);
        $success.text(message || '').toggleClass('d-none', !message);
        if (message) {
            successTimer = window.setTimeout(() => showSuccess(''), 5000);
        }
    }

    function errorMessages(error) {
        const errors = error.response?.data?.errors;
        if (errors) {
            return Object.values(errors).flat();
        }
        if (error.response?.status === 403) {
            return ['Only the note owner can change sharing.'];
        }
        if (!error.response) {
            return ['No network connection. Please try again when you are back online.'];
        }
        return [error.response?.data?.message || 'Something went wrong. Please try again.'];
    }

    function render() {
        $list.empty();
        $empty.toggleClass('d-none', shares.length > 0);

        shares.forEach((share) => {
            const $li = $('<li class="share-item">').attr('data-share-id', share.id);

            const $who = $('<div class="share-who">').append(
                $('<strong>').text(share.name),
                $('<span>').text(share.email),
                $('<time>').attr('datetime', share.shared_at).text(`Shared on ${share.shared_at_text}`)
            );

            if (confirmId === share.id) {
                $li.addClass('is-confirming').append(
                    $who,
                    $('<button type="button" class="button-danger share-confirm-revoke">').text('Revoke'),
                    $('<button type="button" class="button-secondary share-cancel">').text('Cancel')
                );
            } else {
                const $select = $('<select class="label-input share-permission">')
                    .attr('aria-label', `Permission for ${share.email}`)
                    .append(
                        $('<option value="read">').text('Read only'),
                        $('<option value="edit">').text('Can edit')
                    )
                    .val(share.permission);

                $li.append(
                    $who,
                    $select,
                    $('<button type="button" class="icon-button share-revoke">')
                        .attr('aria-label', `Revoke access for ${share.email}`)
                        .html('<i class="bi bi-person-dash"></i>')
                );
            }

            $list.append($li);
        });
    }

    function apply(payload) {
        shares = payload.shares || [];
        confirmId = null;
        render();
        document.dispatchEvent(new CustomEvent('note:shares-changed', {
            detail: { noteId, isShared: shares.length > 0, shares },
        }));
    }

    async function load() {
        try {
            const { data } = await window.axios.get(`/notes/${noteId}/shares`);
            apply(data);
        } catch (error) {
            showError(errorMessages(error));
        }
    }

    const shareIdOf = (el) => Number($(el).closest('li').attr('data-share-id'));

    $modal.on('show.bs.modal', () => {
        showError('');
        showSuccess('');
        confirmId = null;
        load();
    });

    $form.on('submit', async function (event) {
        event.preventDefault();
        showError('');
        showSuccess('');

        const raw = String($emails.val() || '').trim();
        if (!raw) {
            showError('Please enter at least one email.');
            return;
        }

        const before = shares.length;
        try {
            const { data } = await window.axios.post(`/notes/${noteId}/shares`, {
                emails: raw.split(/[\s,;]+/).filter(Boolean),
                permission: $perm.val(),
            });
            $emails.val('');
            apply(data);
            const added = data.shares.length - before;
            showSuccess(added > 0 ? `Shared with ${added} ${added === 1 ? 'person' : 'people'}.` : 'Sharing permissions updated.');
        } catch (error) {
            showError(errorMessages(error));
        }
    });

    $list.on('change', '.share-permission', async function () {
        showError('');
        showSuccess('');
        try {
            const { data } = await window.axios.put(`/notes/${noteId}/shares/${shareIdOf(this)}`, {
                permission: this.value,
            });
            apply(data);
            showSuccess('Permission changed.');
        } catch (error) {
            showError(errorMessages(error));
            load(); // đồng bộ lại với server
        }
    });

    $list.on('click', '.share-revoke', function () { confirmId = shareIdOf(this); render(); });
    $list.on('click', '.share-cancel', function () { confirmId = null; render(); });
    $list.on('click', '.share-confirm-revoke', async function () {
        showError('');
        try {
            const { data } = await window.axios.delete(`/notes/${noteId}/shares/${shareIdOf(this)}`);
            apply(data);
            showSuccess('Access revoked.');
        } catch (error) {
            showError(errorMessages(error));
        }
    });
});
