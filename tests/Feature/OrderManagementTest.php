<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Mesa;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_routes_require_authentication(): void
    {
        $this->get('/pedidos')->assertRedirect('/login');
        $this->post('/pedidos')->assertRedirect('/login');
    }

    public function test_fresh_installation_has_an_editable_product_for_the_first_order(): void
    {
        $this->seed();

        $waiterRole = Role::where('nombre', 'Mesero')->firstOrFail();
        $waiter = User::factory()->create(['id_rol' => $waiterRole->id]);

        $this->actingAs($waiter)
            ->get('/pedidos')
            ->assertOk()
            ->assertSee('Nuevo pedido')
            ->assertSee('Pollo a la brasa')
            ->assertSee('Crear pedido')
            ->assertDontSee('No hay productos disponibles');
    }

    public function test_user_can_create_a_table_order_with_server_calculated_total(): void
    {
        [$user, $product, $table, $client] = $this->fixtures();

        $this->actingAs($user)
            ->post('/pedidos', [
                'tipo' => 'mesa',
                'mesa_id' => $table->id,
                'cliente_id' => $client->id,
                'observacion' => 'Atender primero las bebidas.',
                'detalles' => [
                    [
                        'producto_id' => $product->id,
                        'cantidad' => 2,
                        'observacion' => 'Sin picante',
                        'precio_unitario' => 1,
                    ],
                ],
            ])
            ->assertRedirect('/pedidos')
            ->assertSessionHas('success');

        $order = Pedido::with('detalles')->firstOrFail();
        $this->assertSame('PED-000001', $order->codigo);
        $this->assertSame('50.00', $order->total);
        $this->assertSame('25.00', $order->detalles->first()->precio_unitario);
        $this->assertDatabaseHas('mesas', ['id' => $table->id, 'estado' => 'ocupada']);
    }

    public function test_closing_an_order_releases_its_table(): void
    {
        [$user, $product, $table] = $this->fixtures();
        $this->actingAs($user)->post('/pedidos', [
            'tipo' => 'mesa',
            'mesa_id' => $table->id,
            'detalles' => [['producto_id' => $product->id, 'cantidad' => 1]],
        ]);
        $order = Pedido::firstOrFail();

        $this->actingAs($user)
            ->patch(route('pedidos.estado', $order), ['estado' => 'cerrado'])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('pedidos', ['id' => $order->id, 'estado' => 'cerrado']);
        $this->assertDatabaseHas('mesas', ['id' => $table->id, 'estado' => 'disponible']);
    }

    public function test_takeaway_order_does_not_require_a_table(): void
    {
        [$user, $product] = $this->fixtures();

        $this->actingAs($user)
            ->post('/pedidos', [
                'tipo' => 'llevar',
                'detalles' => [['producto_id' => $product->id, 'cantidad' => 1]],
            ])
            ->assertRedirect('/pedidos');

        $this->assertDatabaseHas('pedidos', ['tipo' => 'llevar', 'mesa_id' => null]);
    }

    public function test_editing_a_table_order_preserves_its_current_table_and_product(): void
    {
        [$user, $product, $table, $client] = $this->fixtures();
        $this->actingAs($user)
            ->post(route('pedidos.store'), [
                'tipo' => 'mesa',
                'mesa_id' => $table->id,
                'cliente_id' => $client->id,
                'detalles' => [['producto_id' => $product->id, 'cantidad' => 1]],
            ])
            ->assertRedirect(route('pedidos.index'))
            ->assertSessionHasNoErrors();

        $order = Pedido::firstOrFail();
        $availableTable = Mesa::create([
            'piso' => 2,
            'numero' => 1,
            'capacidad' => 4,
            'estado' => 'disponible',
        ]);
        Mesa::create(['piso' => 1, 'numero' => 2, 'capacidad' => 4, 'estado' => 'ocupada']);
        Mesa::create(['piso' => 1, 'numero' => 3, 'capacidad' => 4, 'estado' => 'reservada']);
        $product->update(['disponible' => false]);
        Producto::create([
            'categoria_id' => $product->categoria_id,
            'nombre' => 'Producto no disponible',
            'precio' => 10,
            'disponible' => false,
            'orden_visual' => 2,
        ]);

        $this->get(route('pedidos.index', ['editar' => $order->id]))
            ->assertOk()
            ->assertSee('Editar ' . $order->codigo)
            ->assertSee('Guardar pedido')
            ->assertViewHas('editingOrder', fn($editing) => $editing->is($order))
            ->assertViewHas(
                'tables',
                fn($tables) => $tables->modelKeys() === [$table->id, $availableTable->id],
            )
            ->assertViewHas('products', fn($products) => $products->modelKeys() === [$product->id]);

        $this->put(route('pedidos.update', $order), [
            'tipo' => 'mesa',
            'mesa_id' => $table->id,
            'cliente_id' => $client->id,
            'observacion' => 'Pedido actualizado.',
            'detalles' => [['producto_id' => $product->id, 'cantidad' => 2]],
        ])
            ->assertRedirect(route('pedidos.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame('50.00', $order->fresh()->total);
        $this->assertDatabaseHas('pedidos', [
            'id' => $order->id,
            'mesa_id' => $table->id,
            'cliente_id' => $client->id,
        ]);
        $this->assertDatabaseHas('detalle_pedidos', [
            'pedido_id' => $order->id,
            'producto_id' => $product->id,
            'cantidad' => 2,
        ]);
        $this->assertDatabaseHas('mesas', ['id' => $table->id, 'estado' => 'ocupada']);
    }

    public function test_table_order_requires_an_available_table_and_products(): void
    {
        [$user] = $this->fixtures();

        $this->actingAs($user)
            ->from('/pedidos')
            ->post('/pedidos', [
                'tipo' => 'mesa',
                'detalles' => [],
            ])
            ->assertRedirect('/pedidos')
            ->assertSessionHasErrors(['mesa_id', 'detalles']);
    }

    /** @return array{User, Producto, Mesa, Cliente} */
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
        $client = Cliente::create(['nombre' => 'Cliente prueba']);

        return [$user, $product, $table, $client];
    }
}
