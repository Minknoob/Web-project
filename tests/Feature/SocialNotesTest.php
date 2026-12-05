<?php

namespace Tests\Feature;

use App\Models\Note;
use App\Models\NoteShare;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SocialNotesTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_assign_labels_and_filter_the_notes_list(): void
    {
        $owner = User::factory()->create();
        $note = $owner->notes()->create(['title' => 'Tagged note', 'content' => 'Keep this']);
        $owner->notes()->create(['title' => 'Other note', 'content' => 'Do not show']);
        $label = $owner->labels()->create(['name' => 'Work']);

        $this->actingAs($owner)
            ->putJson("/notes/{$note->id}/labels", ['label_ids' => [$label->id]])
            ->assertOk()
            ->assertJsonPath('labels.0.id', $label->id);

        $this->get('/home?labels%5B%5D='.$label->id)
            ->assertOk()
            ->assertSee('Tagged note')
            ->assertDontSee('Other note');
    }

    public function test_shared_note_access_respects_read_and_edit_permissions(): void
    {
        Notification::fake();

        $owner = User::factory()->create();
        $recipient = User::factory()->create();
        $note = $owner->notes()->create(['title' => 'Shared note', 'content' => 'Original']);

        $this->actingAs($owner)
            ->postJson("/notes/{$note->id}/shares", [
                'emails' => [$recipient->email],
                'permission' => NoteShare::READ,
            ])
            ->assertCreated();

        $share = NoteShare::query()->where('note_id', $note->id)->firstOrFail();

        $this->actingAs($recipient)
            ->get('/shared')
            ->assertOk()
            ->assertSee('Shared note');

        $this->actingAs($recipient)
            ->get("/notes/{$note->id}")
            ->assertOk()
            ->assertSee('Original');

        $this->actingAs($recipient)
            ->putJson("/notes/{$note->id}", ['title' => 'Changed', 'content' => 'Not allowed'])
            ->assertForbidden();

        $this->actingAs($owner)
            ->putJson("/notes/{$note->id}/shares/{$share->id}", ['permission' => NoteShare::EDIT])
            ->assertOk();

        $this->actingAs($recipient)
            ->putJson("/notes/{$note->id}", ['title' => 'Changed', 'content' => 'Edited by collaborator'])
            ->assertOk();

        $this->assertDatabaseHas('notes', [
            'id' => $note->id,
            'content' => 'Edited by collaborator',
        ]);
    }
}
