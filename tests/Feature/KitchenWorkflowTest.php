<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Mesa;
use App\Models\OrdenServicio;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KitchenWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_kitchen_and_service_order_pages_require_authentication(): void
    {
        $this->get('/cocina')->assertRedirect('/login');
        $this->get('/ordenes-servicio')->assertRedirect('/login');
    }

    public function test_kitchen_shows_an_explicit_refresh_link_and_snapshot_time_without_changing_orders(): void
    {
        $this->travelTo(now()->setTime(14, 35));
        [$administrator, $order] = $this->createOrder();
        $cook = User::factory()->create(['id_rol' => Role::where('nombre', 'Cocina')->value('id')]);

        foreach ([$administrator, $cook] as $user) {
            $this->actingAs($user)
                ->get(route('cocina.index'))
                ->assertOk()
                ->assertSeeFormatted('Seguimiento de comandas')
                ->assertSeeFormatted(
                    'href="' .
                        route('cocina.index') .
                        '" class="category-secondary-button" data-kitchen-refresh',
                    false,
                )
                ->assertSeeFormatted('Actualizar tablero')
                ->assertSeeFormatted('Consultado a las')
                ->assertSeeFormatted('<time datetime="' . now()->toIso8601String() . '">14:35</time>', false)
                ->assertSeeFormatted('Ver historial')
                ->assertDontSeeFormatted('Operación en tiempo real');
        }

        $this->assertDatabaseHas('pedidos', ['id' => $order->id, 'estado' => 'abierto']);
        $this->assertDatabaseCount('ordenes_servicio', 0);
        $this->actingAs($administrator)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeFormatted('Mesas en uso')
            ->assertDontSeeFormatted('Con pedidos activos');
    }

    public function test_sending_an_order_creates_a_pending_service_order_and_history(): void
    {
        [$user, $order] = $this->createOrder();

        $this->actingAs($user)
            ->patch(route('pedidos.estado', $order), ['estado' => 'enviado'])
            ->assertSessionHas('success');

        $serviceOrder = OrdenServicio::firstOrFail();
        $this->assertSame('pendiente', $serviceOrder->estado);
        $this->assertDatabaseHas('historial_estado_orden', [
            'orden_servicio_id' => $serviceOrder->id,
            'estado_anterior' => null,
            'estado_nuevo' => 'pendiente',
            'usuario_id' => $user->id_usuario,
        ]);
    }

    public function test_kitchen_can_complete_the_full_workflow(): void
    {
        [$user, $order, $table] = $this->createOrder();
        $cook = User::factory()->create(['id_rol' => Role::where('nombre', 'Cocina')->value('id')]);
        $this->actingAs($user)->patch(route('pedidos.estado', $order), ['estado' => 'enviado']);
        $serviceOrder = OrdenServicio::firstOrFail();

        foreach (['en_preparacion', 'lista'] as $status) {
            $this->actingAs($cook)
                ->patch(route('cocina.update', $serviceOrder), ['estado' => $status])
                ->assertSessionHas('success');
            $serviceOrder->refresh();
        }
        $this->actingAs($user)
            ->patch(route('cocina.update', $serviceOrder), ['estado' => 'entregada'])
            ->assertSessionHas('success');
        $serviceOrder->refresh();

        $this->assertSame('entregada', $serviceOrder->estado);
        $this->assertSame($cook->id_usuario, $serviceOrder->usuario_cocina_id);
        $this->assertNotNull($serviceOrder->fecha_inicio_preparacion);
        $this->assertNotNull($serviceOrder->fecha_lista);
        $this->assertNotNull($serviceOrder->fecha_entrega);
        $this->assertSame(4, $serviceOrder->historial()->count());
        $this->assertDatabaseHas('pedidos', ['id' => $order->id, 'estado' => 'cerrado']);
        $this->assertDatabaseHas('mesas', ['id' => $table->id, 'estado' => 'disponible']);
    }

    public function test_kitchen_rejects_an_invalid_status_jump(): void
    {
        [$user, $order] = $this->createOrder();
        $this->actingAs($user)->patch(route('pedidos.estado', $order), ['estado' => 'enviado']);
        $serviceOrder = OrdenServicio::firstOrFail();

        $this->actingAs($user)
            ->from('/cocina')
            ->patch(route('cocina.update', $serviceOrder), ['estado' => 'entregada'])
            ->assertRedirect('/cocina')
            ->assertSessionHasErrors('estado');

        $this->assertDatabaseHas('ordenes_servicio', ['id' => $serviceOrder->id, 'estado' => 'pendiente']);
    }

    public function test_cancelling_a_sent_order_also_cancels_its_service_order(): void
    {
        [$user, $order, $table] = $this->createOrder();
        $this->actingAs($user)->patch(route('pedidos.estado', $order), ['estado' => 'enviado']);

        $this->actingAs($user)->patch(route('pedidos.estado', $order), ['estado' => 'cancelado']);

        $this->assertDatabaseHas('ordenes_servicio', ['pedido_id' => $order->id, 'estado' => 'cancelada']);
        $this->assertDatabaseHas('mesas', ['id' => $table->id, 'estado' => 'disponible']);
    }

    public function test_service_order_page_shows_status_history(): void
    {
        [$user, $order] = $this->createOrder();
        $cook = User::factory()->create(['id_rol' => Role::where('nombre', 'Cocina')->value('id')]);
        $this->actingAs($user)->patch(route('pedidos.estado', $order), ['estado' => 'enviado']);
        $serviceOrder = OrdenServicio::firstOrFail();
        $this->actingAs($cook)
            ->patch(route('cocina.update', $serviceOrder), ['estado' => 'en_preparacion'])
            ->assertSessionHas('success');

        $this->actingAs($user)
            ->get(route('ordenes.index', ['ver' => $serviceOrder]))
            ->assertOk()
            ->assertSeeFormatted($order->codigo)
            ->assertSeeFormatted('Pendiente')
            ->assertSeeFormatted('En preparación')
            ->assertSeeFormatted('Pedido enviado al área de cocina.');
    }

    /** @return array{User, Pedido, Mesa} */
    private function createOrder(): array
    {
        $user = User::factory()->create();
        $category = Categoria::create(['nombre' => 'Pollos', 'activo' => true, 'orden_visual' => 1]);
        $product = Producto::create([
            'categoria_id' => $category->id,
            'nombre' => 'Pollo familiar',
            'precio' => 90,
            'disponible' => true,
            'orden_visual' => 1,
        ]);
        $table = Mesa::create(['piso' => 1, 'numero' => 1, 'capacidad' => 4, 'estado' => 'disponible']);

        $this->actingAs($user)->post('/pedidos', [
            'tipo' => 'mesa',
            'mesa_id' => $table->id,
            'detalles' => [['producto_id' => $product->id, 'cantidad' => 1]],
        ]);

        return [$user, Pedido::firstOrFail(), $table];
    }
}
