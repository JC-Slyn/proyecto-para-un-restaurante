<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Cliente;
use App\Models\OrdenServicio;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportManagementTest extends TestCase
{
    use RefreshDatabase;

    private function administrator(): User
    {
        return User::factory()->create([
            'id_rol' => Role::where('nombre', 'Administrador')->value('id'),
            'estado' => true,
        ]);
    }

    public function test_report_routes_require_an_authenticated_administrator(): void
    {
        $this->get('/reportes')->assertRedirect('/login');

        $regularUser = User::factory()->create([
            'id_rol' => Role::where('nombre', 'Mesero')->value('id'),
            'estado' => true,
        ]);
        $this->actingAs($regularUser)->get('/reportes')->assertForbidden();
        $this->actingAs($regularUser)->get('/reportes/exportar')->assertForbidden();

        $this->actingAs($this->administrator())
            ->get('/reportes')
            ->assertOk()
            ->assertSee('Resumen de resultados');
    }

    public function test_all_orders_can_be_read_on_screen_in_the_selected_period(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin);
        for ($i = 1; $i <= 13; $i++) {
            Pedido::create([
                'codigo' => sprintf('PED-R%03d', $i),
                'usuario_id' => $admin->id_usuario,
                'tipo' => 'llevar',
                'estado' => 'cerrado',
                'fecha_hora' => today()->addHours(8),
                'total' => 20,
            ]);
        }

        $range = ['desde' => today()->toDateString(), 'hasta' => today()->toDateString()];
        $first = $this->get(route('reports.index', $range))
            ->assertOk()->assertSee('PED-R013')->assertDontSee('PED-R001')
            ->assertDontSee('/reportes/imprimir')->assertViewHas('totalSales', 260.0);
        $next = $first->viewData('detail')->nextPageUrl();
        $this->assertStringContainsString('desde=' . $range['desde'], $next);
        $this->get($next)->assertOk()->assertSee('PED-R001')->assertDontSee('PED-R013')
            ->assertViewHas('totalSales', 260.0);
        $this->get('/reportes/imprimir')->assertNotFound();
    }

    public function test_report_calculates_sales_products_and_kitchen_metrics(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        $administrator = $this->administrator();
        $category = Categoria::create(['nombre' => 'Pollos', 'estado' => true]);
        $product = Producto::create([
            'categoria_id' => $category->id,
            'nombre' => 'Pollo especial',
            'precio' => 25,
            'tiempo_preparacion' => 20,
            'disponible' => true,
            'orden_visual' => 1,
        ]);
        $order = Pedido::create([
            'codigo' => 'PED-000001',
            'usuario_id' => $administrator->id_usuario,
            'tipo' => 'llevar',
            'estado' => 'cerrado',
            'fecha_hora' => now(),
            'fecha_cierre' => now(),
            'total' => 50,
        ]);
        $order->detalles()->create([
            'producto_id' => $product->id,
            'cantidad' => 2,
            'precio_unitario' => 25,
            'subtotal' => 50,
        ]);
        OrdenServicio::create([
            'pedido_id' => $order->id,
            'usuario_cocina_id' => $administrator->id_usuario,
            'estado' => 'entregada',
            'fecha_envio' => now()->subMinutes(30),
            'fecha_inicio_preparacion' => now()->subMinutes(25),
            'fecha_lista' => now()->subMinutes(5),
            'fecha_entrega' => now(),
        ]);

        $this->actingAs($administrator)
            ->get('/reportes?desde=' . today()->toDateString() . '&hasta=' . today()->toDateString())
            ->assertOk()
            ->assertSee('Bs 50,00')
            ->assertSee('Pollo especial')
            ->assertSee('2 unid.')
            ->assertSee('20 min');
    }

    public function test_report_can_be_exported_as_csv(): void
    {
        $administrator = $this->administrator();
        Pedido::create([
            'codigo' => 'PED-EXPORT',
            'usuario_id' => $administrator->id_usuario,
            'tipo' => 'llevar',
            'estado' => 'cerrado',
            'fecha_hora' => now(),
            'fecha_cierre' => now(),
            'total' => 35.5,
        ]);

        $response = $this->actingAs($administrator)->get(
            '/reportes/exportar?desde=' . today()->toDateString() . '&hasta=' . today()->toDateString(),
        );

        $response->assertOk()->assertDownload();
        $this->assertStringContainsString('PED-EXPORT', $response->streamedContent());
    }

    public function test_report_rejects_an_invalid_date_range(): void
    {
        $administrator = $this->administrator();

        $this->actingAs($administrator)
            ->get('/reportes?desde=2026-09-10&hasta=2026-09-01')
            ->assertSessionHasErrors('hasta');
    }

    public function test_reports_validate_the_final_date_range_when_one_date_is_omitted(): void
    {
        $this->travelTo(Carbon::parse('2026-09-23 12:00:00'));
        $this->actingAs($this->administrator());
        foreach (['reports.index', 'reports.export'] as $route) {
            foreach ([['desde' => '2026-09-24'], ['hasta' => '2026-08-31']] as $range) {
                $this->get(route($route, $range))->assertSessionHasErrors('hasta');
            }
            $this->get(route($route, ['desde' => '2026-09-01', 'hasta' => '2026-09-23']))->assertOk();
        }
    }

    public function test_report_export_treats_user_entered_names_as_text_not_spreadsheet_formulas(): void
    {
        $administrator = $this->administrator();
        $administrator->update(['nombre' => '@SUM(1;1)']);
        $client = Cliente::create(['nombre' => '=1+1']);
        Pedido::create([
            'codigo' => 'PED-SEGURO',
            'usuario_id' => $administrator->id_usuario,
            'cliente_id' => $client->id,
            'tipo' => 'llevar',
            'estado' => 'cerrado',
            'fecha_hora' => now(),
            'fecha_cierre' => now(),
            'total' => '35.50',
        ]);
        $response = $this->actingAs($administrator)->get(route('reports.export'))->assertOk();
        $lines = explode("\n", trim($response->streamedContent()));
        $row = str_getcsv($lines[1], ';');
        $this->assertSame("'=1+1", $row[4]);
        $this->assertSame("'@SUM(1;1)", $row[5]);
        $this->assertSame('35.50', $row[7]);
    }
}
