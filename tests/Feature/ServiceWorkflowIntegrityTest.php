<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Mesa;
use App\Models\OrdenServicio;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use App\Services\OrdenServicioManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ServiceWorkflowIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_removing_client_status_preserves_order_links_and_makes_formerly_inactive_clients_selectable(): void
    {
        [$user, $product, $table, $order] = $this->fixtures();
        $client = Cliente::create(['nombre' => 'Cliente de la atención']);
        $otherClient = Cliente::create(['nombre' => 'Otro cliente registrado']);
        $removedClient = Cliente::create(['nombre' => 'Ficha retirada']);
        $removedClient->delete();
        $order->update(['cliente_id' => $client->id]);

        $migration = require database_path('migrations/2026_12_09_000001_retirar_activo_de_clientes.php');
        $migration->down();
        DB::table('clientes')->where('id', $otherClient->id)->update(['activo' => false]);
        $migration->up();

        $this->assertFalse(Schema::hasColumn('clientes', 'activo'));
        $this->assertTrue(Schema::hasColumn('usuarios', 'estado'));
        $this->assertSame($client->id, $order->fresh()->cliente->id);
        $this->assertSoftDeleted($removedClient);

        $this->actingAs($user)
            ->get(route('pedidos.index', ['editar' => $order->id]))
            ->assertOk()
            ->assertViewHas(
                'clients',
                fn($clients) => $clients->contains('id', $client->id) &&
                    $clients->contains('id', $otherClient->id) &&
                    !$clients->contains('id', $removedClient->id),
            )
            ->assertSeeFormatted('value="' . $client->id . '" selected', false);

        $this->put(
            route('pedidos.update', $order),
            $this->payload($product, $table) + ['cliente_id' => $otherClient->id],
        )->assertSessionHasNoErrors();
        $this->assertSame($otherClient->id, $order->fresh()->cliente_id);
    }

    public function test_editing_rejects_a_target_table_with_another_active_order_even_if_its_status_is_stale(): void
    {
        [$user, $product, $table, $order] = $this->fixtures();
        $target = Mesa::create(['piso' => 2, 'numero' => 1, 'capacidad' => 4, 'estado' => 'disponible']);
        $other = Pedido::create([
            'codigo' => 'PED-OTHER',
            'usuario_id' => $user->id_usuario,
            'mesa_id' => $target->id,
            'tipo' => 'mesa',
            'estado' => 'enviado',
            'fecha_hora' => now(),
            'total' => 25,
        ]);

        $this->actingAs($user)
            ->from('/pedidos')
            ->put(route('pedidos.update', $order), $this->payload($product, $target))
            ->assertRedirect('/pedidos')
            ->assertSessionHasErrors('mesa_id');

        $this->assertSame($table->id, $order->fresh()->mesa_id);
        $this->assertSame($target->id, $other->fresh()->mesa_id);
        $this->assertDatabaseHas('mesas', ['id' => $table->id, 'estado' => 'ocupada']);
        $this->assertDatabaseCount('detalle_pedidos', 1);
    }

    public function test_moving_an_order_between_floors_and_to_takeaway_releases_the_previous_table(): void
    {
        [$user, $product, $table, $order] = $this->fixtures();
        $target = Mesa::create(['piso' => 2, 'numero' => 1, 'capacidad' => 4, 'estado' => 'disponible']);

        $this->actingAs($user)
            ->put(route('pedidos.update', $order), $this->payload($product, $target))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('mesas', ['id' => $table->id, 'estado' => 'disponible']);
        $this->assertDatabaseHas('mesas', ['id' => $target->id, 'estado' => 'ocupada']);

        $this->put(route('pedidos.update', $order), [
            'tipo' => 'llevar',
            'detalles' => [['producto_id' => $product->id, 'cantidad' => 2]],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('mesas', ['id' => $target->id, 'estado' => 'disponible']);
        $this->assertDatabaseHas('pedidos', [
            'id' => $order->id,
            'tipo' => 'llevar',
            'mesa_id' => null,
            'total' => 50,
        ]);
    }

    public function test_stale_kitchen_actions_do_not_repeat_history_or_overwrite_the_current_state(): void
    {
        [$user, , , $order] = $this->fixtures();
        $cook = User::factory()->create(['id_rol' => Role::where('nombre', 'Cocina')->value('id')]);
        $this->actingAs($user)->patch(route('pedidos.estado', $order), ['estado' => 'enviado']);
        $staleOrder = OrdenServicio::firstOrFail();
        $manager = app(OrdenServicioManager::class);
        $manager->cambiarEstado(OrdenServicio::firstOrFail(), 'en_preparacion', $cook->id_usuario);
        $manager->cambiarEstado(OrdenServicio::firstOrFail(), 'lista', $cook->id_usuario);

        try {
            $manager->cambiarEstado($staleOrder, 'en_preparacion', $cook->id_usuario);
            $this->fail('An outdated pending-state request must not reverse a ready order.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('estado', $exception->errors());
        }

        $this->assertSame('lista', $staleOrder->fresh()->estado);
        $this->assertSame(3, $staleOrder->historial()->count());
    }

    public function test_kitchen_cannot_change_a_service_order_when_its_parent_has_already_finished(): void
    {
        [$user, , , $order] = $this->fixtures();
        $cook = User::factory()->create(['id_rol' => Role::where('nombre', 'Cocina')->value('id')]);
        $this->actingAs($user)->patch(route('pedidos.estado', $order), ['estado' => 'enviado']);
        $serviceOrder = OrdenServicio::firstOrFail();
        $order->update(['estado' => 'cancelado', 'fecha_cierre' => now()]);

        $this->actingAs($cook)
            ->from('/cocina')
            ->patch(route('cocina.update', $serviceOrder), ['estado' => 'en_preparacion'])
            ->assertRedirect('/cocina')
            ->assertSessionHasErrors('estado');

        $this->assertSame('pendiente', $serviceOrder->fresh()->estado);
        $this->assertSame(1, $serviceOrder->historial()->count());
        $this->assertSame('cancelado', $order->fresh()->estado);
    }

    public function test_waiter_and_cook_complete_the_service_flow_with_their_actual_permissions(): void
    {
        [$waiter, , $table, $order] = $this->fixtures();
        $waiter->update(['id_rol' => Role::where('nombre', 'Mesero')->value('id')]);
        $cook = User::factory()->create(['id_rol' => Role::where('nombre', 'Cocina')->value('id')]);

        $this->actingAs($waiter->fresh())
            ->patch(route('pedidos.estado', $order), ['estado' => 'enviado'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $serviceOrder = OrdenServicio::firstOrFail();
        foreach (['en_preparacion', 'lista'] as $state) {
            $this->actingAs($cook)
                ->patch(route('cocina.update', $serviceOrder), ['estado' => $state])
                ->assertSessionHasNoErrors()
                ->assertSessionHas('success');
        }
        $this->actingAs($waiter->fresh())
            ->patch(route('ordenes.deliver', $serviceOrder))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame('cerrado', $order->fresh()->estado);
        $this->assertNotNull($order->fresh()->fecha_cierre);
        $this->assertSame('disponible', $table->fresh()->estado);
        $this->assertSame(4, $serviceOrder->historial()->count());
        $this->assertSame($cook->id_usuario, $serviceOrder->fresh()->usuario_cocina_id);

        $this->patch(route('ordenes.deliver', $serviceOrder))->assertSessionHasErrors('estado');
        $this->assertSame(4, $serviceOrder->historial()->count());
    }

    public function test_cancelling_during_preparation_preserves_history_and_releases_the_table(): void
    {
        [$user, , $table, $order] = $this->fixtures();
        $cook = User::factory()->create(['id_rol' => Role::where('nombre', 'Cocina')->value('id')]);
        $this->actingAs($user)->patch(route('pedidos.estado', $order), ['estado' => 'enviado']);
        $serviceOrder = OrdenServicio::firstOrFail();
        $this->actingAs($cook)
            ->patch(route('cocina.update', $serviceOrder), ['estado' => 'en_preparacion'])
            ->assertSessionHas('success');
        $this->actingAs($user)
            ->patch(route('pedidos.estado', $order), ['estado' => 'cancelado'])
            ->assertSessionHasNoErrors();

        $this->assertSame('cancelado', $order->fresh()->estado);
        $this->assertNotNull($order->fresh()->fecha_cierre);
        $this->assertSame('cancelada', $serviceOrder->fresh()->estado);
        $this->assertSame(3, $serviceOrder->historial()->count());
        $this->assertSame('disponible', $table->fresh()->estado);
    }

    public function test_active_orders_protect_table_edits_even_if_the_table_status_is_inconsistent(): void
    {
        [$user, , $table] = $this->fixtures();
        $table->update(['estado' => 'disponible']);

        $this->actingAs($user)
            ->from('/mesas')
            ->put(route('mesas.update', $table), [
                'piso' => 2,
                'numero' => 8,
                'capacidad' => 4,
                'estado' => 'reservada',
            ])
            ->assertRedirect('/mesas')
            ->assertSessionHas('error');

        $this->assertDatabaseHas('mesas', ['id' => $table->id, 'piso' => 1, 'numero' => 1]);
    }

    public function test_delivered_today_filters_by_delivery_date_and_keeps_the_filter_when_opening_details(): void
    {
        $user = User::factory()->create(['id_rol' => Role::where('nombre', 'Cocina')->value('id')]);
        $todayOrder = null;
        foreach ([today(), today()->subDay()] as $index => $deliveryDate) {
            $pedido = Pedido::create([
                'codigo' => 'DELIVERY-' . $index,
                'usuario_id' => $user->id_usuario,
                'tipo' => 'llevar',
                'estado' => 'cerrado',
                'fecha_hora' => today()->subDays(2),
                'fecha_cierre' => $deliveryDate,
                'total' => 0,
            ]);
            $serviceOrder = OrdenServicio::create([
                'pedido_id' => $pedido->id,
                'estado' => 'entregada',
                'fecha_envio' => today()->subDays(2),
                'fecha_entrega' => $deliveryDate,
            ]);
            $todayOrder ??= $serviceOrder;
        }

        $filters = ['estado' => 'entregada', 'periodo' => 'hoy'];
        $this->actingAs($user)
            ->get(route('ordenes.index', $filters))
            ->assertOk()
            ->assertViewHas('todayOnly', true)
            ->assertViewHas(
                'orders',
                fn($orders) => $orders->total() === 1 && $orders->first()->is($todayOrder),
            )
            ->assertSeeFormatted('Mostrando órdenes entregadas hoy')
            ->assertSeeFormatted('name="periodo" value="hoy"', false)
            ->assertSeeFormatted(
                'href="' .
                    e(route('ordenes.index', ['ver' => $todayOrder->id, 'buscar' => ''] + $filters)) .
                    '"',
                false,
            )
            ->assertDontSeeFormatted('DELIVERY-1');

        $this->get(route('ordenes.index', ['ver' => $todayOrder->id] + $filters))
            ->assertOk()
            ->assertSeeFormatted('Historial de DELIVERY-0')
            ->assertSeeFormatted(
                'href="' . e(route('ordenes.index', ['buscar' => ''] + $filters)) . '"',
                false,
            );
        $this->get(route('ordenes.index', ['estado' => 'entregada']))
            ->assertViewHas('todayOnly', false)
            ->assertViewHas('orders', fn($orders) => $orders->total() === 2);
        $this->get(route('dashboard'))
            ->assertViewHas('kitchenDeliveredToday', 1)
            ->assertSeeFormatted('href="' . e(route('ordenes.index', $filters)) . '"', false);
    }

    /** @return array{User, Producto, Mesa, Pedido} */
    private function fixtures(): array
    {
        $user = User::factory()->create();
        $category = Categoria::create(['nombre' => 'Pollos', 'activo' => true, 'orden_visual' => 1]);
        $product = Producto::create([
            'categoria_id' => $category->id,
            'nombre' => 'Cuarto de pollo',
            'precio' => 25,
            'disponible' => true,
            'orden_visual' => 1,
        ]);
        $table = Mesa::create(['piso' => 1, 'numero' => 1, 'capacidad' => 4, 'estado' => 'disponible']);
        $this->actingAs($user)
            ->post(route('pedidos.store'), $this->payload($product, $table))
            ->assertSessionHasNoErrors();

        return [$user, $product, $table, Pedido::firstOrFail()];
    }

    /** @return array<string, mixed> */
    private function payload(Producto $product, Mesa $table): array
    {
        return [
            'tipo' => 'mesa',
            'mesa_id' => $table->id,
            'detalles' => [['producto_id' => $product->id, 'cantidad' => 1]],
        ];
    }
}
