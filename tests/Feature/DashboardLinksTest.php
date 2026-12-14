<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_cards_link_to_the_correct_sections_and_filters(): void
    {
        $this->actingAs($this->userWithRole('Administrador'));
        $links = $this->cardLinks();
        $this->assertSame(
            [
                route('pedidos.index', ['periodo' => 'hoy']),
                route('reports.index', [
                    'desde' => today()->toDateString(),
                    'hasta' => today()->toDateString(),
                ]),
                route('reports.index', [
                    'desde' => today()->startOfMonth()->toDateString(),
                    'hasta' => today()->toDateString(),
                ]),
                route('clientes.index'),
                route('mesas.index', ['estado' => 'disponible']),
                route('mesas.index', ['estado' => 'ocupada']),
                route('pedidos.index', ['estado' => 'pendientes']),
                route('menu.index', ['estado' => 'no_disponibles']),
            ],
            $links,
        );
        foreach ($links as $link) {
            $this->get($link)->assertOk();
        }
    }

    public function test_waiter_cards_do_not_link_to_restricted_modules(): void
    {
        $this->actingAs($this->userWithRole('Mesero'));
        $links = $this->cardLinks();
        $this->assertCount(8, $links);
        foreach ($links as $link) {
            $this->assertStringNotContainsString('/reportes', $link);
            $this->assertStringNotContainsString('/cocina', $link);
            $this->get($link)->assertOk();
        }
    }

    public function test_cook_cards_link_to_service_orders_by_state(): void
    {
        $this->actingAs($this->userWithRole('Cocina'));
        $links = $this->cardLinks();
        $this->assertSame(
            array_map(
                fn($state) => route(
                    'ordenes.index',
                    ['estado' => $state] + ($state === 'entregada' ? ['periodo' => 'hoy'] : []),
                ),
                ['pendiente', 'en_preparacion', 'lista', 'entregada'],
            ),
            $links,
        );
        foreach ($links as $link) {
            $this->get($link)->assertOk();
        }
    }

    public function test_pending_orders_card_includes_open_and_sent_but_not_finished_orders(): void
    {
        $user = $this->userWithRole('Mesero');
        foreach (['abierto', 'enviado', 'cerrado', 'cancelado'] as $state) {
            $this->order($user, $state, today());
        }
        $this->actingAs($user)
            ->get(route('pedidos.index', ['estado' => 'pendientes']))
            ->assertOk()
            ->assertViewHas('status', 'pendientes')
            ->assertViewHas(
                'orders',
                fn($orders) => $orders->pluck('estado')->sort()->values()->all() === ['abierto', 'enviado'],
            )
            ->assertSeeFormatted('Pendientes (abiertos y enviados)');
    }

    public function test_today_card_filters_by_order_date_and_preserves_filter_in_form(): void
    {
        $user = $this->userWithRole('Mesero');
        $todayOrder = $this->order($user, 'abierto', today());
        $this->order($user, 'cerrado', today()->subDay());
        $this->actingAs($user)
            ->get(route('pedidos.index', ['periodo' => 'hoy']))
            ->assertOk()
            ->assertViewHas('orders', fn($orders) => $orders->pluck('id')->all() === [$todayOrder->id])
            ->assertViewHas('todayOnly', true)
            ->assertSeeFormatted('Mostrando pedidos de hoy')
            ->assertSeeFormatted('name="periodo" value="hoy"', false);
        $this->get(route('pedidos.index'))->assertViewHas('orders', fn($orders) => $orders->total() === 2);
    }

    private function cardLinks(): array
    {
        $response = $this->get(route('dashboard'))->assertOk();
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML($response->getContent());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $nodes = (new \DOMXPath($dom))->query(
            '//a[contains(concat(" ", normalize-space(@class), " "), " dashboard-card-link ")]',
        );
        $links = [];
        foreach ($nodes as $node) {
            $this->assertTrue($node->hasAttribute('data-primary-action'));
            $this->assertFalse(
                $node->hasAttribute('onclick'),
                'Card navigation must work without JavaScript.',
            );
            $this->assertSame(1, $node->getElementsByTagName('svg')->length);
            $links[] = $node->getAttribute('href');
        }

        return $links;
    }

    private function userWithRole(string $role): User
    {
        return User::factory()->create([
            'id_rol' => Role::where('nombre', $role)->value('id'),
            'estado' => true,
        ]);
    }

    private function order(User $user, string $state, $date): Pedido
    {
        return Pedido::create([
            'codigo' => 'CARD-' . uniqid(),
            'usuario_id' => $user->id_usuario,
            'tipo' => 'llevar',
            'estado' => $state,
            'fecha_hora' => $date,
            'total' => 0,
        ]);
    }
}
