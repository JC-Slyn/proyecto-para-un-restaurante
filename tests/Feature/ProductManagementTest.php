<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_edit_form_opens_with_its_current_category_even_when_inactive(): void
    {
        $this->actingAs(User::factory()->create());
        $current = Categoria::create(['nombre' => 'Pollos', 'activo' => true, 'orden_visual' => 1]);
        $active = Categoria::create(['nombre' => 'Bebidas', 'activo' => true, 'orden_visual' => 2]);
        Categoria::create(['nombre' => 'Otra categoría inactiva', 'activo' => false, 'orden_visual' => 3]);
        $product = Producto::create([
            'categoria_id' => $current->id,
            'nombre' => 'Pollo para editar',
            'precio' => '55.50',
            'disponible' => true,
            'orden_visual' => 1,
        ]);

        foreach ([true, false] as $isActive) {
            $current->update(['activo' => $isActive]);
            $response = $this->get(route('menu.index', ['editar' => $product->id]))
                ->assertOk()
                ->assertSeeFormatted('Editar producto')
                ->assertSeeFormatted('Guardar cambios')
                ->assertSeeFormatted('value="Pollo para editar"', false)
                ->assertSeeFormatted('value="55.50"', false)
                ->assertSeeFormatted('action="' . e(route('menu.update', $product)) . '"', false)
                ->assertViewHas('editingProduct', fn($editing) => $editing->is($product))
                ->assertViewHas(
                    'categories',
                    fn($categories) => $categories->modelKeys() === [$current->id, $active->id],
                );
            $this->assertMatchesRegularExpression(
                '/<details[^>]*id="registro"[^>]*\\bopen\\b/',
                $response->getContent(),
            );
        }
    }

    public function test_product_routes_require_authentication(): void
    {
        $category = Categoria::create(['nombre' => 'Pollos', 'activo' => true, 'orden_visual' => 1]);
        $product = Producto::create([
            'categoria_id' => $category->id,
            'nombre' => 'Pollo entero',
            'precio' => 80,
            'disponible' => true,
            'orden_visual' => 1,
        ]);

        $this->post('/menu')->assertRedirect('/login');
        $this->put(route('menu.update', $product))->assertRedirect('/login');
        $this->delete(route('menu.destroy', $product))->assertRedirect('/login');
    }

    public function test_authenticated_user_can_create_a_product(): void
    {
        $user = User::factory()->create();
        $category = Categoria::create(['nombre' => 'Pollos', 'activo' => true, 'orden_visual' => 1]);

        $this->actingAs($user)
            ->post('/menu', [
                'categoria_id' => $category->id,
                'nombre' => 'Pollo a la brasa',
                'descripcion' => 'Pollo entero con papas y ensalada.',
                'precio' => '85.50',
                'tiempo_preparacion' => 35,
                'disponible' => '1',
                'orden_visual' => 1,
            ])
            ->assertRedirect('/menu')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('productos', [
            'nombre' => 'Pollo a la brasa',
            'categoria_id' => $category->id,
            'precio' => 85.5,
            'tiempo_preparacion' => 35,
            'disponible' => true,
        ]);
    }

    public function test_product_requires_an_existing_category_and_valid_price(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/menu')
            ->post('/menu', [
                'categoria_id' => 999,
                'nombre' => 'Producto inválido',
                'precio' => '-1',
                'disponible' => '1',
                'orden_visual' => 0,
            ])
            ->assertRedirect('/menu')
            ->assertSessionHasErrors(['categoria_id', 'precio']);
    }

    public function test_preparation_time_is_validated_before_conversion_to_an_integer(): void
    {
        $this->actingAs(User::factory()->create());
        $category = Categoria::create(['nombre' => 'Pollos', 'activo' => true]);
        foreach (['12.5', '12 minutos'] as $time) {
            $this->post('/menu', [
                'categoria_id' => $category->id,
                'nombre' => 'Pollo nuevo',
                'precio' => '30.00',
                'tiempo_preparacion' => $time,
                'disponible' => 1,
                'orden_visual' => 0,
            ])->assertSessionHasErrors('tiempo_preparacion');
        }
        $this->assertDatabaseCount('productos', 0);
    }

    public function test_new_products_cannot_be_assigned_to_an_inactive_category(): void
    {
        $this->actingAs(User::factory()->create());
        $category = Categoria::create(['nombre' => 'Archivada', 'activo' => false]);
        $data = [
            'categoria_id' => $category->id,
            'nombre' => 'Producto anterior',
            'precio' => '30.00',
            'disponible' => 1,
            'orden_visual' => 0,
        ];
        $this->post('/menu', $data)->assertSessionHasErrors('categoria_id');
        $this->assertDatabaseCount('productos', 0);

        // Existing products may keep their current category while editing other fields.
        $product = Producto::create($data);
        $this->put(
            route('menu.update', $product),
            array_replace($data, ['precio' => '35.00']),
        )->assertSessionHasNoErrors();
        $this->assertSame('35.00', $product->fresh()->precio);
    }

    public function test_an_existing_product_can_be_edited_after_its_category_was_archived(): void
    {
        $this->actingAs(User::factory()->create());
        $category = Categoria::create(['nombre' => 'Categoría anterior', 'activo' => true]);
        $other = Categoria::create(['nombre' => 'Otra archivada', 'activo' => true]);
        $data = [
            'categoria_id' => $category->id,
            'nombre' => 'Pollo tradicional',
            'precio' => '30.00',
            'disponible' => 1,
            'orden_visual' => 0,
        ];
        $product = Producto::create($data);
        $category->delete();
        $other->delete();

        $this->get(route('menu.index', ['editar' => $product->id]))
            ->assertOk()
            ->assertViewHas('categories', fn($categories) => $categories->modelKeys() === [$category->id])
            ->assertSeeFormatted('Guardar cambios');
        $this->put(
            route('menu.update', $product),
            array_replace($data, ['precio' => '40.00']),
        )->assertSessionHasNoErrors();
        $this->assertSame('40.00', $product->fresh()->precio);

        $this->put(
            route('menu.update', $product),
            array_replace($data, ['categoria_id' => $other->id]),
        )->assertSessionHasErrors('categoria_id');
        $this->post('/menu', array_replace($data, ['nombre' => 'Producto nuevo']))->assertSessionHasErrors(
            'categoria_id',
        );
        $this->assertDatabaseCount('productos', 1);
    }

    public function test_product_name_must_be_unique(): void
    {
        $user = User::factory()->create();
        $category = Categoria::create(['nombre' => 'Bebidas', 'activo' => true, 'orden_visual' => 1]);
        Producto::create([
            'categoria_id' => $category->id,
            'nombre' => 'Limonada',
            'precio' => 12,
            'disponible' => true,
            'orden_visual' => 1,
        ]);

        $this->actingAs($user)
            ->from('/menu')
            ->post('/menu', [
                'categoria_id' => $category->id,
                'nombre' => 'Limonada',
                'precio' => 14,
                'disponible' => '1',
                'orden_visual' => 2,
            ])
            ->assertRedirect('/menu')
            ->assertSessionHasErrors('nombre');
    }

    public function test_authenticated_user_can_update_a_product(): void
    {
        $user = User::factory()->create();
        $category = Categoria::create(['nombre' => 'Pollos', 'activo' => true, 'orden_visual' => 1]);
        $product = Producto::create([
            'categoria_id' => $category->id,
            'nombre' => 'Cuarto de pollo',
            'precio' => 30,
            'disponible' => true,
            'orden_visual' => 1,
        ]);

        $this->actingAs($user)
            ->put(route('menu.update', $product), [
                'categoria_id' => $category->id,
                'nombre' => 'Cuarto de pollo especial',
                'descripcion' => 'Incluye papas y ensalada.',
                'precio' => '35.00',
                'tiempo_preparacion' => 20,
                'disponible' => '0',
                'orden_visual' => 2,
            ])
            ->assertRedirect('/menu')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('productos', [
            'id' => $product->id,
            'nombre' => 'Cuarto de pollo especial',
            'precio' => 35,
            'disponible' => false,
        ]);
    }

    public function test_authenticated_user_can_soft_delete_a_product(): void
    {
        $user = User::factory()->create();
        $category = Categoria::create(['nombre' => 'Guarniciones', 'activo' => true, 'orden_visual' => 1]);
        $product = Producto::create([
            'categoria_id' => $category->id,
            'nombre' => 'Papas fritas',
            'precio' => 15,
            'disponible' => true,
            'orden_visual' => 1,
        ]);

        $this->actingAs($user)
            ->delete(route('menu.destroy', $product))
            ->assertRedirect('/menu')
            ->assertSessionHas('success');

        $this->assertSoftDeleted($product);
    }

    public function test_product_list_can_be_searched_and_filtered(): void
    {
        $user = User::factory()->create();
        $chicken = Categoria::create(['nombre' => 'Pollos', 'activo' => true, 'orden_visual' => 1]);
        $drinks = Categoria::create(['nombre' => 'Bebidas', 'activo' => true, 'orden_visual' => 2]);
        Producto::create([
            'categoria_id' => $chicken->id,
            'nombre' => 'Pollo familiar',
            'precio' => 100,
            'disponible' => true,
            'orden_visual' => 1,
        ]);
        Producto::create([
            'categoria_id' => $drinks->id,
            'nombre' => 'Refresco',
            'precio' => 10,
            'disponible' => false,
            'orden_visual' => 2,
        ]);

        $this->actingAs($user)
            ->get('/menu?buscar=Pollo&categoria=' . $chicken->id . '&estado=disponibles')
            ->assertOk()
            ->assertSeeFormatted('Pollo familiar')
            ->assertDontSeeFormatted('Refresco');
    }

    public function test_menu_shows_product_information_and_statistics(): void
    {
        $user = User::factory()->create();
        $category = Categoria::create(['nombre' => 'Pollos', 'activo' => true, 'orden_visual' => 1]);
        Producto::create([
            'categoria_id' => $category->id,
            'nombre' => 'Pollo entero',
            'descripcion' => 'Con papas.',
            'precio' => 89.9,
            'tiempo_preparacion' => 30,
            'disponible' => true,
            'orden_visual' => 1,
        ]);

        $this->actingAs($user)
            ->get('/menu')
            ->assertOk()
            ->assertSeeFormatted('Pollo entero')
            ->assertSeeFormatted('Pollos')
            ->assertSeeFormatted('Bs 89,90')
            ->assertSeeFormatted('30 min')
            ->assertSeeFormatted('Disponible');
    }
}
