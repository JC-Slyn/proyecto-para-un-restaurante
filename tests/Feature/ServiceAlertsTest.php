<?php

namespace Tests\Feature;

use App\Models\Mesa;
use App\Models\OrdenServicio;
use App\Models\Pedido;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceAlertsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['id_rol' => Role::where('nombre', $role)->value('id')]);
    }

    private function order(User $user, string $state = 'lista', string $orderState = 'enviado'): OrdenServicio
    {
        $order = Pedido::create([
            'codigo' => 'AVISO-' . uniqid(),
            'usuario_id' => $user->id_usuario,
            'tipo' => 'llevar',
            'estado' => $orderState,
            'fecha_hora' => now(),
            'total' => 10,
        ]);

        return OrdenServicio::create([
            'pedido_id' => $order->id,
            'estado' => $state,
            'fecha_envio' => now()->subMinutes(10),
            'fecha_lista' => $state === 'lista' ? now()->subMinutes(2) : null,
        ]);
    }

    public function test_alert_endpoint_requires_an_active_authorized_session(): void
    {
        $this->getJson(route('service-alerts.index'))->assertUnauthorized();
        $user = $this->user('Mesero');
        $user->update(['estado' => false]);
        $this->actingAs($user)->getJson(route('service-alerts.index'))->assertRedirect(route('login'));
        $role = Role::create(['nombre' => 'Sin permisos', 'estado' => true]);
        $this->actingAs(User::factory()->create(['id_rol' => $role->id]))
            ->getJson(route('service-alerts.index'))
            ->assertForbidden();
    }

    public function test_waiter_and_admin_see_only_ready_active_orders_without_private_client_data(): void
    {
        $user = $this->user('Mesero');
        $ready = $this->order($user);
        $this->order($user, 'pendiente');
        $this->order($user, 'en_preparacion');
        $this->order($user, 'entregada', 'cerrado');
        $this->order($user, 'cancelada', 'cancelado');
        $this->order($user, 'lista', 'cerrado');
        $deleted = $this->order($user);
        $deleted->pedido->delete();
        foreach ([$user, $this->user('Administrador')] as $actor) {
            $response = $this->actingAs($actor)
                ->getJson(route('service-alerts.index'))
                ->assertOk()
                ->assertJsonPath('context', $actor->id_usuario . ':' . $actor->id_rol)
                ->assertJsonPath('kind', 'ready')
                ->assertJsonPath('count', 1)
                ->assertJsonCount(1, 'items')
                ->assertJsonPath('items.0.id', $ready->id)
                ->assertJsonPath('items.0.location', 'Para llevar')
                ->assertJsonMissingPath('items.0.cliente')
                ->assertJsonMissingPath('items.0.total');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->get($response->json('items.0.url'))->assertOk();
        }
        $this->assertDatabaseHas('ordenes_servicio', ['id' => $ready->id, 'estado' => 'lista']);
    }

    public function test_cook_receives_new_commands_with_table_floor_and_not_delivery_actions(): void
    {
        $cook = $this->user('Cocina');
        $new = $this->order($cook, 'pendiente');
        $this->order($cook, 'lista');
        $table = Mesa::create(['piso' => 2, 'numero' => 4, 'capacidad' => 4, 'estado' => 'ocupada']);
        $new->pedido->update(['tipo' => 'mesa', 'mesa_id' => $table->id]);
        $response = $this->actingAs($cook)
            ->getJson(route('service-alerts.index'))
            ->assertOk()
            ->assertJsonPath('kind', 'incoming')
            ->assertJsonPath('title', 'Comandas nuevas')
            ->assertJsonPath('count', 1)
            ->assertJsonPath('items.0.location', 'Mesa 4 · Piso 2')
            ->assertJsonPath('all_url', route('ordenes.index', ['estado' => 'pendiente']));
        $this->get($response->json('items.0.url'))->assertOk()->assertDontSee('Marcar entregada');
    }

    public function test_alerts_are_bounded_and_refresh_after_service_state_changes(): void
    {
        $user = $this->user('Administrador');
        $orders = collect();
        for ($i = 0; $i < 8; $i++) {
            $orders->push($this->order($user));
        }
        $response = $this->actingAs($user)
            ->getJson(route('service-alerts.index'))
            ->assertOk()
            ->assertJsonPath('count', 8)
            ->assertJsonCount(6, 'items');
        $this->assertSame(
            $orders->take(6)->pluck('id')->all(),
            collect($response->json('items'))->pluck('id')->all(),
        );
        foreach ($orders as $order) {
            $order->update(['estado' => 'entregada', 'fecha_entrega' => now()]);
        }
        $this->getJson(route('service-alerts.index'))
            ->assertOk()
            ->assertJsonPath('count', 0)
            ->assertJsonCount(0, 'items')
            ->assertJsonPath('empty_message', 'No hay pedidos esperando entrega.');
    }
}
