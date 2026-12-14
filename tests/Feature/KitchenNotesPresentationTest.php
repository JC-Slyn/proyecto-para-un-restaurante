<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KitchenNotesPresentationTest extends TestCase
{
    use RefreshDatabase;

    private const DEMO_NOTE = '[DEMO-PANEL-5-V1] Pedido ficticio para demostración. No representa una venta real.';

    public function test_demo_disclaimer_does_not_appear_in_any_active_kitchen_column_for_administrator_or_cook(): void
    {
        $administrator = User::factory()->create();
        $cook = User::factory()->create(['id_rol' => Role::where('nombre', 'Cocina')->value('id')]);

        foreach (['pendiente', 'en_preparacion', 'lista'] as $state) {
            $this->createOrder($administrator, self::DEMO_NOTE, $state);
        }

        $before = $this->orderSnapshot();

        foreach ([$administrator, $cook] as $user) {
            $response = $this->actingAs($user)
                ->get(route('cocina.index'))
                ->assertOk()
                ->assertDontSee('Pedido ficticio para demostración.')
                ->assertDontSee('No representa una venta real.')
                ->assertDontSee('[DEMO-PANEL-5-V1]')
                ->assertDontSee('class="kitchen-note"', false);

            foreach (Pedido::all() as $order) {
                $response->assertSee($order->codigo);
            }
        }

        $this->assertSame($before, $this->orderSnapshot());
    }

    public function test_general_notes_are_hidden_in_every_kitchen_column_but_kept_in_storage_and_order_editor(): void
    {
        $administrator = User::factory()->create();
        $cook = User::factory()->create(['id_rol' => Role::where('nombre', 'Cocina')->value('id')]);
        $orders = [];
        foreach (
            [
                'pendiente' => 'para el cocinero',
                'en_preparacion' => 'Servir las salsas aparte.',
                'lista' => 'Entregar en la puerta.',
            ]
            as $state => $note
        ) {
            $orders[] = $this->createOrder($administrator, $note, $state, 'Sin cebolla.');
        }
        $before = $this->orderSnapshot();

        foreach ([$administrator, $cook] as $user) {
            $response = $this->actingAs($user)
                ->get(route('cocina.index'))
                ->assertOk()
                ->assertDontSee('class="kitchen-note"', false)
                ->assertSee('Sin cebolla.');
            foreach ($orders as $order) {
                $response->assertSee($order->codigo)->assertDontSee($order->observacion);
            }
        }

        foreach ($orders as $order) {
            $this->assertSame($order->observacion, $order->fresh()->observacion);
            $this->actingAs($administrator)
                ->get(route('pedidos.index', ['editar' => $order->id]))
                ->assertOk()
                ->assertSee('Observación general')
                ->assertSee('value="' . e($order->observacion) . '"', false)
                ->assertSee('value="Sin cebolla."', false);
        }
        $this->assertSame($before, $this->orderSnapshot());
    }

    public function test_general_note_after_demo_prefix_stays_hidden_without_changing_storage_or_order_editor(): void
    {
        $administrator = User::factory()->create();
        $order = $this->createOrder($administrator, self::DEMO_NOTE . ' Sin picante.', 'en_preparacion');
        $before = $this->orderSnapshot();

        $this->actingAs($administrator)
            ->get(route('cocina.index'))
            ->assertOk()
            ->assertDontSee('class="kitchen-note"', false)
            ->assertDontSee('Sin picante.')
            ->assertDontSee('No representa una venta real.')
            ->assertDontSee('[DEMO-PANEL-5-V1]');

        $this->assertSame(self::DEMO_NOTE . ' Sin picante.', $order->fresh()->observacion);
        $this->get(route('pedidos.index', ['editar' => $order->id]))
            ->assertOk()
            ->assertSee('value="' . e(self::DEMO_NOTE . ' Sin picante.') . '"', false);
        $this->assertSame($before, $this->orderSnapshot());
    }

    public function test_null_and_empty_observations_do_not_render_empty_kitchen_warnings(): void
    {
        $administrator = User::factory()->create();

        foreach ([null, '', '   '] as $note) {
            $this->createOrder($administrator, $note);
        }

        $this->actingAs($administrator)
            ->get(route('cocina.index'))
            ->assertOk()
            ->assertDontSee('class="kitchen-note"', false);
    }

    public function test_general_notes_stay_hidden_and_product_notes_remain_visible_and_html_escaped(): void
    {
        $administrator = User::factory()->create();
        $cook = User::factory()->create(['id_rol' => Role::where('nombre', 'Cocina')->value('id')]);
        $orderNote = '<script>alert("pedido")</script>';
        $productNote = '<img src=x onerror=alert("producto")>';
        $order = $this->createOrder(
            $administrator,
            self::DEMO_NOTE . ' ' . $orderNote,
            'lista',
            $productNote,
        );
        $before = $this->orderSnapshot();

        foreach ([$administrator, $cook] as $user) {
            $this->actingAs($user)
                ->get(route('cocina.index'))
                ->assertOk()
                ->assertDontSee('class="kitchen-note"', false)
                ->assertDontSee($orderNote)
                ->assertDontSee($orderNote, false)
                ->assertSee($productNote)
                ->assertDontSee($productNote, false);
        }

        $this->actingAs($administrator)
            ->get(route('pedidos.index', ['editar' => $order->id]))
            ->assertOk()
            ->assertSee('value="' . e(self::DEMO_NOTE . ' ' . $orderNote) . '"', false)
            ->assertDontSee($orderNote, false);
        $this->assertSame(self::DEMO_NOTE . ' ' . $orderNote, $order->fresh()->observacion);
        $this->assertSame($productNote, $order->detalles()->firstOrFail()->observacion);
        $this->assertSame($before, $this->orderSnapshot());
    }

    private function createOrder(
        User $user,
        ?string $note,
        string $state = 'pendiente',
        ?string $productNote = null,
    ): Pedido {
        $category = Categoria::firstOrCreate(['nombre' => 'Pollos'], ['activo' => true, 'orden_visual' => 1]);
        $product = Producto::firstOrCreate(
            ['nombre' => 'Pollo familiar'],
            [
                'categoria_id' => $category->id,
                'precio' => 90,
                'disponible' => true,
                'orden_visual' => 1,
            ],
        );

        $order = Pedido::create([
            'codigo' => 'NOTAS-' . str_pad((string) (Pedido::count() + 1), 3, '0', STR_PAD_LEFT),
            'usuario_id' => $user->id_usuario,
            'tipo' => 'llevar',
            'estado' => 'enviado',
            'fecha_hora' => now()->subMinutes(10),
            'total' => 90,
            'observacion' => $note,
        ]);
        $order->detalles()->create([
            'producto_id' => $product->id,
            'cantidad' => 1,
            'precio_unitario' => 90,
            'subtotal' => 90,
            'observacion' => $productNote,
        ]);
        $order->ordenServicio()->create([
            'estado' => $state,
            'fecha_envio' => now()->subMinutes(9),
            'fecha_inicio_preparacion' => $state !== 'pendiente' ? now()->subMinutes(7) : null,
            'fecha_lista' => $state === 'lista' ? now()->subMinute() : null,
        ]);

        return $order;
    }

    private function orderSnapshot(): array
    {
        return collect(['pedidos', 'detalle_pedidos', 'ordenes_servicio', 'historial_estado_orden'])
            ->mapWithKeys(fn(string $table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])
            ->all();
    }
}
