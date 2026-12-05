<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NoteManagementRubricTest extends TestCase
{
    use RefreshDatabase;

    public function test_note_can_be_created_updated_and_deleted_through_the_notes_api(): void
    {
        $user = User::factory()->create();

        $created = $this->actingAs($user)
            ->postJson('/notes', ['title' => 'First title', 'content' => 'First content'])
            ->assertCreated()
            ->assertJsonPath('note.title', 'First title');

        $noteId = $created->json('note.id');

        $this->putJson("/notes/{$noteId}", [
            'title' => 'Updated title',
            'content' => 'Updated content',
        ])->assertOk()->assertJsonPath('note.content', 'Updated content');

        $this->deleteJson("/notes/{$noteId}")
            ->assertOk()
            ->assertJsonPath('message', 'Note deleted.');

        $this->assertDatabaseMissing('notes', ['id' => $noteId]);
    }

    public function test_empty_notes_are_rejected_and_another_user_cannot_edit_or_delete_them(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $note = $owner->notes()->create(['title' => 'Private', 'content' => 'Owner content']);

        $this->actingAs($owner)
            ->postJson('/notes', ['title' => ' ', 'content' => ''])
            ->assertUnprocessable();

        $this->actingAs($otherUser)
            ->putJson("/notes/{$note->id}", ['title' => 'Changed', 'content' => 'Changed'])
            ->assertForbidden();

        $this->deleteJson("/notes/{$note->id}")->assertForbidden();
        $this->assertSame('Owner content', $note->fresh()->content);
    }

    public function test_notes_without_a_title_render_an_empty_title(): void
    {
        $user = User::factory()->create();
        $user->notes()->create(['title' => null, 'content' => 'Content without a title']);

        $this->actingAs($user)
            ->get('/home')
            ->assertOk()
            ->assertSee('<h3 class="note-title"></h3>', false)
            ->assertDontSee('Untitled note')
            ->assertDontSee('(Untitled)');
    }

    public function test_note_editor_uses_english_copy(): void
    {
        $user = User::factory()->create();
        $note = $user->notes()->create(['title' => 'English note', 'content' => 'Note content']);

        $this->actingAs($user)
            ->get(route('notes.show', $note))
            ->assertOk()
            ->assertSee('<html lang="en"', false)
            ->assertSee('Back')
            ->assertSee('placeholder="Title"', false)
            ->assertSee('placeholder="Start writing..."', false)
            ->assertSee('Auto-save');
    }

    public function test_updating_a_note_to_have_no_title_keeps_the_title_empty(): void
    {
        $user = User::factory()->create();
        $note = $user->notes()->create(['title' => 'Existing title', 'content' => 'Note content']);

        $this->actingAs($user)
            ->putJson("/notes/{$note->id}", ['title' => '', 'content' => 'Note content'])
            ->assertOk()
            ->assertJsonPath('note.title', '');

        $this->assertSame('', $note->fresh()->title);
    }

    public function test_pins_are_toggled_and_newer_pins_appear_first(): void
    {
        $user = User::factory()->create();
        $first = $user->notes()->create(['title' => 'First pinned', 'content' => 'A']);

        $this->actingAs($user)
            ->postJson("/notes/{$first->id}/pin")
            ->assertOk()
            ->assertJsonPath('pinned', true);

        $this->travelTo(now()->addMinute());
        $second = $user->notes()->create(['title' => 'Second pinned', 'content' => 'B']);
        $this->postJson("/notes/{$second->id}/pin")->assertJsonPath('pinned', true);

        $response = $this->get('/home')->assertOk();
        $firstPosition = strpos($response->getContent(), 'data-note-id="'.$first->id.'"');
        $secondPosition = strpos($response->getContent(), 'data-note-id="'.$second->id.'"');
        $this->assertNotFalse($firstPosition);
        $this->assertNotFalse($secondPosition);
        $this->assertLessThan($firstPosition, $secondPosition);

        $this->postJson("/notes/{$first->id}/pin")
            ->assertOk()
            ->assertJsonPath('pinned', false);
        $this->assertNull($first->fresh()->pinned_at);
    }

    public function test_notes_page_exposes_grid_list_delete_confirmation_and_autosave_without_save_button(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get('/home')->assertOk();

        $response->assertSee('data-view="grid"', false)
            ->assertSee('data-view="list"', false)
            ->assertSee('id="deleteModal"', false)
            ->assertSee('Delete this note?')
            ->assertSee('id="editorModal"', false)
            ->assertSee('id="autosaveStatus"', false)
            ->assertDontSee('id="saveNote"', false);

        $script = file_get_contents(resource_path('js/home.js'));
        $this->assertIsString($script);
        $this->assertStringContainsString('window.setTimeout(autosaveNote, 1000)', $script);
        $this->assertStringContainsString('axios.post($(\'meta[name="note-store-url"]\')', $script);
        $this->assertStringContainsString('axios.put(editingNote.updateUrl', $script);
    }
}
