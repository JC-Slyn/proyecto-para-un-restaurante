<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemeAppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_layout_has_explicit_sun_and_moon_controls(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('data-theme="dark"', false)
            ->assertSee('data-theme-choice="light"', false)
            ->assertSee('data-theme-choice="dark"', false)
            ->assertSee('Activar modo claro')
            ->assertSee('Activar modo oscuro')
            ->assertSee('name="darkreader-lock"', false)
            ->assertSee('pollos-soffy-theme');
    }

    public function test_login_does_not_inherit_dashboard_theme_switcher(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('data-theme-choice', false);
    }
}
