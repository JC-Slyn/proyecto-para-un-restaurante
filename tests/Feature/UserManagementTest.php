<?php

namespace Tests\Feature;

use App\Models\OrdenServicio;
use App\Models\Pedido;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function administrator(bool $principal = false): User
    {
        return User::factory()->create([
            'id_rol' => Role::where('nombre', 'Administrador')->value('id'),
            'administrador_principal' => $principal ? true : null,
            'estado' => true,
        ]);
    }

    public function test_user_routes_require_an_authenticated_administrator(): void
    {
        $this->get('/usuarios')->assertRedirect('/login');

        $regularUser = User::factory()->create([
            'id_rol' => Role::where('nombre', 'Mesero')->value('id'),
            'estado' => true,
        ]);
        $this->actingAs($regularUser)->get('/usuarios')->assertForbidden();

        $this->actingAs($this->administrator())
            ->get('/usuarios')
            ->assertOk()
            ->assertSee('Usuarios registrados');
    }

    public function test_administrator_can_create_and_update_a_user(): void
    {
        $administrator = $this->administrator();
        $kitchenRole = Role::where('nombre', 'Cocina')->firstOrFail();

        $this->actingAs($administrator)
            ->post('/usuarios', [
                'nombre' => 'Encargado Cocina',
                'correo' => 'cocina@pollossoffy.com',
                'id_rol' => $kitchenRole->id,
                'password' => 'Clave-ficticia-para-pruebas-123',
                'password_confirmation' => 'Clave-ficticia-para-pruebas-123',
                'estado' => '1',
            ])
            ->assertRedirect('/usuarios')
            ->assertSessionHas('success');

        $user = User::where('correo', 'cocina@pollossoffy.com')->firstOrFail();

        $this->actingAs($administrator)
            ->put(route('users.update', $user), [
                'nombre' => 'Responsable de Cocina',
                'correo' => 'cocina@pollossoffy.com',
                'id_rol' => $kitchenRole->id,
                'password' => '',
                'password_confirmation' => '',
                'estado' => '0',
            ])
            ->assertRedirect('/usuarios');

        $this->assertDatabaseHas('usuarios', [
            'id_usuario' => $user->id_usuario,
            'nombre' => 'Responsable de Cocina',
            'estado' => false,
        ]);
    }

    public function test_administrator_cannot_deactivate_or_delete_their_own_account(): void
    {
        $administrator = $this->administrator(principal: true);

        $this->actingAs($administrator)
            ->put(route('users.update', $administrator), [
                'nombre' => $administrator->nombre,
                'correo' => $administrator->correo,
                'id_rol' => $administrator->id_rol,
                'password' => '',
                'password_confirmation' => '',
                'estado' => '0',
            ])
            ->assertSessionHasErrors('estado');

        $this->actingAs($administrator)
            ->delete(route('users.destroy', $administrator))
            ->assertSessionHasErrors('user');

        $this->assertDatabaseHas('usuarios', ['id_usuario' => $administrator->id_usuario, 'estado' => true]);
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $user = User::factory()->create([
            'correo' => 'inactivo@pollossoffy.com',
            'password' => 'Clave-ficticia-para-pruebas-123',
            'estado' => false,
        ]);

        $this->post('/login', [
            'correo' => $user->correo,
            'password' => 'Clave-ficticia-para-pruebas-123',
        ])->assertSessionHasErrors('correo');

        $this->assertGuest();
    }

    public function test_administrator_cannot_remove_their_own_administrative_access(): void
    {
        $administrator = $this->administrator(principal: true);
        $this->actingAs($administrator)
            ->from(route('users.index', ['editar' => $administrator->id_usuario]))
            ->put(route('users.update', $administrator), [
                'nombre' => $administrator->nombre,
                'correo' => $administrator->correo,
                'id_rol' => Role::where('nombre', 'Mesero')->value('id'),
                'estado' => 1,
                'password' => 'test-secret-123',
                'password_confirmation' => 'test-secret-123',
            ])
            ->assertSessionHasErrors('id_rol')
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation');
        $this->assertSame($administrator->id_rol, $administrator->fresh()->id_rol);
    }

    public function test_account_protection_does_not_flash_plaintext_passwords(): void
    {
        $administrator = $this->administrator();
        $this->actingAs($administrator)
            ->put(route('users.update', $administrator), [
                'nombre' => $administrator->nombre,
                'correo' => $administrator->correo,
                'id_rol' => $administrator->id_rol,
                'estado' => 0,
                'password' => 'test-secret-123',
                'password_confirmation' => 'test-secret-123',
            ])
            ->assertSessionHasErrors('estado')
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation');
    }

    public function test_users_with_archived_orders_or_delivery_history_cannot_be_deleted(): void
    {
        $administrator = $this->administrator();
        $formerWaiter = User::factory()->create(['id_rol' => Role::where('nombre', 'Mesero')->value('id')]);
        $order = Pedido::create([
            'codigo' => 'PED-ARCHIVADO',
            'usuario_id' => $formerWaiter->id_usuario,
            'tipo' => 'llevar',
            'estado' => 'cancelado',
            'fecha_hora' => now(),
            'total' => 0,
        ]);
        $order->delete();
        $this->actingAs($administrator)
            ->delete(route('users.destroy', $formerWaiter))
            ->assertSessionHasErrors('user');
        $this->assertModelExists($formerWaiter);

        $deliverer = User::factory()->create(['id_rol' => $formerWaiter->id_rol]);
        $serviceOrder = OrdenServicio::create([
            'pedido_id' => $order->id,
            'estado' => 'entregada',
            'fecha_envio' => now(),
        ]);
        $history = $serviceOrder->historial()->create([
            'usuario_id' => $deliverer->id_usuario,
            'estado_anterior' => 'lista',
            'estado_nuevo' => 'entregada',
            'fecha_hora' => now(),
        ]);
        $this->delete(route('users.destroy', $deliverer))->assertSessionHasErrors('user');
        $this->assertModelExists($deliverer);
        $this->assertSame($deliverer->id_usuario, $history->fresh()->usuario_id);
    }

    public function test_regular_administrator_can_only_manage_their_own_account_and_operational_staff(): void
    {
        $actor = $this->administrator();
        $principal = $this->administrator(principal: true);
        $peer = $this->administrator();
        $peer->update(['estado' => false]);
        $waiter = User::factory()->create(['id_rol' => Role::where('nombre', 'Mesero')->value('id')]);

        $this->actingAs($actor)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Editar ' . $actor->nombre)
            ->assertSee('Editar ' . $waiter->nombre)
            ->assertDontSee('Editar ' . $principal->nombre)
            ->assertDontSee('Eliminar ' . $principal->nombre)
            ->assertDontSee('Editar ' . $peer->nombre)
            ->assertDontSee('Eliminar ' . $peer->nombre);

        foreach ([$principal, $peer] as $target) {
            $original = $target->fresh()->getRawOriginal();
            $this->get(route('users.index', ['editar' => $target->id_usuario]))->assertForbidden();
            $this->put(route('users.update', $target), [
                'nombre' => 'Cambio restringido',
                'correo' => $target->correo,
                'id_rol' => $waiter->id_rol,
                'estado' => (int) !$target->estado,
            ])->assertForbidden();
            $this->delete(route('users.destroy', $target))->assertForbidden();
            $this->assertSame($original, $target->fresh()->getRawOriginal());
        }

        $this->put(route('users.update', $actor), [
            'nombre' => 'Administrador de turno',
            'correo' => $actor->correo,
            'id_rol' => $actor->id_rol,
            'estado' => 1,
            'administrador_principal' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('usuarios', [
            'id_usuario' => $actor->id_usuario,
            'nombre' => 'Administrador de turno',
            'administrador_principal' => null,
        ]);
        $this->delete(route('users.destroy', $waiter))->assertSessionHas('success');
        $this->assertModelMissing($waiter);
    }

    public function test_regular_administrator_cannot_create_or_promote_another_administrator(): void
    {
        $actor = $this->administrator();
        $cook = User::factory()->create(['id_rol' => Role::where('nombre', 'Cocina')->value('id')]);

        $this->actingAs($actor)
            ->post(route('users.store'), [
                'nombre' => 'Nuevo administrador',
                'correo' => 'nuevo@pollossoffy.test',
                'id_rol' => $actor->id_rol,
                'password' => 'clave-de-prueba',
                'password_confirmation' => 'clave-de-prueba',
                'estado' => 1,
            ])
            ->assertSessionHasErrors('id_rol');
        $this->assertDatabaseMissing('usuarios', ['correo' => 'nuevo@pollossoffy.test']);

        $this->put(route('users.update', $cook), [
            'nombre' => $cook->nombre,
            'correo' => $cook->correo,
            'id_rol' => $actor->id_rol,
            'estado' => 1,
        ])->assertSessionHasErrors('id_rol');
        $this->assertSame($cook->id_rol, $cook->fresh()->id_rol);
    }

    public function test_principal_can_create_and_delete_an_administrator_without_activity(): void
    {
        $principal = $this->administrator(principal: true);
        $this->actingAs($principal)
            ->post(route('users.store'), [
                'nombre' => 'Administrador de turno',
                'correo' => 'turno@pollossoffy.test',
                'id_rol' => $principal->id_rol,
                'password' => 'clave-de-prueba',
                'password_confirmation' => 'clave-de-prueba',
                'estado' => 1,
            ])
            ->assertSessionHas('success');

        $peer = User::where('correo', 'turno@pollossoffy.test')->firstOrFail();
        $this->assertTrue($peer->isAdministrator());
        $this->assertFalse($peer->isPrincipalAdministrator());
        $this->get(route('users.index', ['editar' => $peer->id_usuario]))->assertOk();
        $this->delete(route('users.destroy', $peer))->assertSessionHas('success');
        $this->assertModelMissing($peer);
    }

    public function test_principal_can_promote_deactivate_and_reactivate_an_administrator_with_history(): void
    {
        $principal = $this->administrator(principal: true);
        $employee = User::factory()->create(['id_rol' => Role::where('nombre', 'Mesero')->value('id')]);
        $order = Pedido::create([
            'codigo' => 'PED-ANTERIOR',
            'usuario_id' => $employee->id_usuario,
            'tipo' => 'llevar',
            'estado' => 'cerrado',
            'fecha_hora' => now(),
            'total' => 30,
        ]);
        $data = [
            'nombre' => $employee->nombre,
            'correo' => $employee->correo,
            'id_rol' => $principal->id_rol,
        ];

        $this->actingAs($principal)
            ->put(route('users.update', $employee), $data + ['estado' => 1])
            ->assertSessionHas('success');
        $this->assertTrue($employee->fresh()->isAdministrator());
        $this->delete(route('users.destroy', $employee))->assertSessionHasErrors('user');
        $this->put(route('users.update', $employee), $data + ['estado' => 0])->assertSessionHas('success');
        $this->assertFalse($employee->fresh()->estado);
        $this->put(route('users.update', $employee), $data + ['estado' => 1])->assertSessionHas('success');
        $this->assertTrue($employee->fresh()->estado);
        $this->assertSame($employee->id_usuario, $order->fresh()->usuario_id);
    }
}
