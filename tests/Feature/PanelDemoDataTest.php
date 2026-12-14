<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Mesa;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use App\Services\PanelDemoData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class PanelDemoDataTest extends TestCase
{
    use RefreshDatabase;

    private array $actors;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-09-23 15:00:00');
        Storage::fake('local');
        foreach (['Administrador', 'Mesero', 'Cocina'] as $role) {
            $this->actors[$role] = User::factory()->create([
                'id_rol' => Role::where('nombre', $role)->value('id'),
                'estado' => true,
            ]);
        }
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_adds_exactly_five_records_per_panel_without_changing_existing_records_or_users(): void
    {
        $this->existingRecords();
        $before = $this->snapshot();
        $result = app(PanelDemoData::class)->create();

        $expected = [
            'categorias' => 5,
            'productos' => 5,
            'clientes' => 5,
            'mesas' => 5,
            'pedidos' => 5,
            'detalle_pedidos' => 12,
            'ordenes_servicio' => 5,
            'historial_estado_orden' => 14,
        ];
        $this->assertTrue($result['created']);
        $this->assertTrue($result['users_unchanged']);
        $this->assertSame($expected, $result['added']);
        foreach ($expected as $table => $count) {
            $this->assertDatabaseCount($table, count($before[$table]) + $count);
            $this->assertCount($count, $result['ids'][$table]);
            foreach ($before[$table] as $row) {
                $this->assertSame($row, $this->rawRow($table, $row['id']));
            }
        }
        $this->assertSame($before['usuarios'], $this->snapshot()['usuarios']);
        $this->assertSame($before['roles'], $this->snapshot()['roles']);
        $this->assertDatabaseCount('usuarios', 3);

        // The backup is operational data only, taken before inserts, not a credential export.
        Storage::disk('local')->assertExists($result['backup']);
        $backup = json_decode(Storage::disk('local')->get($result['backup']), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(PanelDemoData::TABLES, array_keys($backup['tables']));
        $this->assertArrayNotHasKey('usuarios', $backup['tables']);
        $this->assertArrayNotHasKey('roles', $backup['tables']);
        foreach (PanelDemoData::TABLES as $table) {
            $this->assertSame($before[$table], $backup['tables'][$table]);
        }
        $this->assertStringNotContainsString('"password"', Storage::disk('local')->get($result['backup']));
        $manifest = json_decode(
            Storage::disk('local')->get('demo/panel-demo-5-v1.json'),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        $this->assertSame($result, $manifest);
        $this->assertSame('253.00', $result['demo_closed_total']);

        // A soft-deleted number still belongs to its original table and must not be reused.
        $newTables = Mesa::whereIn('id', $result['ids']['mesas'])->get();
        $this->assertSame([13, 14, 15], $newTables->where('piso', 1)->pluck('numero')->all());
        $this->assertSame([8, 9], $newTables->where('piso', 2)->pluck('numero')->all());
    }

    public function test_demo_order_totals_relations_states_and_complete_histories_are_consistent(): void
    {
        $result = app(PanelDemoData::class)->create();
        $orders = Pedido::with(['detalles.producto', 'mesa', 'cliente', 'ordenServicio.historial'])
            ->whereIn('id', $result['ids']['pedidos'])
            ->orderBy('id')
            ->get();
        $this->assertCount(5, $orders);
        $this->assertSame(
            ['pendiente', 'en_preparacion', 'lista', 'entregada', 'entregada'],
            $orders->map(fn($order) => $order->ordenServicio->estado)->all(),
        );
        $this->assertSame(
            ['enviado', 'enviado', 'enviado', 'cerrado', 'cerrado'],
            $orders->pluck('estado')->all(),
        );
        $this->assertSame(3, $orders->where('estado', 'enviado')->pluck('mesa_id')->unique()->count());
        $this->assertSame(5, $orders->pluck('cliente_id')->unique()->count());
        $this->assertSame(253.0, (float) $orders->where('estado', 'cerrado')->sum('total'));
        $this->assertSame(
            95.0,
            (float) $orders
                ->where('estado', 'cerrado')
                ->filter(fn($order) => $order->fecha_hora->isToday())
                ->sum('total'),
        );
        $this->assertSame(
            158.0,
            (float) $orders
                ->where('estado', 'cerrado')
                ->filter(fn($order) => $order->fecha_hora->isYesterday())
                ->sum('total'),
        );

        $sequence = ['pendiente', 'en_preparacion', 'lista', 'entregada'];
        foreach ($orders as $order) {
            $service = $order->ordenServicio;
            $this->assertNotNull($order->cliente);
            $this->assertSame($this->actors['Mesero']->id_usuario, $order->usuario_id);
            $this->assertSame((float) $order->total, (float) $order->detalles->sum('subtotal'));
            $this->assertSame(
                $order->detalles->count(),
                $order->detalles->pluck('producto_id')->unique()->count(),
            );
            $this->assertTrue($order->fecha_hora->lte($service->fecha_envio));
            $this->assertNull($order->deleted_at);
            foreach ($order->detalles as $detail) {
                $this->assertNotNull($detail->producto);
                $this->assertContains($detail->producto_id, $result['ids']['productos']);
                $this->assertGreaterThanOrEqual(1, $detail->cantidad);
                $this->assertSame(
                    (float) $detail->subtotal,
                    round((float) $detail->precio_unitario * $detail->cantidad, 2),
                );
            }
            if ($order->tipo === 'llevar') {
                $this->assertNull($order->mesa_id);
            } else {
                $this->assertNotNull($order->mesa);
                $this->assertContains($order->mesa->piso, [1, 2]);
            }
            if ($order->estado === 'enviado') {
                $this->assertNull($order->fecha_cierre);
                $this->assertNull($service->fecha_entrega);
                $this->assertSame('ocupada', $order->mesa->estado);
                $this->assertTrue($order->fecha_hora->isToday());
                $this->assertTrue($order->detalles->every(fn($detail) => $detail->producto->disponible));
            } else {
                $this->assertTrue($order->fecha_cierre->equalTo($service->fecha_entrega));
                if ($order->mesa) {
                    $this->assertSame('disponible', $order->mesa->estado);
                }
            }

            $stage = array_search($service->estado, $sequence, true);
            $this->assertSame($stage > 0 ? $this->actors['Cocina']->id_usuario : null, $service->usuario_cocina_id);
            $this->assertSame(
                array_slice($sequence, 0, $stage + 1),
                $service->historial->pluck('estado_nuevo')->all(),
            );
            $timeFields = ['fecha_envio', 'fecha_inicio_preparacion', 'fecha_lista', 'fecha_entrega'];
            $previousTime = $order->fecha_hora;
            foreach ($service->historial as $index => $entry) {
                $this->assertSame($index ? $sequence[$index - 1] : null, $entry->estado_anterior);
                $this->assertSame(
                    in_array($index, [0, 3], true)
                        ? $this->actors['Mesero']->id_usuario
                        : $this->actors['Cocina']->id_usuario,
                    $entry->usuario_id,
                );
                $this->assertTrue($entry->fecha_hora->equalTo($service->{$timeFields[$index]}));
                $this->assertTrue($previousTime->lte($entry->fecha_hora));
                $this->assertTrue($entry->fecha_hora->lte(now()));
                $previousTime = $entry->fecha_hora;
            }
            foreach (array_slice($timeFields, $stage + 1) as $unusedField) {
                $this->assertNull($service->{$unusedField});
            }
        }
        $this->assertSame(1, Mesa::where('estado', 'disponible')->count());
        $this->assertSame(1, Mesa::where('estado', 'reservada')->count());
        $this->assertSame(1, Producto::where('disponible', false)->count());
    }

    public function test_dashboard_and_reports_show_real_demo_activity_without_new_users(): void
    {
        app(PanelDemoData::class)->create();
        $this->actingAs($this->actors['Administrador'])
            ->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('salesToday', fn($value) => (float) $value === 95.0)
            ->assertViewHas('salesMonth', fn($value) => (float) $value === 253.0)
            ->assertViewHas('ordersToday', 4)
            ->assertViewHas('kitchenPending', 1)
            ->assertViewHas('kitchenPreparing', 1)
            ->assertViewHas('kitchenReady', 1)
            ->assertViewHas('kitchenDeliveredToday', 1)
            ->assertViewHas(
                'weeklyActivity',
                fn($days) => $days->count() === 7 &&
                    $days->where('total', '>', 0)->count() === 2 &&
                    (float) $days->sum('total') === 253.0,
            );
        $this->get(route('reports.index'))
            ->assertOk()
            ->assertViewHas('totalSales', 253.0)
            ->assertViewHas('averageTicket', 126.5)
            ->assertViewHas('orders', fn($orders) => $orders->count() === 5)
            ->assertViewHas('closedOrders', fn($orders) => $orders->count() === 2)
            ->assertViewHas(
                'topProducts',
                fn($products) => $products->count() === 5 &&
                    $products->sum('units') === 11 &&
                    (float) $products->sum('sales') === 253.0,
            )
            ->assertViewHas('dailySales', fn($days) => $days->where('total', '>', 0)->count() === 2)
            ->assertViewHas('serviceOrderCount', 5)
            ->assertViewHas('deliveredServiceOrders', 2)
            ->assertViewHas('averagePreparationMinutes', 8)
            ->assertViewHas('servedClients', 2);
        $this->assertDatabaseCount('usuarios', 3);
    }

    public function test_a_second_load_is_idempotent_even_if_a_demo_record_was_edited(): void
    {
        $service = app(PanelDemoData::class);
        $first = $service->create();
        Producto::findOrFail($first['ids']['productos'][0])->update(['precio' => 29.5]);
        $before = $this->snapshot();
        $files = $this->files();
        $second = $service->create();
        $this->assertFalse($second['created']);
        $this->assertEqualsCanonicalizing($first['codes'], $second['codes']);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame($files, $this->files());
    }

    public function test_inspection_is_read_only_before_and_after_loading(): void
    {
        $this->existingRecords();
        $service = app(PanelDemoData::class);
        foreach ([false, true] as $loaded) {
            if ($loaded) {
                $service->create();
            }
            $before = $this->snapshot();
            $files = $this->files();
            $inspection = $service->inspect();
            $this->assertSame($before, $this->snapshot());
            $this->assertSame($files, $this->files());
            $this->assertCount($loaded ? 5 : 0, $inspection['existing_demo_orders']);
            $this->assertCount(3, $inspection['usuarios']);
            foreach (PanelDemoData::TABLES as $table) {
                $this->assertSame(count($before[$table]), $inspection['counts'][$table]);
            }
            foreach ($inspection['usuarios'] as $user) {
                $this->assertArrayNotHasKey('password', $user);
                $this->assertArrayNotHasKey('remember_token', $user);
            }
        }
    }

    public function test_partial_order_load_is_rejected_without_duplicating_or_overwriting_data(): void
    {
        Pedido::create([
            'codigo' => 'DEMO-PANEL-001',
            'usuario_id' => $this->actors['Mesero']->id_usuario,
            'tipo' => 'llevar',
            'estado' => 'abierto',
            'fecha_hora' => now(),
            'total' => 0,
        ]);
        $this->assertRejectedWithoutChanges('carga demo parcial');
    }

    public function test_partial_catalog_load_is_rejected_even_without_demo_orders(): void
    {
        Categoria::create([
            'nombre' => 'Carga demo incompleta',
            'descripcion' => PanelDemoData::MARKER,
            'activo' => true,
        ]);
        $this->assertRejectedWithoutChanges('carga demo parcial');
    }

    public function test_soft_deleted_name_collision_does_not_restore_or_replace_original_records(): void
    {
        $category = Categoria::create(['nombre' => 'Pollos a la brasa (Demo)', 'activo' => true]);
        $category->delete();
        $this->assertRejectedWithoutChanges('nombre demo ya está utilizado');
        $this->assertSoftDeleted($category);
    }

    private function assertRejectedWithoutChanges(string $message): void
    {
        $before = $this->snapshot();
        $files = $this->files();
        try {
            app(PanelDemoData::class)->create();
            $this->fail('A conflicting or partial load must not create or overwrite records.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
        $this->assertSame($before, $this->snapshot());
        $this->assertSame($files, $this->files());
    }

    private function existingRecords(): void
    {
        $category = Categoria::create(['nombre' => 'Categoría existente', 'activo' => true]);
        $product = Producto::create([
            'categoria_id' => $category->id,
            'nombre' => 'Producto existente',
            'precio' => 16,
            'disponible' => true,
        ]);
        $client = Cliente::create(['nombre' => 'Cliente existente']);
        $table = Mesa::create(['piso' => 1, 'numero' => 3, 'capacidad' => 4, 'estado' => 'ocupada']);
        $retired = Mesa::create(['piso' => 1, 'numero' => 12, 'capacidad' => 2, 'estado' => 'inactiva']);
        $retired->delete();
        Mesa::create(['piso' => 2, 'numero' => 7, 'capacidad' => 4, 'estado' => 'reservada']);
        $order = Pedido::create([
            'codigo' => 'PED-EXISTENTE',
            'cliente_id' => $client->id,
            'mesa_id' => $table->id,
            'usuario_id' => $this->actors['Mesero']->id_usuario,
            'tipo' => 'mesa',
            'estado' => 'enviado',
            'fecha_hora' => now()->subMinutes(20),
            'total' => 32,
        ]);
        $order->detalles()->create([
            'producto_id' => $product->id,
            'cantidad' => 2,
            'precio_unitario' => 16,
            'subtotal' => 32,
        ]);
        $service = $order
            ->ordenServicio()
            ->create(['estado' => 'pendiente', 'fecha_envio' => now()->subMinutes(19)]);
        $service->historial()->create([
            'usuario_id' => $this->actors['Mesero']->id_usuario,
            'estado_anterior' => null,
            'estado_nuevo' => 'pendiente',
            'fecha_hora' => now()->subMinutes(19),
        ]);
    }

    private function snapshot(): array
    {
        return collect([...PanelDemoData::TABLES, 'usuarios', 'roles'])
            ->mapWithKeys(
                fn($table) => [
                    $table => json_decode(
                        DB::table($table)->orderBy($table === 'usuarios' ? 'id_usuario' : 'id')->get()->toJson(),
                        true,
                        512,
                        JSON_THROW_ON_ERROR,
                    ),
                ],
            )
            ->all();
    }

    private function rawRow(string $table, int $id): array
    {
        return json_decode(
            json_encode(DB::table($table)->find($id), JSON_THROW_ON_ERROR),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    }

    private function files(): array
    {
        return collect(Storage::disk('local')->allFiles())
            ->sort()
            ->mapWithKeys(
                fn($path) => [
                    $path => Storage::disk('local')->get($path),
                ],
            )
            ->all();
    }
}
