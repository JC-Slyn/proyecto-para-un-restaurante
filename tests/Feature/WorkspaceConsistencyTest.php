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
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class WorkspaceConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_controls_share_styles_and_role_layouts_render(): void
    {
        $fixtures = [];
        $actors = [];
        foreach (['Administrador', 'Mesero', 'Cocina'] as $role) {
            $user = User::factory()->create([
                'nombre' => 'Equipo Soffy',
                'id_rol' => Role::where('nombre', $role)->value('id'),
            ]);
            $actors[$role] = $user;
        }
        $category = Categoria::create(['nombre' => 'Platos de prueba', 'activo' => true]);
        $product = Producto::create([
            'categoria_id' => $category->id,
            'nombre' => 'Pollo de prueba',
            'precio' => 35,
            'disponible' => true,
        ]);
        $client = Cliente::create([
            'nombre' => 'Cliente de prueba',
            'telefono' => '70000000',
        ]);
        $firstService = null;
        foreach (['pendiente', 'en_preparacion', 'lista', 'entregada'] as $index => $state) {
            $table = Mesa::create([
                'piso' => ($index % 2) + 1,
                'numero' => $index + 1,
                'capacidad' => 4,
                'estado' => $state === 'entregada' ? 'disponible' : 'ocupada',
            ]);
            $order = Pedido::create([
                'codigo' => 'REV-' . ($index + 1),
                'usuario_id' => $actors['Mesero']->id_usuario,
                'cliente_id' => $client->id,
                'mesa_id' => $table->id,
                'tipo' => 'mesa',
                'estado' => $state === 'entregada' ? 'cerrado' : 'enviado',
                'fecha_hora' => now()->subMinutes(20),
                'fecha_cierre' => $state === 'entregada' ? now() : null,
                'total' => 35,
            ]);
            $order->detalles()->create([
                'producto_id' => $product->id,
                'cantidad' => 1,
                'precio_unitario' => 35,
                'subtotal' => 35,
            ]);
            $service = $order->ordenServicio()->create([
                'estado' => $state,
                'fecha_envio' => now()->subMinutes(15),
                'fecha_inicio_preparacion' => $index > 0 ? now()->subMinutes(10) : null,
                'fecha_lista' => $index > 1 ? now()->subMinutes(5) : null,
                'fecha_entrega' => $state === 'entregada' ? now() : null,
            ]);
            $service->historial()->create([
                'usuario_id' => $actors['Cocina']->id_usuario,
                'estado_anterior' => null,
                'estado_nuevo' => $state,
                'fecha_hora' => now(),
                'observacion' => 'Registro exclusivo de prueba visual.',
            ]);
            $firstService ??= $service;
        }
        foreach ($actors as $role => $user) {
            $response = $this->actingAs($user)
                ->get('/dashboard')
                ->assertOk()
                ->assertSee('role-priorities', false)
                ->assertSee('service-alerts', false);
            $fixtures['dashboard-' . $role] = $response->getContent();
        }
        $this->actingAs($actors['Administrador']);
        foreach (['menu', 'clientes', 'mesas', 'usuarios', 'pedidos', 'menu/categorias'] as $page) {
            $response = $this->get('/' . $page . '?nuevo=1')
                ->assertOk()
                ->assertSee('class="workspace-editor"', false);
            $fixtures[str_replace('/', '-', $page)] = $response->getContent();
        }
        foreach (['cocina', 'ordenes-servicio', 'reportes'] as $page) {
            $fixtures[$page] = $this->get('/' . $page)
                ->assertOk()
                ->getContent();
        }
        $fixtures['ordenes-detalle'] = $this->get('/ordenes-servicio?ver=' . $firstService->id)
            ->assertOk()
            ->getContent();
        $this->post('/logout')->assertRedirect();
        $fixtures['login'] = $this->get('/login')->assertOk()->getContent();
        $this->assertFileExists(resource_path('css/workspace-consistency.css'));
        // Optional artifacts for visual QA, from SQLite fixtures only (never live data).
        if (getenv('SOFFY_RENDER_FIXTURES') === '1') {
            $directory = storage_path('framework/testing/workspace-previews');
            File::ensureDirectoryExists($directory);
            foreach ($fixtures as $name => $html) {
                File::put($directory . '/' . $name . '.html', $html);
            }
        }
    }
}
