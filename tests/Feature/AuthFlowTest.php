<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_visiting_root_sees_the_index_page(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertViewIs('index');
    }

    public function test_logged_in_user_visiting_root_is_redirected_to_home(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertRedirect(route('home'));
    }

    public function test_guest_cannot_open_notes_page(): void
    {
        $this->get('/home')->assertRedirect(route('login'));
    }

    public function test_login_page_is_available_to_guests(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('class="btn btn-gc-primary w-100 rounded-3 py-2 fw-bold submit"', false);
    }

    public function test_registration_and_password_forms_mark_submit_buttons_for_loading_feedback(): void
    {
        $this->get('/register')
            ->assertOk()
            ->assertSee('class="btn btn-gc-primary w-100 rounded-3 py-2 fw-bold submit"', false);

        $this->get('/forgot-password')
            ->assertOk()
            ->assertSee('class="btn btn-gc-primary w-100 rounded-3 py-2 fw-bold submit"', false);

        $this->get('/reset-password/test-token')
            ->assertOk()
            ->assertSee('class="btn btn-gc-primary w-100 rounded-3 py-2 fw-bold submit"', false);
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong'])
                ->assertRedirect('/login');
        }

        $this->from('/login')->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong'])
            ->assertRedirect('/login');

        $this->assertStringContainsString('Too many', session('errors')->first('password'));
    }

    public function test_registration_logs_the_user_in_and_hashes_the_password(): void
    {
        $this->post('/register', [
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'Abcd@1234',
            'password_confirmation' => 'Abcd@1234',
        ])->assertRedirect(route('home'));

        $this->assertAuthenticated();

        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertNotSame('Abcd@1234', $user->password);
        $this->assertTrue(password_verify('Abcd@1234', $user->password));
        $this->assertNull($user->email_verified_at);
    }
}
