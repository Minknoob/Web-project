<?php

namespace App\Models;

use App\Models\Concerns\HasLabelsAndShares;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Note extends Model
{
    use HasFactory, HasLabelsAndShares;

    protected $fillable = [
        'title',
        'content',
        'is_pinned',
        'pinned_at',
        'password',
    ];

    protected $hidden = ['password'];

    protected $appends = ['has_password'];

    protected function casts(): array
    {
        return [
            'is_pinned' => 'boolean',
            'pinned_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(NoteImage::class);
    }

    public function getHasPasswordAttribute(): bool
    {
        return $this->password !== null;
    }
}
