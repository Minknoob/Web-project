<?php

namespace App\Models\Concerns;

use App\Models\Label;
use App\Models\NoteShare;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * TV1 sở hữu. Model Note (TV2) chỉ cần `use HasLabelsAndShares;`.
 * Cung cấp: nhãn, chia sẻ và các hàm kiểm tra quyền truy cập note.
 */
trait HasLabelsAndShares
{
    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(Label::class, 'note_label');
    }

    public function shares(): HasMany
    {
        return $this->hasMany(NoteShare::class);
    }

    /** $note->is_shared – dùng để hiện icon "đã chia sẻ" ở grid và list. */
    public function getIsSharedAttribute(): bool
    {
        if ($this->relationLoaded('shares')) {
            return $this->shares->isNotEmpty();
        }

        if (array_key_exists('shares_count', $this->attributes)) {
            return (int) $this->attributes['shares_count'] > 0;
        }

        return $this->shares()->exists();
    }

    /** Lọc note theo danh sách id nhãn (note có ÍT NHẤT MỘT nhãn được chọn). */
    public function scopeFilterByLabels(Builder $query, ?array $labelIds): Builder
    {
        $ids = array_values(array_filter(array_map('intval', $labelIds ?? [])));

        if (empty($ids)) {
            return $query;
        }

        return $query->whereHas('labels', fn (Builder $q) => $q->whereIn('labels.id', $ids));
    }

    /** Note của chính user + note được chia sẻ cho user. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user) {
            $q->where('user_id', $user->id)
                ->orWhereHas('shares', fn (Builder $s) => $s->where('shared_with_user_id', $user->id));
        });
    }

    public function isOwnedBy(User $user): bool
    {
        return (int) $this->user_id === (int) $user->id;
    }

    /** 'owner' | 'edit' | 'read' | null (không có quyền) */
    public function permissionFor(User $user): ?string
    {
        if ($this->isOwnedBy($user)) {
            return 'owner';
        }

        return $this->shares()
            ->where('shared_with_user_id', $user->id)
            ->value('permission');
    }

    public function canBeViewedBy(User $user): bool
    {
        return $this->permissionFor($user) !== null;
    }

    /** Chủ note hoặc người được chia sẻ quyền 'edit'. */
    public function canBeEditedBy(User $user): bool
    {
        return in_array($this->permissionFor($user), ['owner', 'edit'], true);
    }
}
