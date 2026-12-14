<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\Mesa;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportCsvPresentationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-23 12:00:00'));
    }

    private function administrator(array $attributes = []): User
    {
        return User::factory()->create(
            array_merge(
                [
                    'id_rol' => Role::where('nombre', 'Administrador')->value('id'),
                    'estado' => true,
                ],
                $attributes,
            ),
        );
    }

    private function order(User $user, array $attributes = []): Pedido
    {
        return Pedido::create(
            array_merge(
                [
                    'codigo' => 'CSV-' . (Pedido::withTrashed()->count() + 1),
                    'usuario_id' => $user->id_usuario,
                    'tipo' => 'llevar',
                    'estado' => 'cerrado',
                    'fecha_hora' => now(),
                    'fecha_cierre' => now(),
                    'total' => '35.50',
                ],
                $attributes,
            ),
        );
    }

    /** @return array<int, array<int, string|null>> */
    private function rows(string $csv): array
    {
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, substr($csv, 3));
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, 0, ';', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }

    public function test_export_has_clear_spanish_headers_utf8_and_stable_columns(): void
    {
        $user = $this->administrator(['nombre' => 'José; "Encargado"']);
        $client = Cliente::create(['nombre' => 'María; "Pérez"']);
        $table = Mesa::create(['piso' => 2, 'numero' => 8, 'capacidad' => 4, 'estado' => 'disponible']);
        $order = $this->order($user, [
            'cliente_id' => $client->id,
            'mesa_id' => $table->id,
            'tipo' => 'mesa',
        ]);

        $response = $this->actingAs($user)
            ->get(
                route('reports.export', [
                    'desde' => '2026-09-23',
                    'hasta' => '2026-09-23',
                ]),
            )
            ->assertOk()
            ->assertDownload('reporte-pollos-soffy-2026-09-23-a-2026-09-23.csv');
        $this->assertSame('text/csv; charset=UTF-8', $response->headers->get('Content-Type'));
        $csv = $response->streamedContent();
        $rows = $this->rows($csv);

        $this->assertSame(
            [
                'Código del pedido',
                'Fecha y hora',
                'Tipo de atención',
                'Ubicación',
                'Cliente',
                'Responsable',
                'Estado del pedido',
                'Importe del pedido (Bs)',
                'Unidades',
                'Venta cerrada (Bs)',
                'Origen',
            ],
            $rows[0],
        );
        $this->assertSame(
            [
                $order->codigo,
                '23/09/2026 12:00',
                'Mesa',
                'Piso 2 - Mesa 8',
                'María; "Pérez"',
                'José; "Encargado"',
                'Cerrado',
                '35.50',
                '0',
                '35.50',
                'Operación',
            ],
            $rows[1],
        );
        $this->assertCount(2, $rows);
        $this->assertStringContainsString('"María; ""Pérez"""', $csv);
        $this->assertSame(0, preg_match('/(?<!\r)\n/', $csv), 'Las filas utilizan CRLF.');
    }

    public function test_export_separates_closed_sales_from_non_sales_and_marks_demo_data(): void
    {
        $user = $this->administrator();
        foreach (['abierto', 'enviado', 'cancelado', 'cerrado'] as $state) {
            $this->order($user, ['estado' => $state, 'fecha_cierre' => $state === 'cerrado' ? now() : null]);
        }
        $this->order($user, ['total' => '12.25', 'observacion' => '[DEMO-PANEL-5-V1] Venta ficticia.']);

        $rows = $this->rows(
            $this->actingAs($user)->get(route('reports.export'))->assertOk()->streamedContent(),
        );
        $this->assertCount(6, $rows);
        $data = array_slice($rows, 1);
        $this->assertSame(['0.00', '0.00', '0.00', '35.50', '12.25'], array_column($data, 9));
        $this->assertSame(
            ['Operación', 'Operación', 'Operación', 'Operación', 'Demostración'],
            array_column($data, 10),
        );
        $this->assertEqualsWithDelta(47.75, array_sum(array_column($data, 9)), 0.001);
        $this->assertSame(['35.50', '35.50', '35.50', '35.50', '12.25'], array_column($data, 7));
    }

    public function test_export_counts_units_in_one_eager_loaded_query(): void
    {
        $user = $this->administrator();
        $category = Categoria::create(['nombre' => 'Platos', 'activo' => true]);
        $product = Producto::create([
            'categoria_id' => $category->id,
            'nombre' => 'Pollo',
            'precio' => '10.00',
            'tiempo_preparacion' => 20,
            'disponible' => true,
        ]);
        foreach ([2, 3, 4] as $quantity) {
            $order = $this->order($user, ['total' => $quantity * 10]);
            $order->detalles()->create([
                'producto_id' => $product->id,
                'cantidad' => $quantity,
                'precio_unitario' => '10.00',
                'subtotal' => $quantity * 10,
            ]);
        }

        DB::enableQueryLog();
        $rows = $this->rows(
            $this->actingAs($user)->get(route('reports.export'))->assertOk()->streamedContent(),
        );
        $detailQueries = collect(DB::getQueryLog())->filter(
            fn(array $query): bool => str_contains($query['query'], 'detalle_pedidos'),
        );
        DB::disableQueryLog();

        $this->assertSame(['2', '3', '4'], array_column(array_slice($rows, 1), 8));
        $this->assertCount(1, $detailQueries, 'La exportación no debe consultar detalles por cada pedido.');
    }

    public function test_export_includes_both_date_boundaries_and_excludes_other_dates_and_deleted_orders(): void
    {
        $user = $this->administrator();
        foreach (
            [
                'BEFORE' => '2026-09-21 23:59:59',
                'FIRST' => '2026-09-22 00:00:00',
                'LAST' => '2026-09-23 23:59:59',
                'AFTER' => '2026-09-24 00:00:00',
            ]
            as $code => $date
        ) {
            $this->order($user, ['codigo' => $code, 'fecha_hora' => $date]);
        }
        $this->order($user, ['codigo' => 'DELETED'])->delete();

        $rows = $this->rows(
            $this->actingAs($user)
                ->get(
                    route('reports.export', [
                        'desde' => '2026-09-22',
                        'hasta' => '2026-09-23',
                    ]),
                )
                ->assertOk()
                ->streamedContent(),
        );
        $this->assertSame(['FIRST', 'LAST'], array_column(array_slice($rows, 1), 0));
    }

    public function test_empty_export_contains_only_the_header_without_summary_rows(): void
    {
        $rows = $this->rows(
            $this->actingAs($this->administrator())
                ->get(route('reports.export'))
                ->assertOk()
                ->streamedContent(),
        );

        $this->assertCount(1, $rows);
        $this->assertCount(11, $rows[0]);
    }

    public function test_csv_quotes_special_characters_and_neutralizes_spreadsheet_formulas(): void
    {
        $user = $this->administrator(['nombre' => '@SUM(1;1)']);
        $values = ['=1+1', '+SUM(1;1)', '-2+3', '@SUM(1;1)', "\t=1+1", "\n=1+1", '  =1+1', "\u{200B}=1+1"];
        foreach ($values as $index => $value) {
            $client = Cliente::create(['nombre' => $value]);
            $this->order($user, ['codigo' => '=1+' . $index, 'cliente_id' => $client->id]);
        }

        $rows = $this->rows(
            $this->actingAs($user)->get(route('reports.export'))->assertOk()->streamedContent(),
        );
        foreach (array_slice($rows, 1) as $index => $row) {
            $this->assertCount(11, $row);
            $this->assertSame("'=1+" . $index, $row[0]);
            $this->assertSame("'" . $values[$index], $row[4]);
            $this->assertSame("'@SUM(1;1)", $row[5]);
            $this->assertSame('35.50', $row[7]);
        }
    }

    public function test_export_retains_permission_and_date_validation(): void
    {
        $this->get(route('reports.export'))->assertRedirect('/login');
        foreach (['Mesero', 'Cocina'] as $role) {
            $user = User::factory()->create([
                'id_rol' => Role::where('nombre', $role)->value('id'),
                'estado' => true,
            ]);
            $this->actingAs($user)->get(route('reports.export'))->assertForbidden();
        }
        $this->actingAs($this->administrator());
        foreach (
            [
                ['desde' => 'no-es-fecha', 'hasta' => '2026-09-23'],
                ['desde' => '2026-09-24', 'hasta' => '2026-09-23'],
                ['desde' => '2024-01-01', 'hasta' => '2026-09-23'],
            ]
            as $range
        ) {
            $this->get(route('reports.export', $range))->assertSessionHasErrors();
        }
    }
}
