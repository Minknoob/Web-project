{{-- Modal chia sẻ note (TV1). TV2 nhúng trong màn hình sửa note:
     @include('shares.modal', ['note' => $note])
     Nút mở: data-bs-toggle="modal" data-bs-target="#shareModal". Chỉ chủ note mới thấy. --}}
@if ($note->isOwnedBy(auth()->user()))
<div class="modal fade" id="shareModal" tabindex="-1" aria-labelledby="shareModalTitle" aria-hidden="true"
     data-share-modal data-note-id="{{ $note->id }}" data-locked="{{ $note->has_password ? '1' : '0' }}">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
        <div class="modal-content editor-modal">
            <div class="modal-header">
                <span class="editor-kicker" id="shareModalTitle"><i class="bi bi-people"></i> SHARE NOTE</span>
                <button type="button" class="icon-button" data-bs-dismiss="modal" aria-label="Close"><i class="bi bi-x-lg"></i></button>
            </div>

            <div class="modal-body">
                @if ($note->has_password)
                    <div class="label-error" role="alert">This note is password-protected. Turn off the lock before sharing.</div>
                @endif

                <form class="share-form" data-share-form novalidate>
                    <label class="share-label" for="shareEmails">Recipient email (separate several with commas)</label>
                    <textarea class="label-input" id="shareEmails" rows="2" placeholder="ten@example.com, ban@example.com"
                              @disabled($note->has_password)></textarea>

                    <div class="share-row">
                        <label class="visually-hidden" for="sharePermission">Permission</label>
                        <select class="label-input" id="sharePermission" @disabled($note->has_password)>
                            <option value="read">Read only</option>
                            <option value="edit">Can edit</option>
                        </select>
                        <button class="button-primary" type="submit" @disabled($note->has_password)>Share</button>
                    </div>
                </form>

                <div class="label-error d-none" data-share-error role="alert"></div>
                <div class="share-success d-none" data-share-success role="status"></div>

                <h3 class="share-heading">Shared with</h3>
                <ul class="share-list" data-share-list aria-live="polite"></ul>
                <p class="label-manager-empty d-none" data-share-empty>This note hasn't been shared with anyone yet.</p>
            </div>
        </div>
    </div>
</div>
@endif
