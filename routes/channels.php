<?php

use App\Models\Note;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('note.{noteId}', function ($user, $noteId) {
    $note = Note::find($noteId);

    return $note !== null && $note->canBeViewedBy($user);
});
