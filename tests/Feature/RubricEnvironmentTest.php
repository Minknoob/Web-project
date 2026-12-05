<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RubricEnvironmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_note_interface_exposes_accessible_controls_and_user_preferences(): void
    {
        $user = \App\Models\User::factory()->create();

        $this->actingAs($user)
            ->get('/home')
            ->assertOk()
            ->assertSee('aria-label="Note view options"', false)
            ->assertSee('aria-label="Show in grid view"', false)
            ->assertSee('aria-label="Show in list view"', false)
            ->assertSee('id="themeToggle"', false)
            ->assertSee('role="status"', false);

        $this->get('/preferences')
            ->assertOk()
            ->assertSee('font_size')
            ->assertSee('note_color')
            ->assertSee('theme');
    }

    public function test_note_styles_define_mobile_tablet_and_large_screen_breakpoints(): void
    {
        $styles = file_get_contents(resource_path('sass/home.scss'));
        $this->assertIsString($styles);
        $this->assertStringContainsString('@media (max-width: 1280px)', $styles);
        $this->assertStringContainsString('@media (max-width: 991.98px)', $styles);
        $this->assertStringContainsString('@media (max-width: 767.98px)', $styles);
        $this->assertStringContainsString('@media (prefers-reduced-motion: reduce)', $styles);
    }

    public function test_offline_page_and_assets_include_service_worker_indexeddb_and_sync_queue(): void
    {
        $this->actingAs(\App\Models\User::factory()->create())
            ->get('/offline')
            ->assertOk()
            ->assertSee('Offline Notes')
            ->assertSee('syncNotes', false);

        $serviceWorker = file_get_contents(public_path('sw.js'));
        $offlineNotes = file_get_contents(resource_path('js/offline-notes.js'));
        $this->assertIsString($serviceWorker);
        $this->assertIsString($offlineNotes);
        $this->assertStringContainsString('addEventListener(\'install\'', $serviceWorker);
        $this->assertStringContainsString('addEventListener(\'fetch\'', $serviceWorker);
        $this->assertStringContainsString('cachePage(cache, HOME_URL + \'?offline-cache=1\', HOME_URL)', $serviceWorker);
        $this->assertStringContainsString('indexedDB.open', $offlineNotes);
        $this->assertStringContainsString('pendingSync', $offlineNotes);
        $this->assertStringContainsString('syncOfflineNotes', $offlineNotes);
    }

    public function test_docker_compose_contains_an_https_reverse_proxy_profile(): void
    {
        $compose = file_get_contents(base_path('docker-compose.yml'));
        $caddy = file_get_contents(base_path('docker/Caddyfile'));

        $this->assertIsString($compose);
        $this->assertIsString($caddy);
        $this->assertStringContainsString('app:', $compose);
        $this->assertStringContainsString('reverb:', $compose);
        $this->assertStringContainsString('profiles: ["https"]', $compose);
        $this->assertStringContainsString('reverse_proxy app:80', $caddy);
        $this->assertStringContainsString('{$DOMAIN:localhost}', $caddy);
    }
}
