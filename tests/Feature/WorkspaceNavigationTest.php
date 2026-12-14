<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkspaceNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_authorized_sections_share_a_navigation_shell_and_keep_server_permissions(): void
    {
        $pages = [
            'Administrador' => [
                '/dashboard',
                '/menu',
                '/menu/categorias',
                '/pedidos',
                '/mesas',
                '/clientes',
                '/usuarios',
                '/cocina',
                '/ordenes-servicio',
                '/reportes',
            ],
            'Mesero' => ['/dashboard', '/menu', '/pedidos', '/mesas', '/clientes', '/ordenes-servicio'],
            'Cocina' => ['/dashboard', '/menu', '/cocina', '/ordenes-servicio'],
        ];
        foreach ($pages as $role => $urls) {
            $user = User::factory()->create(['id_rol' => Role::where('nombre', $role)->value('id')]);
            foreach ($urls as $url) {
                $this->actingAs($user)
                    ->get($url, ['Accept' => 'text/html'])
                    ->assertOk()
                    ->assertSeeFormatted('data-app-shell="' . $user->id_usuario . ':' . $user->id_rol . '"', false)
                    ->assertSeeFormatted('data-navigation-content tabindex="-1"', false)
                    ->assertSeeFormatted('data-navigation-progress', false)
                    ->assertSeeFormatted('data-navigation-status', false)
                    ->assertSeeFormatted('name="_token"', false);
            }
            if ($role !== 'Administrador') {
                $this->get('/reportes', ['Accept' => 'text/html'])->assertForbidden();
            }
        }
    }

    public function test_guest_login_is_not_treated_as_a_panel_and_table_filters_submit_an_event(): void
    {
        $this->get('/dashboard', ['Accept' => 'text/html'])->assertRedirect('/login');
        $this->get('/login')
            ->assertOk()
            ->assertDontSeeFormatted('data-app-shell', false)
            ->assertDontSeeFormatted('data-navigation-content', false);
        $this->actingAs(User::factory()->create())
            ->get('/mesas')
            ->assertOk()
            ->assertSeeFormatted('this.form.requestSubmit()', false)
            ->assertDontSeeFormatted('this.form.submit()', false);
        $this->get('/reportes')
            ->assertOk()
            ->assertSeeFormatted('data-navigation="full"', false)
            ->assertSeeFormatted('Exportar CSV');
    }
}
