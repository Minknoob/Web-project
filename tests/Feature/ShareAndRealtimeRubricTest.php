<?php

namespace Tests\Feature;

use App\Events\NoteContentChanged;
use App\Models\NoteShare;
use App\Models\User;
use App\Notifications\NoteSharedNotification;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ShareAndRealtimeRubricTest extends TestCase
{
    use RefreshDatabase;

    public function test_sharing_notifies_registered_recipients_and_revocation_removes_access(): void
    {
        Notification::fake();
        $owner = User::factory()->create();
        $recipient = User::factory()->create();
        $note = $owner->notes()->create(['title' => 'Shared plan', 'content' => 'Details']);

        $this->actingAs($owner)
            ->postJson("/notes/{$note->id}/shares", [
                'emails' => [$recipient->email],
                'permission' => NoteShare::READ,
            ])
            ->assertCreated()
            ->assertJsonPath('shares.0.permission', NoteShare::READ);

        Notification::assertSentTo($recipient, NoteSharedNotification::class);
        $share = NoteShare::query()->where('note_id', $note->id)->firstOrFail();

        $this->actingAs($recipient)
            ->get('/shared')
            ->assertOk()
            ->assertSee('Shared plan');

        $this->actingAs($owner)
            ->deleteJson("/notes/{$note->id}/shares/{$share->id}")
            ->assertOk()
            ->assertJsonPath('shares', []);

        $this->actingAs($recipient)
            ->get("/notes/{$note->id}")
            ->assertForbidden();
    }

    public function test_sharing_rejects_emails_without_an_existing_account(): void
    {
        $owner = User::factory()->create();
        $note = $owner->notes()->create(['title' => 'Private', 'content' => 'Content']);

        $this->actingAs($owner)
            ->postJson("/notes/{$note->id}/shares", [
                'emails' => ['unknown@example.com'],
                'permission' => NoteShare::EDIT,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('emails');

        $this->assertDatabaseCount('note_shares', 0);
    }

    public function test_realtime_events_include_note_changes_and_only_editors_can_broadcast(): void
    {
        $owner = User::factory()->create();
        $editor = User::factory()->create();
        $reader = User::factory()->create();
        $note = $owner->notes()->create(['title' => 'Before', 'content' => 'Original']);
        $note->shares()->create([
            'shared_with_user_id' => $editor->id,
            'permission' => NoteShare::EDIT,
        ]);
        $note->shares()->create([
            'shared_with_user_id' => $reader->id,
            'permission' => NoteShare::READ,
        ]);

        $event = new NoteContentChanged($note->id, 'After', 'Updated', $editor->id, $editor->name);
        $this->assertSame('note.updated', $event->broadcastAs());
        $this->assertSame([
            'noteId' => $note->id,
            'title' => 'After',
            'content' => 'Updated',
            'fromUserId' => $editor->id,
            'fromName' => $editor->name,
        ], $event->broadcastWith());
        $this->assertInstanceOf(PrivateChannel::class, $event->broadcastOn()[0]);

        $this->actingAs($editor)
            ->postJson("/notes/{$note->id}/broadcast", [
                'title' => 'After',
                'content' => 'Updated',
            ])
            ->assertNoContent();

        $this->actingAs($reader)
            ->postJson("/notes/{$note->id}/broadcast", [
                'title' => 'Unauthorized',
                'content' => 'Unauthorized',
            ])
            ->assertForbidden();
    }
}
