<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_routes_require_authentication(): void
    {
        $this->get('/clientes')->assertRedirect('/login');
        $this->post('/clientes')->assertRedirect('/login');
    }

    public function test_user_can_create_and_update_a_client(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/clientes', [
                'nombre' => 'María Pérez',
                'telefono' => '70000000',
                'correo' => 'maria@example.com',
                'direccion' => 'Zona central',
                'notas' => 'Cliente frecuente',
            ])
            ->assertRedirect('/clientes')
            ->assertSessionHas('success');

        $client = Cliente::firstOrFail();
        $this->actingAs($user)
            ->put(route('clientes.update', $client), [
                'nombre' => 'María Pérez López',
                'telefono' => '71111111',
                'correo' => 'maria@example.com',
            ])
            ->assertRedirect('/clientes');

        $this->assertDatabaseHas('clientes', [
            'id' => $client->id,
            'nombre' => 'María Pérez López',
            'telefono' => '71111111',
        ]);
    }

    public function test_client_search_and_forms_use_contact_data_without_an_access_status(): void
    {
        $user = User::factory()->create();
        $client = Cliente::create(['nombre' => 'Ana Flores', 'telefono' => '70000001']);
        Cliente::create(['nombre' => 'Carlos Lima', 'telefono' => '70000002']);

        $this->actingAs($user)
            ->get('/clientes?buscar=Ana')
            ->assertOk()
            ->assertSee('Ana Flores')
            ->assertDontSee('Carlos Lima');

        $this->get(route('clientes.index', ['editar' => $client->id, 'estado' => 'inactivos']))
            ->assertOk()
            ->assertSee('Ana Flores')
            ->assertSee('Carlos Lima')
            ->assertDontSee('name="activo"', false)
            ->assertDontSee('name="estado"', false);
    }

    public function test_user_can_soft_delete_a_client(): void
    {
        $user = User::factory()->create();
        $client = Cliente::create(['nombre' => 'Cliente temporal']);

        $this->actingAs($user)->delete(route('clientes.destroy', $client))->assertRedirect('/clientes');
        $this->assertSoftDeleted($client);
    }
}
