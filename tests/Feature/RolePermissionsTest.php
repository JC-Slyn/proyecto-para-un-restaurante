<?php

namespace Tests\Feature;

use App\Models\OrdenServicio;
use App\Models\Pedido;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class RolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_administrators_and_cooks_have_permission_to_prepare_orders(): void
    {
        $administrator = $this->userWithRole('Administrador');
        $waiter = $this->userWithRole('Mesero');
        $cook = $this->userWithRole('Cocina');

        $this->assertTrue(Gate::forUser($administrator)->allows('prepare-orders'));
        $this->assertFalse(Gate::forUser($waiter)->allows('prepare-orders'));
        $this->assertTrue(Gate::forUser($cook)->allows('prepare-orders'));

        $cook->update(['estado' => false]);
        $this->assertFalse(Gate::forUser($cook->fresh())->allows('prepare-orders'));

        $administrator->update(['estado' => false]);
        $this->assertFalse(Gate::forUser($administrator->fresh())->allows('prepare-orders'));
        $administrator->update(['estado' => true]);
        $administrator->role()->update(['estado' => false]);
        $this->assertFalse(Gate::forUser($administrator->fresh())->allows('prepare-orders'));

        $cook->update(['estado' => true]);
        $cook->role()->update(['estado' => false]);
        $this->assertFalse(Gate::forUser($cook->fresh())->allows('prepare-orders'));
    }

    public function test_waiter_only_sees_and_opens_customer_service_modules(): void
    {
        $waiter = $this->userWithRole('Mesero');

        $this->actingAs($waiter)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeFormatted('Gestionar pedidos')
            ->assertDontSeeFormatted('Ventas del día')
            ->assertDontSeeFormatted('Abrir panel de cocina');

        $this->actingAs($waiter)->get('/mesas')->assertOk()->assertDontSeeFormatted('Nueva mesa');
        $this->actingAs($waiter)->get('/clientes')->assertOk();
        $this->actingAs($waiter)->get('/pedidos')->assertOk();
        $this->actingAs($waiter)
            ->get('/ordenes-servicio')
            ->assertOk()
            ->assertDontSeeFormatted('Abrir cocina');
        $this->actingAs($waiter)->get('/menu')->assertOk()->assertDontSeeFormatted('Nuevo producto');

        foreach (['/cocina', '/menu/categorias', '/usuarios', '/reportes'] as $path) {
            $this->actingAs($waiter)->get($path)->assertForbidden();
        }

        $this->actingAs($waiter)->post('/mesas', [])->assertForbidden();
        $this->actingAs($waiter)->post('/menu', [])->assertForbidden();
    }

    public function test_cook_only_sees_and_opens_kitchen_modules(): void
    {
        $cook = $this->userWithRole('Cocina');

        $this->actingAs($cook)
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeFormatted('Abrir panel de cocina')
            ->assertDontSeeFormatted('Ventas del día')
            ->assertDontSeeFormatted('Gestionar clientes');

        $this->actingAs($cook)->get('/cocina')->assertOk();
        $this->actingAs($cook)->get('/ordenes-servicio')->assertOk()->assertSeeFormatted('Abrir cocina');
        $this->actingAs($cook)->get('/menu')->assertOk()->assertDontSeeFormatted('Nuevo producto');

        foreach (['/mesas', '/clientes', '/pedidos', '/menu/categorias', '/usuarios', '/reportes'] as $path) {
            $this->actingAs($cook)->get($path)->assertForbidden();
        }
    }

    public function test_waiter_can_deliver_a_ready_order_but_cook_cannot(): void
    {
        $waiter = $this->userWithRole('Mesero');
        $cook = $this->userWithRole('Cocina');
        $order = Pedido::create([
            'codigo' => 'PED-PRUEBA',
            'usuario_id' => $waiter->id_usuario,
            'tipo' => 'llevar',
            'estado' => 'enviado',
            'fecha_hora' => now(),
            'total' => 0,
        ]);
        $serviceOrder = OrdenServicio::create([
            'pedido_id' => $order->id,
            'usuario_cocina_id' => $cook->id_usuario,
            'estado' => 'lista',
            'fecha_envio' => now()->subMinutes(10),
            'fecha_inicio_preparacion' => now()->subMinutes(8),
            'fecha_lista' => now(),
        ]);

        $this->actingAs($cook)->patch(route('ordenes.deliver', $serviceOrder))->assertForbidden();
        $this->actingAs($waiter)->patch(route('ordenes.deliver', $serviceOrder))->assertSessionHas('success');

        $this->assertDatabaseHas('ordenes_servicio', ['id' => $serviceOrder->id, 'estado' => 'entregada']);
        $this->assertDatabaseHas('pedidos', ['id' => $order->id, 'estado' => 'cerrado']);
    }

    public function test_cook_cannot_deliver_or_cancel_from_the_kitchen_board(): void
    {
        $cook = $this->userWithRole('Cocina');
        $waiter = $this->userWithRole('Mesero');
        $order = Pedido::create([
            'codigo' => 'PED-COCINA',
            'usuario_id' => $waiter->id_usuario,
            'tipo' => 'llevar',
            'estado' => 'enviado',
            'fecha_hora' => now(),
            'total' => 0,
        ]);
        $serviceOrder = OrdenServicio::create([
            'pedido_id' => $order->id,
            'estado' => 'pendiente',
            'fecha_envio' => now(),
        ]);

        $this->actingAs($cook)
            ->from('/cocina')
            ->patch(route('cocina.update', $serviceOrder), ['estado' => 'cancelada'])
            ->assertRedirect('/cocina')
            ->assertSessionHasErrors('estado');

        $this->actingAs($cook)
            ->patch(route('cocina.update', $serviceOrder), ['estado' => 'en_preparacion'])
            ->assertSessionHas('success');
        $this->patch(route('cocina.update', $serviceOrder), ['estado' => 'lista'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $before = $serviceOrder->fresh()->getAttributes();
        $historyCount = $serviceOrder->historial()->count();
        foreach (['entregada', 'cancelada'] as $state) {
            $this->patchJson(route('cocina.update', $serviceOrder), ['estado' => $state])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('estado');
        }
        $this->assertSame($before, $serviceOrder->fresh()->getAttributes());
        $this->assertSame($historyCount, $serviceOrder->historial()->count());
        $this->assertSame('enviado', $order->fresh()->estado);
    }

    private function userWithRole(string $role): User
    {
        return User::factory()->create([
            'id_rol' => Role::where('nombre', $role)->value('id'),
            'estado' => true,
        ]);
    }
}
