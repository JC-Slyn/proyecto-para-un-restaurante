<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_exposes_real_chart_values_and_recent_orders(): void
    {
        $user = User::factory()->create();
        for ($index = 1; $index <= 6; $index++) {
            Pedido::create([
                'codigo' => 'PANEL-' . $index,
                'usuario_id' => $user->id_usuario,
                'tipo' => 'llevar',
                'estado' => 'cerrado',
                'fecha_hora' => now()->subMinutes(7 - $index),
                'total' => 25,
            ]);
        }
        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('dashboard-page')
            ->assertSee('Accesos rápidos')
            ->assertSee('Últimos pedidos')
            ->assertSee('data-chart-controls', false)
            ->assertSee('data-chart-mode="cantidad"', false)
            ->assertSee('data-total="150"', false)
            ->assertSee('data-cantidad="6"', false)
            ->assertSee('Importes de pedidos cerrados, no pagos registrados.')
            ->assertViewHas(
                'recentOrders',
                fn($orders) => $orders->pluck('codigo')->all() === [
                    'PANEL-6',
                    'PANEL-5',
                    'PANEL-4',
                    'PANEL-3',
                    'PANEL-2',
                ],
            )
            ->assertSee(e(route('pedidos.index', ['buscar' => 'PANEL-6'])), false)
            ->assertDontSee('PANEL-1');
    }

    public function test_shortcuts_respect_each_role_and_empty_states_are_clear(): void
    {
        foreach (['Administrador', 'Mesero', 'Cocina'] as $role) {
            $user = User::factory()->create(['id_rol' => Role::where('nombre', $role)->value('id')]);
            $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();
            if ($role === 'Cocina') {
                $response
                    ->assertDontSee('Últimos pedidos')
                    ->assertDontSee('data-dashboard-chart', false)
                    ->assertDontSee(route('pedidos.index', ['nuevo' => 1]), false)
                    ->assertSee('Ir a cocina')
                    ->assertViewHas('recentOrders', fn($orders) => $orders->isEmpty());
            } else {
                $response
                    ->assertSee('Tu próximo pedido empieza aquí')
                    ->assertSee('Abre la sección Pedidos para comenzar.');
                if ($role === 'Mesero') {
                    $response
                        ->assertDontSee('data-dashboard-chart', false)
                        ->assertDontSee(route('reports.index'), false);
                }
            }
        }
    }

    public function test_welcome_is_simplified_without_removing_order_creation_elsewhere(): void
    {
        $user = User::factory()->create();
        $response = $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $response->assertDontSee('Tu restaurante, de un vistazo. Cada detalle cuenta.');
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">' . $response->getContent());
        $xpath = new \DOMXPath($document);
        $heading = $xpath
            ->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' dashboard-heading ')]")
            ->item(0);

        $this->assertNotNull($heading);
        $this->assertStringContainsString('Bienvenido,', $heading->textContent);
        $this->assertStringNotContainsString('Nuevo pedido', $heading->textContent);
        $this->assertSame(0, $xpath->query('.//time', $heading)->length);
        $this->assertSame(0, $xpath->query('.//a', $heading)->length);

        // La creación de pedidos sigue disponible desde sus accesos de trabajo.
        $response->assertSee(route('pedidos.index'), false);
        $this->get(route('pedidos.index', ['nuevo' => 1]))
            ->assertOk()
            ->assertSee('Nuevo pedido');
    }
}
