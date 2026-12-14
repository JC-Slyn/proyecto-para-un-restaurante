<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ButtonHierarchyPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_cooking_and_editing_actions_keep_their_semantics(): void
    {
        $admin = User::factory()->create(['id_rol' => Role::where('nombre', 'Administrador')->value('id')]);
        $cook = User::factory()->create(['id_rol' => Role::where('nombre', 'Cocina')->value('id')]);
        $category = Categoria::create(['nombre' => 'Categoría visual', 'activo' => true]);
        $product = Producto::create([
            'categoria_id' => $category->id,
            'nombre' => 'Pollo de prueba',
            'precio' => 35,
            'disponible' => true,
        ]);
        $editableOrder = null;
        foreach (['abierto', 'pendiente', 'en_preparacion'] as $index => $state) {
            $order = Pedido::create([
                'codigo' => 'BTN-' . ($index + 1),
                'usuario_id' => $admin->id_usuario,
                'tipo' => 'llevar',
                'estado' => $state === 'abierto' ? 'abierto' : 'enviado',
                'fecha_hora' => now(),
                'total' => 35,
            ]);
            $order->detalles()->create([
                'producto_id' => $product->id,
                'cantidad' => 1,
                'precio_unitario' => 35,
                'subtotal' => 35,
            ]);
            if ($state === 'abierto') {
                $editableOrder = $order;
            } else {
                $order->ordenServicio()->create([
                    'estado' => $state,
                    'fecha_envio' => now(),
                    'fecha_inicio_preparacion' => $state === 'en_preparacion' ? now() : null,
                ]);
            }
        }
        $kitchen = $this->actingAs($cook)
            ->get('/cocina')
            ->assertOk()
            ->assertSeeFormatted('class="category-secondary-button" data-kitchen-refresh', false)
            ->assertSeeFormatted('Iniciar preparación')
            ->assertSeeFormatted('Marcar como lista')
            ->assertSeeFormatted('Actualiza cada comanda conforme avance su preparación.')
            ->assertDontSeeFormatted('Supervisa las comandas.')
            ->assertDontSeeFormatted('@else')
            ->assertDontSeeFormatted('@can')
            ->assertDontSeeFormatted('@endcan')
            ->assertDontSeeFormatted('class="kitchen-cancel-button"', false);
        $this->actingAs($admin)
            ->get('/cocina')
            ->assertOk()
            ->assertSeeFormatted('Actualiza cada comanda conforme avance su preparación.')
            ->assertDontSeeFormatted('Supervisa las comandas.')
            ->assertDontSeeFormatted('@else')
            ->assertDontSeeFormatted('@can')
            ->assertDontSeeFormatted('@endcan');
        $editing = $this->actingAs($admin)
            ->get('/pedidos?editar=' . $editableOrder->id)
            ->assertOk()
            ->assertSeeFormatted('Cancelar edición')
            ->assertSeeFormatted('Guardar pedido')
            ->assertSeeFormatted('class="category-icon-button order-remove-line"', false)
            ->assertSeeFormatted('class="order-state-button is-danger"', false);
        $menu = $this->get('/menu?editar=' . $product->id)
            ->assertOk()
            ->assertSeeFormatted('class="category-secondary-button">Cancelar</a>', false)
            ->assertSeeFormatted('class="category-icon-button is-danger"', false);

        if (getenv('SOFFY_RENDER_FIXTURES') === '1') {
            $directory = storage_path('framework/testing/button-previews');
            File::ensureDirectoryExists($directory);
            foreach (
                ['cocina-Cocina' => $kitchen, 'pedidos-editar' => $editing, 'menu-editar' => $menu]
                as $name => $response
            ) {
                File::put($directory . '/' . $name . '.html', $response->getContent());
            }
        }
    }
}
