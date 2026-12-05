<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Mockery;
use Tests\TestCase;

class AccountRubricTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_sends_an_activation_link_and_the_signed_link_activates_the_account(): void
    {
        Notification::fake();

        $this->post('/register', [
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'Strong@Pass123',
            'password_confirmation' => 'Strong@Pass123',
        ])->assertRedirect(route('home'));

        $user = User::where('email', 'new@example.com')->firstOrFail();
        Notification::assertSentTo($user, VerifyEmail::class);

        $this->actingAs($user)
            ->get('/home')
            ->assertOk()
            ->assertSee('Your email is not verified yet');

        $activationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(30),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())]
        );

        $this->get($activationUrl)->assertRedirect(route('home'));
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->get('/home')->assertDontSee('Your email is not verified yet');
    }

    public function test_unverified_user_can_resend_verification_email_from_home(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->from('/home')
            ->post(route('verification.send'))
            ->assertRedirect('/home')
            ->assertSessionHas('success', 'Verification link sent!');

        Notification::assertSentTo($user, VerifyEmail::class);

        $this->get('/home')
            ->assertOk()
            ->assertSee('Resend email')
            ->assertSee('data-auto-dismiss="5000"', false);
    }

    public function test_registration_shows_an_error_when_verification_mail_cannot_be_sent(): void
    {
        $dispatcher = Mockery::mock(NotificationDispatcher::class);
        $dispatcher->shouldReceive('send')
            ->once()
            ->andThrow(new \RuntimeException('SMTP unavailable'));
        $this->app->instance(NotificationDispatcher::class, $dispatcher);

        $this->post('/register', [
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'Strong@Pass123',
            'password_confirmation' => 'Strong@Pass123',
        ])
            ->assertRedirect(route('home'))
            ->assertSessionHasErrors('email')
            ->assertSessionMissing('success');

        $this->assertAuthenticated();
    }

    public function test_login_and_logout_complete_the_account_session_flow(): void
    {
        $user = User::factory()->create(['password' => Hash::make('Strong@Pass123')]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'Strong@Pass123',
        ])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_password_reset_uses_email_token_and_does_not_log_the_user_in(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status');
        Notification::assertSentTo($user, ResetPassword::class);

        $token = Password::createToken($user);
        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewStrong@Pass123',
            'password_confirmation' => 'NewStrong@Pass123',
        ])->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertTrue(Hash::check('NewStrong@Pass123', $user->fresh()->password));

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'NewStrong@Pass123',
        ])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_profile_can_be_viewed_edited_and_email_change_resets_verification(): void
    {
        Notification::fake();
        $user = User::factory()->create([
            'name' => 'Before',
            'email' => 'before@example.com',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertSee('class="notes-app"', false)
            ->assertSee('class="notes-section profile-page"', false)
            ->assertSee('data-toggle-profile-edit="name"', false)
            ->assertSee('before@example.com')
            ->assertSee('User avatar');

        $this->put('/profile', [
            'name' => 'After',
            'email' => 'after@example.com',
        ])->assertRedirect();

        $user->refresh();
        $this->assertSame('After', $user->name);
        $this->assertSame('after@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_profile_avatar_can_be_uploaded_and_removed(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/profile/avatar', [
                'avatar' => $this->fakePng('avatar.png'),
            ])
            ->assertRedirect();

        $path = $user->fresh()->avatar;
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);

        $this->delete('/profile/avatar')->assertRedirect();
        $this->assertNull($user->fresh()->avatar);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_user_can_change_password_after_entering_the_current_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('OldStrong@123')]);

        $this->actingAs($user)
            ->put('/profile/password', [
                'current_password' => 'wrong-password',
                'password' => 'NewStrong@123',
                'password_confirmation' => 'NewStrong@123',
            ])
            ->assertSessionHasErrors('current_password');

        $this->put('/profile/password', [
            'current_password' => 'OldStrong@123',
            'password' => 'NewStrong@123',
            'password_confirmation' => 'NewStrong@123',
        ])->assertRedirect();

        $this->assertTrue(Hash::check('NewStrong@123', $user->fresh()->password));
    }

    public function test_font_color_and_theme_preferences_are_saved_and_validated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->putJson('/preferences', [
                'font_size' => 'large',
                'note_color' => 'blue',
                'theme' => 'light',
            ])
            ->assertOk()
            ->assertJsonPath('font_size', 'large')
            ->assertJsonPath('note_color', 'blue')
            ->assertJsonPath('theme', 'light');

        $this->assertSame('large', $user->fresh()->preferenceValues()['font_size']);

        $this->putJson('/preferences', ['theme' => 'ultraviolet'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme');
    }

    private function fakePng(string $name): UploadedFile
    {
        $contents = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAIAAACQd1PeAAAADUlEQVR4nGP4z8AAAAMBAQDJ/pLvAAAAAElFTkSuQmCC'
        );

        return UploadedFile::fake()->createWithContent($name, $contents);
    }
}
