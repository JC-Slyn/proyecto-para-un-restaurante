<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UsuarioSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_schema_matches_document_and_keeps_authentication_identifier(): void
    {
        $this->assertTrue(
            Schema::hasColumns('usuarios', ['id_usuario', 'id_rol', 'nombre', 'correo', 'estado']),
        );
        $this->assertFalse(Schema::hasTable('users'));
        foreach (['id', 'role_id', 'name', 'email', 'activo'] as $old) {
            $this->assertFalse(Schema::hasColumn('usuarios', $old));
        }

        $user = User::factory()->create(['password' => 'Clave-de-prueba-2026']);
        $this->assertSame($user->id_usuario, $user->getAuthIdentifier());
        $this->assertTrue($user->role->users()->whereKey($user->id_usuario)->exists());
        $this->assertTrue(Hash::check('Clave-de-prueba-2026', $user->password));
        $this->assertArrayNotHasKey('password', $user->toArray());
    }

    public function test_rename_is_reversible_and_preserves_accounts_orders_history_and_passwords(): void
    {
        $user = User::factory()->create();
        $order = Pedido::create([
            'codigo' => 'RENOMBRE-001',
            'usuario_id' => $user->id_usuario,
            'tipo' => 'llevar',
            'estado' => 'enviado',
            'fecha_hora' => now(),
            'total' => 30,
        ]);
        $service = $order->ordenServicio()->create([
            'usuario_cocina_id' => $user->id_usuario,
            'estado' => 'en_preparacion',
            'fecha_envio' => now(),
        ]);
        $history = $service->historial()->create([
            'usuario_id' => $user->id_usuario,
            'estado_nuevo' => 'en_preparacion',
            'fecha_hora' => now(),
        ]);
        $before = DB::table('usuarios')->where('id_usuario', $user->id_usuario)->first();
        $migration = require database_path('migrations/2026_10_13_000001_alinear_nombres_de_usuarios.php');

        $migration->down();
        $this->assertFalse(Schema::hasTable('usuarios'));
        $this->assertDatabaseHas('users', ['id' => $user->id_usuario, 'password' => $user->password]);
        $migration->up();

        $this->assertEquals($before, DB::table('usuarios')->where('id_usuario', $user->id_usuario)->first());
        $this->assertSame($user->id_usuario, $order->fresh()->usuario->id_usuario);
        $this->assertSame($user->id_usuario, $service->fresh()->usuarioCocina->id_usuario);
        $this->assertSame($user->id_usuario, $history->fresh()->usuario->id_usuario);
        $this->assertTrue($user->fresh()->pedidos()->whereKey($order->id)->exists());
        $this->assertTrue($user->fresh()->ordenesCocina()->whereKey($service->id)->exists());
    }

    public function test_duplicate_email_is_rejected_using_the_renamed_unique_column(): void
    {
        $admin = User::factory()->create(['administrador_principal' => true]);
        $this->actingAs($admin)
            ->post(route('users.store'), [
                'nombre' => 'Otra cuenta',
                'correo' => $admin->correo,
                'id_rol' => $admin->id_rol,
                'estado' => 1,
                'password' => 'Clave-de-prueba-2026',
                'password_confirmation' => 'Clave-de-prueba-2026',
            ])
            ->assertSessionHasErrors('correo');
        $this->assertDatabaseCount('usuarios', 1);
    }

    public function test_principal_identity_stays_with_the_same_account_after_changing_its_email_and_reseeding(): void
    {
        config()->set('app.initial_admin_email', 'principal@example.test');
        config()->set('app.initial_admin_password', 'Clave-ficticia-para-pruebas-123');
        $this->seed();
        $principal = User::where('correo', 'principal@example.test')->firstOrFail();
        $this->assertTrue($principal->isPrincipalAdministrator());
        $this->assertTrue(Schema::hasIndex('usuarios', ['administrador_principal'], 'unique'));

        $this->actingAs($principal)
            ->put(route('users.update', $principal), [
                'nombre' => $principal->nombre,
                'correo' => 'direccion@pollossoffy.test',
                'id_rol' => $principal->id_rol,
                'estado' => 1,
            ])
            ->assertSessionHas('success');
        $regular = User::factory()->create([
            'correo' => 'principal@example.test',
            'id_rol' => $principal->id_rol,
        ]);
        $this->seed();

        $this->assertTrue($principal->fresh()->isPrincipalAdministrator());
        $this->assertSame('direccion@pollossoffy.test', $principal->fresh()->correo);
        $this->assertFalse($regular->fresh()->isPrincipalAdministrator());
        $this->assertSame(1, User::where('administrador_principal', true)->count());
    }
}
