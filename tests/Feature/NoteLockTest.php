<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class NoteLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_enable_change_and_remove_note_password(): void
    {
        $user = User::factory()->create();
        $note = $user->notes()->create([
            'title' => 'Private',
            'content' => 'Secret',
        ]);

        $this->actingAs($user)
            ->postJson("/notes/{$note->id}/lock", [
                'password' => 'secret1',
                'password_confirmation' => 'secret1',
            ])
            ->assertOk();

        $note->refresh();
        $this->assertNotNull($note->password);
        $this->assertTrue(Hash::check('secret1', $note->password));

        $this->actingAs($user)
            ->putJson("/notes/{$note->id}/lock", [
                'old_password' => 'secret1',
                'password' => 'secret2',
                'password_confirmation' => 'secret2',
            ])
            ->assertOk();

        $note->refresh();
        $this->assertTrue(Hash::check('secret2', $note->password));

        $this->actingAs($user)
            ->deleteJson("/notes/{$note->id}/lock", ['password' => 'secret2'])
            ->assertOk();

        $this->assertNull($note->fresh()->password);
    }

    public function test_locked_note_is_hidden_until_password_is_verified(): void
    {
        $user = User::factory()->create();
        $note = $user->notes()->create([
            'title' => 'Private',
            'content' => 'Very secret',
            'password' => Hash::make('secret1'),
        ]);

        $this->actingAs($user)
            ->getJson("/notes/{$note->id}")
            ->assertStatus(423);

        $this->actingAs($user)
            ->putJson("/notes/{$note->id}", [
                'title' => 'Changed',
                'content' => 'Changed',
            ])
            ->assertStatus(423);

        $this->actingAs($user)
            ->postJson("/notes/{$note->id}/unlock-check", ['password' => 'wrong'])
            ->assertUnprocessable();

        $this->actingAs($user)
            ->postJson("/notes/{$note->id}/unlock-check", ['password' => 'secret1'])
            ->assertOk();

        $this->actingAs($user)
            ->getJson("/notes/{$note->id}")
            ->assertOk()
            ->assertJsonFragment([
                'title' => 'Private',
                'content' => 'Very secret',
            ]);
    }

    public function test_closing_view_clears_unlock_and_requires_password_again(): void
    {
        $user = User::factory()->create();
        $note = $user->notes()->create([
            'title' => 'Private',
            'content' => 'Very secret',
            'password' => Hash::make('secret1'),
        ]);

        $this->actingAs($user)
            ->postJson("/notes/{$note->id}/unlock-check", ['password' => 'secret1'])
            ->assertOk();

        $this->actingAs($user)
            ->getJson("/notes/{$note->id}")
            ->assertOk();

        $this->actingAs($user)
            ->postJson("/notes/{$note->id}/unlock-session/clear")
            ->assertOk();

        $this->actingAs($user)
            ->getJson("/notes/{$note->id}")
            ->assertStatus(423);
    }

    public function test_other_user_cannot_manage_note_password(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $note = $owner->notes()->create([
            'title' => 'Private',
            'content' => 'Secret',
        ]);

        $this->actingAs($other)
            ->postJson("/notes/{$note->id}/lock", [
                'password' => 'secret1',
                'password_confirmation' => 'secret1',
            ])
            ->assertForbidden();
    }

    public function test_changing_note_password_requires_correct_current_password_and_relocks_note(): void
    {
        $user = User::factory()->create();
        $note = $user->notes()->create([
            'title' => 'Private',
            'content' => 'Secret',
            'password' => Hash::make('oldpass'),
        ]);

        $this->actingAs($user)
            ->postJson("/notes/{$note->id}/unlock-check", ['password' => 'oldpass'])
            ->assertOk();

        $this->actingAs($user)
            ->putJson("/notes/{$note->id}/lock", [
                'old_password' => 'wrongpass',
                'password' => 'newpass1',
                'password_confirmation' => 'newpass1',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('old_password');

        $this->actingAs($user)
            ->putJson("/notes/{$note->id}/lock", [
                'old_password' => 'oldpass',
                'password' => 'newpass1',
                'password_confirmation' => 'newpass1',
            ])
            ->assertOk()
            ->assertJsonPath('has_password', true);

        $this->assertTrue(Hash::check('newpass1', $note->fresh()->password));
        $this->actingAs($user)->getJson("/notes/{$note->id}")->assertStatus(423);
    }
}
