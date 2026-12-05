<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NoteShare extends Model
{
    public const READ = 'read';
    public const EDIT = 'edit';
    public const PERMISSIONS = [self::READ, self::EDIT];

    protected $fillable = ['note_id', 'shared_with_user_id', 'permission'];

    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shared_with_user_id');
    }
}
