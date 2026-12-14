<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_category_page_requires_authentication(): void
    {
        $this->get('/menu/categorias')->assertRedirect('/login');
    }

    public function test_authenticated_user_can_create_a_category(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/menu/categorias', [
                'nombre' => 'Pollos',
                'descripcion' => 'Platos principales de pollo.',
                'activo' => '1',
                'orden_visual' => 1,
            ])
            ->assertRedirect('/menu/categorias')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('categorias', [
            'nombre' => 'Pollos',
            'activo' => true,
            'orden_visual' => 1,
        ]);
    }

    public function test_category_name_must_be_unique(): void
    {
        $user = User::factory()->create();
        Categoria::create([
            'nombre' => 'Bebidas',
            'activo' => true,
            'orden_visual' => 0,
        ]);

        $this->actingAs($user)
            ->from('/menu/categorias')
            ->post('/menu/categorias', [
                'nombre' => 'Bebidas',
                'activo' => '1',
                'orden_visual' => 1,
            ])
            ->assertRedirect('/menu/categorias')
            ->assertSessionHasErrors('nombre');
    }

    public function test_authenticated_user_can_update_a_category(): void
    {
        $user = User::factory()->create();
        $category = Categoria::create([
            'nombre' => 'Bebidas',
            'activo' => true,
            'orden_visual' => 0,
        ]);

        $this->actingAs($user)
            ->put(route('categorias.update', $category), [
                'nombre' => 'Bebidas frías',
                'descripcion' => 'Refrescos y jugos.',
                'activo' => '0',
                'orden_visual' => 2,
            ])
            ->assertRedirect('/menu/categorias')
            ->assertSessionHas('success');

        $this->assertDatabaseHas('categorias', [
            'id' => $category->id,
            'nombre' => 'Bebidas frías',
            'activo' => false,
            'orden_visual' => 2,
        ]);
    }

    public function test_authenticated_user_can_soft_delete_a_category(): void
    {
        $user = User::factory()->create();
        $category = Categoria::create([
            'nombre' => 'Guarniciones',
            'activo' => true,
            'orden_visual' => 0,
        ]);

        $this->actingAs($user)
            ->delete(route('categorias.destroy', $category))
            ->assertRedirect('/menu/categorias')
            ->assertSessionHas('success');

        $this->assertSoftDeleted($category);
    }

    public function test_category_list_can_be_searched_and_filtered(): void
    {
        $user = User::factory()->create();
        Categoria::create(['nombre' => 'Pollos', 'activo' => true, 'orden_visual' => 1]);
        Categoria::create(['nombre' => 'Postres', 'activo' => false, 'orden_visual' => 2]);

        $this->actingAs($user)
            ->get('/menu/categorias?buscar=Pollos&estado=activas')
            ->assertOk()
            ->assertSee('Pollos')
            ->assertDontSee('Postres');
    }
}
