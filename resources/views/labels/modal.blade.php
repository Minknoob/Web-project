{{-- Modal quản lý nhãn (TV1): xem, thêm, đổi tên, xóa. Được layouts/notes.blade.php nhúng sẵn. --}}
<div class="modal fade" id="labelsModal" tabindex="-1" aria-labelledby="labelsModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content editor-modal">
            <div class="modal-header">
                <span class="editor-kicker" id="labelsModalTitle"><i class="bi bi-tags"></i> MANAGE LABELS</span>
                <button type="button" class="icon-button" data-bs-dismiss="modal" aria-label="Close"><i class="bi bi-x-lg"></i></button>
            </div>

            <div class="modal-body">
                <div class="label-add" role="group" aria-label="Add a new label">
                    <label class="visually-hidden" for="newLabelName">New label name</label>
                    <input class="label-input" id="newLabelName" type="text" maxlength="50"
                           placeholder="New label name" autocomplete="off">
                    <button class="button-primary" type="button" id="addLabelBtn">Add</button>
                </div>

                <div class="label-error d-none" id="labelError" role="alert"></div>

                <ul class="label-manager" id="labelManagerList" aria-live="polite"></ul>
                <p class="label-manager-empty d-none" id="labelManagerEmpty">You don't have any labels yet. Add your first one.</p>
            </div>
        </div>
    </div>
</div>

{{-- Dữ liệu nhãn ban đầu cho labels.js (tránh một lần gọi API khi mở modal) --}}
<script type="application/json" id="initialLabels">@json($labels->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'notes_count' => $l->notes_count])->values(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
