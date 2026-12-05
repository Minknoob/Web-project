<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LabelManagementRubricTest extends TestCase
{
    use RefreshDatabase;

    public function test_labels_can_be_listed_created_renamed_and_deleted_without_deleting_notes(): void
    {
        $user = User::factory()->create();
        $note = $user->notes()->create(['title' => 'Keep note', 'content' => 'Content']);

        $created = $this->actingAs($user)
            ->postJson('/labels', ['name' => 'Work'])
            ->assertCreated()
            ->assertJsonPath('labels.0.name', 'Work');

        $labelId = $created->json('labels.0.id');
        $this->getJson('/labels')
            ->assertOk()
            ->assertJsonFragment(['id' => $labelId, 'name' => 'Work']);

        $this->putJson("/notes/{$note->id}/labels", ['label_ids' => [$labelId]])
            ->assertOk();
        $this->putJson("/labels/{$labelId}", ['name' => 'Projects'])
            ->assertOk()
            ->assertJsonFragment(['id' => $labelId, 'name' => 'Projects']);

        $this->assertSame('Projects', $note->fresh()->labels()->firstOrFail()->name);

        $this->deleteJson("/labels/{$labelId}")->assertOk();
        $this->assertDatabaseHas('notes', ['id' => $note->id]);
        $this->assertDatabaseMissing('note_label', [
            'note_id' => $note->id,
            'label_id' => $labelId,
        ]);
    }

    public function test_users_cannot_manage_another_users_label(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $label = $owner->labels()->create(['name' => 'Private label']);

        $this->actingAs($otherUser)
            ->putJson("/labels/{$label->id}", ['name' => 'Stolen'])
            ->assertForbidden();

        $this->deleteJson("/labels/{$label->id}")->assertForbidden();
        $this->assertSame('Private label', $label->fresh()->name);
    }

    public function test_home_filters_notes_by_selected_labels(): void
    {
        $user = User::factory()->create();
        $work = $user->labels()->create(['name' => 'Work']);
        $personal = $user->labels()->create(['name' => 'Personal']);

        $workNote = $user->notes()->create(['title' => 'Work Note', 'content' => 'Alpha']);
        $workNote->labels()->attach($work->id);

        $personalNote = $user->notes()->create(['title' => 'Personal Note', 'content' => 'Beta']);
        $personalNote->labels()->attach($personal->id);

        $this->actingAs($user)
            ->get('/home?labels[]=' . $work->id)
            ->assertOk()
            ->assertSee('Work Note')
            ->assertDontSee('Personal Note');
    }
}
