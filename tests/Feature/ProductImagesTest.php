<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Mesa;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImagesTest extends TestCase
{
    use RefreshDatabase;

    private function photo(string $name = 'photo.png', int $width = 64, int $height = 64): File
    {
        // Valid RGB PNG fixture; no GD dependency or XAMPP configuration change.
        $chunk = fn($type, $data) => pack('N', strlen($data)) .
            $type .
            $data .
            pack('N', crc32($type . $data));
        $png =
            "\x89PNG\r\n\x1a\n" .
            $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0)) .
            $chunk('IDAT', gzcompress(str_repeat("\0" . str_repeat("\x50\xa0\x80", $width), $height))) .
            $chunk('IEND', '');

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    private function data(): array
    {
        $category = Categoria::create(['nombre' => 'Pollos', 'activo' => true]);

        return [
            'categoria_id' => $category->id,
            'nombre' => 'Pollo especial',
            'precio' => '45.50',
            'disponible' => 1,
            'orden_visual' => 0,
        ];
    }

    public function test_admin_can_upload_and_view_a_private_product_photo(): void
    {
        Storage::fake('local');
        $data = $this->data();
        $this->actingAs(User::factory()->create())
            ->post('/menu', $data + ['imagen' => $this->photo('pollo.jpg', 400, 300)])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/menu');
        $product = Producto::firstOrFail();
        Storage::disk('local')->assertExists($product->imagen);
        $this->get($product->imagen_url)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/menu')->assertOk()->assertSeeFormatted('data-image-zoom', false);
        $this->get(route('menu.index', ['editar' => $product->id]))
            ->assertOk()
            ->assertSeeFormatted('Editar producto')
            ->assertSeeFormatted('Quitar imagen actual al guardar')
            ->assertSeeFormatted('src="' . $product->imagen_url . '"', false);
        $this->get('/pedidos')
            ->assertOk()
            ->assertSeeFormatted('data-pick-product', false)
            ->assertSeeFormatted($product->imagen_url, false);
        $this->post('/logout');
        $this->get($product->imagen_url)->assertRedirect('/login');
    }

    public function test_image_is_optional_and_existing_photo_is_kept_on_normal_edit(): void
    {
        Storage::fake('local');
        $data = $this->data();
        $this->actingAs(User::factory()->create())
            ->post('/menu', $data)
            ->assertSessionHasNoErrors();
        $product = Producto::firstOrFail();
        $this->assertNull($product->imagen);
        $this->get(route('menu.imagen', $product))->assertNotFound();
        $this->put(
            route('menu.update', $product),
            $data + ['imagen' => $this->photo('foto.png')],
        )->assertSessionHasNoErrors();
        $path = $product->fresh()->imagen;
        $this->put(route('menu.update', $product), $data)->assertSessionHasNoErrors();
        $this->assertSame($path, $product->fresh()->imagen);
        $this->put(
            route('menu.update', $product),
            $data + ['quitar_imagen' => 1],
        )->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->imagen);
        $this->get(route('menu.imagen', $product))->assertNotFound();
    }

    public function test_invalid_and_oversized_uploads_are_rejected_without_creating_products(): void
    {
        Storage::fake('local');
        $data = $this->data();
        $this->actingAs(User::factory()->create());
        foreach (
            [
                UploadedFile::fake()->create('archivo.php', 2, 'text/plain'),
                UploadedFile::fake()->create('foto.svg', 2, 'image/svg+xml'),
                $this->photo('grande.jpg')->size(2049),
                $this->photo('ancha.png', 4100, 10),
            ]
            as $file
        ) {
            $this->post('/menu', $data + ['imagen' => $file])->assertSessionHasErrors('imagen');
        }
        $this->assertDatabaseCount('productos', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_waiter_and_cook_cannot_upload_product_photos(): void
    {
        Storage::fake('local');
        $data = $this->data();
        foreach (['Mesero', 'Cocina'] as $role) {
            $user = User::factory()->create(['id_rol' => Role::where('nombre', $role)->value('id')]);
            $this->actingAs($user)
                ->post('/menu', $data + ['imagen' => $this->photo('foto.jpg')])
                ->assertForbidden();
        }
        $this->assertDatabaseCount('productos', 0);
    }

    public function test_table_with_existing_active_order_cannot_be_double_booked_even_if_status_is_stale(): void
    {
        $user = User::factory()->create();
        $data = $this->data();
        $product = Producto::create($data);
        $mesa = Mesa::create(['piso' => 1, 'numero' => 1, 'estado' => 'disponible', 'capacidad' => 4]);
        $payload = [
            'tipo' => 'mesa',
            'mesa_id' => $mesa->id,
            'detalles' => [['producto_id' => $product->id, 'cantidad' => 1]],
        ];
        $this->actingAs($user)->post('/pedidos', $payload)->assertSessionHasNoErrors();
        $mesa->update(['estado' => 'disponible']);
        $this->post('/pedidos', $payload)->assertSessionHasErrors('mesa_id');
        $this->assertDatabaseCount('pedidos', 1);
    }

    public function test_dashboard_shows_real_weekly_activity_without_placeholder(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertSeeFormatted('Actividad semanal')
            ->assertSeeFormatted('weekly-chart', false)
            ->assertDontSeeFormatted('Resumen en preparación')
            ->assertViewHas(
                'weeklyActivity',
                fn($days) => $days->count() === 7 && $days->sum('total') === 0.0,
            );
    }
}
