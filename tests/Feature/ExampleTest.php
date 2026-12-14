<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_login_page_is_available(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSeeFormatted('Bienvenido')
            ->assertSeeFormatted('Acceso del personal')
            ->assertSeeFormatted('data-target="password"', false)
            ->assertSeeFormatted('aria-label="Mostrar contraseña"', false)
            ->assertDontSeeFormatted('Mantener sesión iniciada')
            ->assertDontSeeFormatted('soffy-theme', false);

        $this->assertFileExists(resource_path('images/pollos-soffy-login-brasa.webp'));
        $this->assertFileExists(public_path('images/logo-pollo-soffy.png'));
        $this->assertFileExists(public_path('images/letras-pollos-soffy-final.png'));
        $this->assertFileExists(public_path('images/icono-pollo-cocido-final.png'));
        $this->assertFileExists(public_path('images/icono-gallina-dorada.png'));
        $this->assertFileExists(public_path('images/decoracion-cocina-login.png'));
    }

    public function test_user_can_login_and_open_dashboard(): void
    {
        $user = User::factory()->create([
            'password' => 'clave-segura',
        ]);

        $this->post('/login', [
            'correo' => $user->correo,
            'password' => 'clave-segura',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->get('/dashboard')
            ->assertOk()
            ->assertSeeFormatted('Pedidos de hoy')
            ->assertSeeFormatted('Ventas del día')
            ->assertSeeFormatted('Mesas disponibles')
            ->assertSeeFormatted('Pedidos pendientes')
            ->assertSeeFormatted('Actividad semanal')
            ->assertSeeFormatted('Área de cocina')
            ->assertSeeFormatted('aria-controls="sidebar"', false)
            ->assertSeeFormatted('aria-expanded="true"', false)
            ->assertSeeFormatted('data-theme="dark"', false)
            ->assertSeeFormatted('images/logo-pollo-soffy.png', false)
            ->assertSeeFormatted('images/letras-pollos-soffy-final.png', false)
            ->assertDontSeeFormatted('Gestión de restaurante')
            ->assertDontSeeFormatted('data-theme-toggle', false)
            ->assertDontSeeFormatted('Fase 1');
    }

    public function test_user_can_logout(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_menu_page_is_protected_and_available_to_authenticated_users(): void
    {
        $this->get('/menu')->assertRedirect('/login');

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/menu')
            ->assertOk()
            ->assertSeeFormatted('Gestión del menú')
            ->assertSeeFormatted('Listado de productos')
            ->assertSeeFormatted('Aún no hay productos registrados')
            ->assertSeeFormatted('Todas las categorías')
            ->assertSeeFormatted('aria-current="page"', false)
            ->assertDontSeeFormatted('Fase 3');
    }
}
