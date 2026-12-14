<?php

namespace Tests\Feature;

use App\Models\Mesa;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TableManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_table_routes_require_authentication(): void
    {
        $this->get('/mesas')->assertRedirect('/login');
        $this->post('/mesas')->assertRedirect('/login');
    }

    public function test_summary_cards_filter_tables_and_preserve_floor_navigation(): void
    {
        $user = User::factory()->create();
        foreach ([1, 2] as $floor) {
            foreach (['disponible', 'ocupada', 'reservada', 'inactiva'] as $index => $status) {
                Mesa::create([
                    'piso' => $floor,
                    'numero' => $index + 1,
                    'capacidad' => 4,
                    'estado' => $status,
                ]);
            }
        }

        foreach ([1, 2] as $floor) {
            foreach (['disponible', 'ocupada', 'reservada'] as $status) {
                $response = $this->actingAs($user)->get(
                    route('mesas.index', ['piso' => $floor, 'estado' => $status]),
                );
                $response
                    ->assertOk()
                    ->assertViewHas('selectedFloor', $floor)
                    ->assertViewHas(
                        'tables',
                        fn($tables) => $tables->flatten()->count() === 2 &&
                            $tables->flatten()->every(fn($table) => $table->estado === $status),
                    )
                    ->assertViewHas('totalTables', 8)
                    ->assertViewHas('occupiedTables', 2);
                foreach (['disponible', 'ocupada', 'reservada'] as $filter) {
                    $response->assertSeeFormatted(
                        'href="' . e(route('mesas.index', ['piso' => $floor, 'estado' => $filter])) . '"',
                        false,
                    );
                }
                $response->assertSeeFormatted(
                    'href="' . e(route('mesas.index', ['piso' => $floor])) . '"',
                    false,
                );
                $response->assertSeeFormatted(
                    'href="' .
                        e(route('mesas.index', ['piso' => $floor === 1 ? 2 : 1, 'estado' => $status])) .
                        '"',
                    false,
                );
                $response->assertSeeFormatted('aria-current="true"', false);
            }
        }

        $this->get(route('mesas.index', ['piso' => 2]))
            ->assertOk()
            ->assertViewHas('tables', fn($tables) => $tables->flatten()->count() === 8);
    }

    public function test_empty_filtered_floor_explains_how_to_find_other_tables(): void
    {
        Mesa::create(['piso' => 2, 'numero' => 1, 'capacidad' => 4, 'estado' => 'ocupada']);
        $this->actingAs(User::factory()->create())
            ->get('/mesas?piso=1&estado=ocupada')
            ->assertOk()
            ->assertSeeFormatted('No hay mesas ocupadas en este piso')
            ->assertSeeFormatted('Consulta el otro piso o selecciona Total de mesas para quitar el filtro.');
    }

    public function test_user_can_create_tables_on_both_floors(): void
    {
        $user = User::factory()->create();

        foreach ([1, 2] as $floor) {
            $this->actingAs($user)
                ->post('/mesas', [
                    'piso' => $floor,
                    'numero' => 1,
                    'capacidad' => 4,
                    'estado' => 'disponible',
                    'descripcion' => "Mesa del piso {$floor}",
                ])
                ->assertRedirect('/mesas?piso=' . $floor);
        }

        $this->assertDatabaseCount('mesas', 2);
        $this->assertDatabaseHas('mesas', ['piso' => 1, 'numero' => 1]);
        $this->assertDatabaseHas('mesas', ['piso' => 2, 'numero' => 1]);
    }

    public function test_table_number_cannot_repeat_on_the_same_floor(): void
    {
        $user = User::factory()->create();
        Mesa::create(['piso' => 1, 'numero' => 4, 'capacidad' => 4, 'estado' => 'disponible']);

        $this->actingAs($user)
            ->from('/mesas')
            ->post('/mesas', [
                'piso' => 1,
                'numero' => 4,
                'capacidad' => 2,
                'estado' => 'disponible',
            ])
            ->assertRedirect('/mesas')
            ->assertSessionHasErrors(['numero' => 'Mesa ocupada']);
    }

    public function test_user_can_create_an_occupied_table_on_both_floors(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/mesas')->assertOk()->assertSeeFormatted('>Ocupada</option>', false);

        foreach ([1, 2] as $floor) {
            $this->post('/mesas', [
                'piso' => $floor,
                'numero' => 1,
                'capacidad' => 4,
                'estado' => 'ocupada',
            ])
                ->assertRedirect('/mesas?piso=' . $floor)
                ->assertSessionHasNoErrors();

            $this->assertDatabaseHas('mesas', ['piso' => $floor, 'numero' => 1, 'estado' => 'ocupada']);
        }
    }

    public function test_user_can_manually_occupy_and_release_a_table_without_active_orders(): void
    {
        $user = User::factory()->create();
        $table = Mesa::create(['piso' => 1, 'numero' => 1, 'capacidad' => 4, 'estado' => 'disponible']);

        foreach (['ocupada', 'disponible'] as $status) {
            $this->actingAs($user)
                ->put(route('mesas.update', $table), [
                    'piso' => 1,
                    'numero' => 1,
                    'capacidad' => 4,
                    'estado' => $status,
                ])
                ->assertRedirect('/mesas?piso=1')
                ->assertSessionHasNoErrors();

            $this->assertDatabaseHas('mesas', ['id' => $table->id, 'estado' => $status]);
        }
    }

    public function test_occupied_table_with_active_order_cannot_be_manually_released(): void
    {
        $user = User::factory()->create();
        $table = Mesa::create(['piso' => 1, 'numero' => 1, 'capacidad' => 4, 'estado' => 'ocupada']);
        $order = Pedido::create([
            'codigo' => 'PED-000001',
            'mesa_id' => $table->id,
            'usuario_id' => $user->id_usuario,
            'tipo' => 'mesa',
            'estado' => 'abierto',
            'fecha_hora' => now(),
            'total' => 0,
        ]);

        foreach (['abierto', 'enviado'] as $status) {
            $order->update(['estado' => $status]);
            $this->actingAs($user)
                ->from('/mesas')
                ->put(route('mesas.update', $table), [
                    'piso' => 1,
                    'numero' => 1,
                    'capacidad' => 4,
                    'estado' => 'disponible',
                ])
                ->assertRedirect('/mesas')
                ->assertSessionHas('error');

            $this->assertDatabaseHas('mesas', ['id' => $table->id, 'estado' => 'ocupada']);
        }
    }

    public function test_user_can_update_and_soft_delete_a_table(): void
    {
        $user = User::factory()->create();
        $table = Mesa::create(['piso' => 1, 'numero' => 3, 'capacidad' => 4, 'estado' => 'disponible']);

        $this->actingAs($user)
            ->put(route('mesas.update', $table), [
                'piso' => 2,
                'numero' => 8,
                'capacidad' => 6,
                'estado' => 'reservada',
            ])
            ->assertRedirect('/mesas?piso=2');

        $this->assertDatabaseHas('mesas', [
            'id' => $table->id,
            'piso' => 2,
            'numero' => 8,
            'estado' => 'reservada',
        ]);

        $this->actingAs($user)->delete(route('mesas.destroy', $table))->assertRedirect('/mesas?piso=2');
        $this->assertSoftDeleted($table);
    }
}
