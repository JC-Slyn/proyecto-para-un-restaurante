<?php

namespace Tests\Feature;

use App\Models\OrdenServicio;
use App\Models\Pedido;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use Mockery;
use Tests\TestCase;

class RepairKitchenResponsibleTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_does_not_change_any_data_or_write_a_backup(): void
    {
        [, $cook] = $this->fixtures();
        $before = $this->snapshot();

        $this->artisan('soffy:corregir-responsable', [
            'pedido' => 'DEMO-PANEL-001',
            '--cocinero' => $cook->correo,
        ])
            ->expectsOutputToContain('Simulación: sin cambios')
            ->assertSuccessful();

        $this->assertSame($before, $this->snapshot());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_apply_changes_only_the_responsible_and_timestamp_and_appends_honest_history_after_backup(): void
    {
        [$admin, $cook, $pedido, $order] = $this->fixtures();
        $otherPedido = Pedido::create([
            'codigo' => 'OTRO-PEDIDO',
            'usuario_id' => $admin->id_usuario,
            'tipo' => 'llevar',
            'estado' => 'enviado',
            'fecha_hora' => now(),
            'total' => 15,
        ]);
        OrdenServicio::create([
            'pedido_id' => $otherPedido->id,
            'estado' => 'pendiente',
            'fecha_envio' => now(),
        ]);
        $before = $this->snapshot();
        $this->travel(1)->minute();

        $this->apply($cook)->assertSuccessful();

        $after = $this->snapshot();
        $changedService = $after['ordenes_servicio'][0];
        $this->assertSame($cook->id_usuario, $changedService['usuario_cocina_id']);
        $this->assertNotSame($before['ordenes_servicio'][0]['updated_at'], $changedService['updated_at']);
        $changedService['usuario_cocina_id'] = $before['ordenes_servicio'][0]['usuario_cocina_id'];
        $changedService['updated_at'] = $before['ordenes_servicio'][0]['updated_at'];
        $this->assertSame($before['ordenes_servicio'][0], $changedService);
        $this->assertSame($before['ordenes_servicio'][1], $after['ordenes_servicio'][1]);
        foreach (['pedidos', 'usuarios', 'roles'] as $table) {
            $this->assertSame($before[$table], $after[$table]);
        }
        $this->assertSame($before['historial_estado_orden'][0], $after['historial_estado_orden'][0]);
        $this->assertCount(2, $after['historial_estado_orden']);
        $correction = $after['historial_estado_orden'][1];
        $this->assertSame($admin->id_usuario, $correction['usuario_id']);
        $this->assertSame('en_preparacion', $correction['estado_anterior']);
        $this->assertSame('en_preparacion', $correction['estado_nuevo']);
        $this->assertSame(
            "Corrección administrativa del responsable: Admin (#{$admin->id_usuario}) → Cocina (#{$cook->id_usuario}). No cambia el estado ni los tiempos de preparación.",
            $correction['observacion'],
        );

        $files = Storage::disk('local')->allFiles('maintenance/kitchen-responsible');
        $this->assertCount(1, $files);
        $json = Storage::disk('local')->get($files[0]);
        $backup = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($before['pedidos'][0], $backup['pedido']);
        $this->assertSame($before['ordenes_servicio'][0], $backup['servicio']);
        $this->assertSame($before['historial_estado_orden'], $backup['historial']);
        $this->assertStringNotContainsString('password', $json);
        $this->assertStringNotContainsString('remember_token', $json);
    }

    public function test_repeating_an_applied_correction_does_not_change_data_or_create_another_backup(): void
    {
        [, $cook] = $this->fixtures();
        $this->apply($cook)->assertSuccessful();
        $before = $this->snapshot();
        $files = Storage::disk('local')->allFiles();
        $this->travel(1)->minute();

        $this->apply($cook)
            ->expectsOutputToContain('Sin cambios: el cocinero indicado ya es el responsable.')
            ->assertSuccessful();

        $this->assertSame($before, $this->snapshot());
        $this->assertSame($files, Storage::disk('local')->allFiles());
    }

    public function test_inactive_cook_is_rejected_without_changes(): void
    {
        [, $cook] = $this->fixtures();
        $cook->update(['estado' => false]);
        $this->assertRejectedWithoutChanges($cook);
    }

    public function test_inactive_kitchen_role_is_rejected_without_changes(): void
    {
        [, $cook] = $this->fixtures();
        $cook->role->update(['estado' => false]);
        $this->assertRejectedWithoutChanges($cook);
    }

    public function test_closed_parent_is_rejected_without_changes(): void
    {
        [, $cook, $pedido] = $this->fixtures();
        $pedido->update(['estado' => 'cerrado', 'fecha_cierre' => now()]);
        $this->assertRejectedWithoutChanges($cook);
    }

    public function test_deleted_parent_is_rejected_without_changes(): void
    {
        [, $cook, $pedido] = $this->fixtures();
        $pedido->delete();
        $this->assertRejectedWithoutChanges($cook);
    }

    public function test_ready_order_is_rejected_without_changes(): void
    {
        [, $cook, , $order] = $this->fixtures();
        $order->update(['estado' => 'lista', 'fecha_lista' => now()]);
        $this->assertRejectedWithoutChanges($cook);
    }

    public function test_previous_responsible_must_be_an_active_administrator(): void
    {
        [$admin, $cook] = $this->fixtures();
        $admin->update(['estado' => false]);
        $this->assertRejectedWithoutChanges($cook);
    }

    public function test_another_cook_cannot_be_replaced_by_this_repair(): void
    {
        [$admin, $cook] = $this->fixtures();
        $admin->update(['id_rol' => $cook->id_rol]);
        $this->assertRejectedWithoutChanges($cook);
    }

    public function test_backup_failure_prevents_order_and_history_mutations(): void
    {
        [, $cook] = $this->fixtures();
        $before = $this->snapshot();
        $disk = Mockery::mock();
        $disk
            ->shouldReceive('put')
            ->once()
            ->with(Mockery::type('string'), Mockery::type('string'), ['visibility' => 'private'])
            ->andReturnFalse();
        Storage::shouldReceive('disk')->with('local')->once()->andReturn($disk);

        $this->apply($cook)
            ->expectsOutputToContain('No se pudo verificar el respaldo privado.')
            ->assertFailed();

        $this->assertSame($before, $this->snapshot());
    }

    private function assertRejectedWithoutChanges(User $cook): void
    {
        $before = $this->snapshot();
        $this->apply($cook)->assertFailed();
        $this->assertSame($before, $this->snapshot());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    private function apply(User $cook): PendingCommand
    {
        return $this->artisan('soffy:corregir-responsable', [
            'pedido' => 'DEMO-PANEL-001',
            '--cocinero' => $cook->correo,
            '--apply' => true,
        ]);
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['usuarios', 'roles', 'pedidos', 'ordenes_servicio', 'historial_estado_orden'] as $table) {
            $snapshot[$table] = DB::table($table)
                ->orderBy($table === 'usuarios' ? 'id_usuario' : 'id')
                ->get()
                ->map(fn($row): array => (array) $row)
                ->all();
        }

        return $snapshot;
    }

    /** @return array{User, User, Pedido, OrdenServicio} */
    private function fixtures(): array
    {
        Storage::fake('local');
        $this->freezeTime();
        $admin = User::factory()->create(['nombre' => 'Admin']);
        $cook = User::factory()->create([
            'nombre' => 'Cocina',
            'correo' => 'cocinero@example.test',
            'id_rol' => Role::where('nombre', 'Cocina')->value('id'),
        ]);
        $pedido = Pedido::create([
            'codigo' => 'DEMO-PANEL-001',
            'usuario_id' => $admin->id_usuario,
            'tipo' => 'llevar',
            'estado' => 'enviado',
            'fecha_hora' => now()->subMinutes(10),
            'total' => 25,
        ]);
        $order = OrdenServicio::create([
            'pedido_id' => $pedido->id,
            'usuario_cocina_id' => $admin->id_usuario,
            'estado' => 'en_preparacion',
            'fecha_envio' => now()->subMinutes(9),
            'fecha_inicio_preparacion' => now()->subMinutes(8),
        ]);
        $order->historial()->create([
            'usuario_id' => $admin->id_usuario,
            'estado_anterior' => 'pendiente',
            'estado_nuevo' => 'en_preparacion',
            'fecha_hora' => now()->subMinutes(8),
            'observacion' => 'Registro anterior: conservar sin reescribir.',
        ]);

        return [$admin, $cook, $pedido, $order];
    }
}
