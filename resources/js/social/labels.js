// Nhãn (TV1): modal quản lý nhãn, sidebar, và bộ chọn nhãn trong màn hình sửa note.
import '../core/bootstrap';

$(function () {
    const $list = $('#labelManagerList');
    const $empty = $('#labelManagerEmpty');
    const $error = $('#labelError');
    const $input = $('#newLabelName');

    let labels = [];
    try {
        labels = JSON.parse(document.getElementById('initialLabels')?.textContent || '[]');
    } catch (e) {
        labels = [];
    }

    // ui = null | { id, mode: 'rename' | 'delete' } – trạng thái đang đổi tên / xác nhận xóa
    let ui = null;

    // ---------------------------------------------------------------- tiện ích

    /** Các id nhãn đang lọc trên URL (hỗ trợ cả labels[]=1 và labels[0]=1). */
    function selectedIds() {
        const params = new URLSearchParams(window.location.search);
        const ids = [];
        params.forEach((value, key) => {
            if (/^labels(\[\d*\])?$/.test(key) && Number(value)) {
                ids.push(Number(value));
            }
        });
        return ids;
    }

    function filterHref(id, homeUrl) {
        const sel = selectedIds();
        const next = sel.includes(id) ? sel.filter((x) => x !== id) : [...sel, id];
        const qs = next.map((v) => `labels[]=${v}`).join('&');
        return qs ? `${homeUrl}?${qs}` : homeUrl;
    }

    function showError(message) {
        $error.text(message).toggleClass('d-none', !message);
    }

    function errorMessage(error) {
        const errors = error.response?.data?.errors;
        if (errors) {
            return Object.values(errors).flat()[0];
        }
        if (error.response?.status === 403) {
            return 'You do not have permission to do this.';
        }
        if (!error.response) {
            return 'No network connection. Please try again when you are back online.';
        }
        return error.response?.data?.message || 'Something went wrong. Please try again.';
    }

    async function request(method, url, data) {
        try {
            showError('');
            return (await window.axios({ method, url, data })).data;
        } catch (error) {
            showError(errorMessage(error));
            return null;
        }
    }

    function applyLabels(newLabels) {
        labels = newLabels;
        ui = null;
        renderAll();
        document.dispatchEvent(new CustomEvent('labels:changed', { detail: { labels } }));
    }

    // ---------------------------------------------------------------- sidebar

    function renderSidebar() {
        const sel = selectedIds();

        $('[data-label-list]').each(function () {
            const $box = $(this);
            const homeUrl = $box.data('home-url');
            $box.empty();

            if (!labels.length) {
                $box.append($('<p class="sidebar-empty">').text('No labels yet.'));
                return;
            }

            labels.forEach((label, index) => {
                $box.append(
                    $('<a>')
                        .addClass('sidebar-link label-filter')
                        .toggleClass('is-selected', sel.includes(label.id))
                        .attr({ href: filterHref(label.id, homeUrl), 'data-label-id': label.id })
                        .append(
                            $('<span>').addClass(`label-dot label-dot-${index % 5}`),
                            $('<span>').text(label.name),
                            $('<span>').addClass('sidebar-count').text(label.notes_count)
                        )
                );
            });
        });
    }

    // ---------------------------------------------------------------- modal quản lý

    function renderManager() {
        $list.empty();
        $empty.toggleClass('d-none', labels.length > 0);

        labels.forEach((label) => {
            const $li = $('<li class="label-manager-item">').attr('data-label-id', label.id);

            if (ui && ui.id === label.id && ui.mode === 'rename') {
                $li.append(
                    $('<input type="text" class="label-input label-rename-input" maxlength="50">')
                        .attr('aria-label', `New name for label ${label.name}`)
                        .val(label.name),
                    $('<button type="button" class="button-primary label-save">').text('Save'),
                    $('<button type="button" class="button-secondary label-cancel">').text('Cancel')
                );
            } else if (ui && ui.id === label.id && ui.mode === 'delete') {
                $li.addClass('is-confirming').append(
                    $('<span class="label-manager-name">').text(`Delete label "${label.name}"? Your notes are kept.`),
                    $('<button type="button" class="button-danger label-confirm-delete">').text('Delete'),
                    $('<button type="button" class="button-secondary label-cancel">').text('Cancel')
                );
            } else {
                $li.append(
                    $('<span class="label-manager-name">').text(label.name),
                    $('<span class="label-manager-count">').text(`${label.notes_count} ${label.notes_count === 1 ? 'note' : 'notes'}`),
                    $('<button type="button" class="icon-button label-rename">')
                        .attr('aria-label', `Rename label ${label.name}`)
                        .html('<i class="bi bi-pencil"></i>'),
                    $('<button type="button" class="icon-button label-delete">')
                        .attr('aria-label', `Delete label ${label.name}`)
                        .html('<i class="bi bi-trash3"></i>')
                );
            }

            $list.append($li);
        });

        $list.find('.label-rename-input').trigger('focus').trigger('select');
    }

    function renderAll() {
        renderSidebar();
        renderManager();
        refreshPickers();
    }

    function idOf(el) {
        return Number($(el).closest('li').attr('data-label-id'));
    }

    async function addLabel() {
        const name = String($input.val() || '').trim();
        if (!name) {
            showError('Please enter a label name.');
            return;
        }
        const data = await request('post', '/labels', { name });
        if (data) {
            $input.val('').trigger('focus');
            applyLabels(data.labels);
        }
    }

    async function renameLabel(id, name) {
        const data = await request('put', `/labels/${id}`, { name });
        if (data) {
            applyLabels(data.labels);
            // Cập nhật ngay tên nhãn trên các thẻ note đang hiển thị
            const updated = data.labels.find((l) => l.id === id);
            if (updated) {
                $(`.note-label[data-label-id="${id}"]`).text(updated.name);
            }
        }
    }

    async function deleteLabel(id) {
        const wasSelected = selectedIds().includes(id);
        const data = await request('delete', `/labels/${id}`);
        if (data) {
            $(`.note-label[data-label-id="${id}"]`).remove();
            if (wasSelected) {
                // Đang lọc theo nhãn vừa xóa -> tải lại danh sách không còn nhãn đó
                window.location.href = filterHref(id, $('[data-label-list]').first().data('home-url') || '/home');
                return;
            }
            applyLabels(data.labels);
        }
    }

    $('#addLabelBtn').on('click', addLabel);
    $input.on('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            addLabel();
        }
    });

    $list.on('click', '.label-rename', function () { ui = { id: idOf(this), mode: 'rename' }; showError(''); renderManager(); });
    $list.on('click', '.label-delete', function () { ui = { id: idOf(this), mode: 'delete' }; showError(''); renderManager(); });
    $list.on('click', '.label-cancel', function () { ui = null; showError(''); renderManager(); });
    $list.on('click', '.label-confirm-delete', function () { deleteLabel(idOf(this)); });
    $list.on('click', '.label-save', function () {
        renameLabel(idOf(this), String($(this).siblings('.label-rename-input').val() || '').trim());
    });
    $list.on('keydown', '.label-rename-input', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            renameLabel(idOf(this), String($(this).val() || '').trim());
        } else if (e.key === 'Escape') {
            e.stopPropagation(); // không đóng cả modal
            ui = null;
            renderManager();
        }
    });

    $('#labelsModal').on('show.bs.modal', () => { ui = null; showError(''); renderManager(); });
    $('#labelsModal').on('shown.bs.modal', () => $input.trigger('focus'));

    // ---------------------------------------------------------------- bộ chọn nhãn của note

    function pickerSummary($picker) {
        const n = $picker.find('input:checked').length;
        $picker.find('[data-label-picker-summary]').text(n ? `Labels (${n})` : 'Labels');
    }

    function buildPickerMenu($picker, checked) {
        const $menu = $picker.find('[data-label-picker-menu]').empty();

        if (!labels.length) {
            $menu.append($('<p class="label-picker-empty">').text('No labels yet. Create one under "Manage labels".'));
            return;
        }

        labels.forEach((label) => {
            $menu.append(
                $('<label class="label-picker-item">').append(
                    $('<input type="checkbox">').val(label.id).prop('checked', checked.includes(label.id)),
                    $('<span>').text(label.name)
                )
            );
        });
    }

    function refreshPickers() {
        $('[data-label-picker]').each(function () {
            const $picker = $(this);
            // Giữ nguyên các nhãn đang tick, bỏ nhãn vừa bị xóa
            const checked = $picker.find('input:checked').map((_, el) => Number(el.value)).get();
            buildPickerMenu($picker, checked);
            pickerSummary($picker);
        });
    }

    $(document).on('change', '[data-label-picker] input[type="checkbox"]', async function () {
        const $input = $(this);
        const $picker = $input.closest('[data-label-picker]');
        const noteId = $picker.data('note-id');
        const ids = $picker.find('input:checked').map((_, el) => Number(el.value)).get();

        try {
            const { data } = await window.axios.put(`/notes/${noteId}/labels`, { label_ids: ids });
            pickerSummary($picker);
            document.dispatchEvent(new CustomEvent('note:labels-changed', { detail: { noteId, labels: data.labels } }));
        } catch (error) {
            $input.prop('checked', !$input.prop('checked')); // trả lại trạng thái cũ
            pickerSummary($picker);
            window.alert(errorMessage(error));
        }
    });

    $('[data-label-picker]').each(function () { pickerSummary($(this)); });

    renderManager();
});
