<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OfflineCapabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_offline_feed_contains_only_unprotected_notes_and_their_images(): void
    {
        $user = User::factory()->create();
        $note = $user->notes()->create([
            'title' => 'Offline note',
            'content' => 'Available without a connection',
        ]);
        $image = $note->images()->create(['path' => 'note-images/example.jpg']);
        $protected = $user->notes()->create([
            'title' => 'Private note',
            'content' => 'Do not cache this content',
            'password' => Hash::make('secret'),
        ]);

        $response = $this->actingAs($user)->getJson('/notes/offline');

        $response->assertOk()
            ->assertJsonCount(1, 'notes')
            ->assertJsonPath('notes.0.id', $note->id)
            ->assertJsonPath('notes.0.images.0.id', $image->id)
            ->assertJsonMissing(['id' => $protected->id])
            ->assertJsonMissing(['content' => 'Do not cache this content']);
    }

    public function test_offline_feed_requires_authentication(): void
    {
        $this->getJson('/notes/offline')->assertUnauthorized();
    }

    public function test_offline_page_requires_authentication(): void
    {
        $this->get('/offline')->assertRedirect(route('login'));
    }

    public function test_server_health_endpoint_is_available_for_offline_detection(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_home_page_exposes_offline_status_and_note_sync_controls(): void
    {
        $user = User::factory()->create();
        $note = $user->notes()->create([
            'title' => 'Cached note',
            'content' => 'Available on the home screen offline',
        ]);

        $this->actingAs($user)
            ->get('/home')
            ->assertOk()
            ->assertSee('<html lang="en"', false)
            ->assertSee('id="offlineStatus"', false)
            ->assertSee('id="syncOfflineNotes"', false)
            ->assertSee('data-offline-local-id="note-'.$note->id.'"', false)
            ->assertSee('class="note-sync-status" hidden', false)
            ->assertSee('Not synced');
    }

    public function test_offline_home_cache_masks_password_protected_note_content(): void
    {
        $user = User::factory()->create();
        $note = $user->notes()->create([
            'title' => 'Private title',
            'content' => 'Private content',
            'password' => Hash::make('secret'),
        ]);

        $this->actingAs($user)
            ->withSession(['unlocked_note_passwords' => [$note->id]])
            ->get('/home?offline-cache=1')
            ->assertOk()
            ->assertSee('Locked Note')
            ->assertDontSee('Private title')
            ->assertDontSee('Private content');
    }

    public function test_home_page_does_not_render_images_for_password_protected_notes(): void
    {
        $user = User::factory()->create();
        $note = $user->notes()->create([
            'title' => 'Private note',
            'content' => 'Private content',
            'password' => Hash::make('secret'),
        ]);
        $note->images()->create(['path' => 'note-images/private.jpg']);

        $this->actingAs($user)
            ->get('/home')
            ->assertOk()
            ->assertDontSee(asset('storage/note-images/private.jpg'));
    }
}
