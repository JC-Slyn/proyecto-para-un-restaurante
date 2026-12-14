<?php

namespace App\Http\Controllers;

use App\Models\OrdenServicio;
use App\Models\Pedido;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteController extends Controller
{
    /**
     * Consulta: muestra los indicadores del período solicitado.
     */
    public function index(Request $request): View
    {
        return view('reportes.index', $this->reportData($request));
    }

    /**
     * Cálculos: reúne ingresos, productos, estados y tiempos de cocina del período.
     */
    private function reportData(Request $request): array
    {
        [$from, $to] = $this->dateRange($request);

        $orders = Pedido::query()
            ->with(['cliente', 'mesa', 'usuario', 'detalles.producto', 'ordenServicio'])
            ->whereBetween('fecha_hora', [$from, $to])
            ->latest('fecha_hora')
            ->orderByDesc('id')
            ->get();
        $closedOrders = $orders->where('estado', 'cerrado');
        $serviceOrders = OrdenServicio::query()
            ->with('usuarioCocina')
            ->whereBetween('fecha_envio', [$from, $to])
            ->get();

        $dailySales = collect(
            CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay()),
        )->map(function (Carbon $day) use ($closedOrders): array {
            $dayOrders = $closedOrders->filter(
                fn(Pedido $order): bool => $order->fecha_hora->isSameDay($day),
            );

            return [
                'date' => $day->toDateString(),
                'label' => $day->translatedFormat('d M'),
                'total' => (float) $dayOrders->sum('total'),
                'orders' => $dayOrders->count(),
            ];
        });

        $topProducts = $closedOrders->flatMap->detalles
            ->groupBy('producto_id')
            ->map(
                fn(Collection $details): array => [
                    'nombre' => $details->first()->producto?->nombre ?? 'Producto eliminado',
                    'units' => (int) $details->sum('cantidad'),
                    'sales' => (float) $details->sum('subtotal'),
                ],
            )
            ->sortByDesc('units')
            ->take(5)
            ->values();

        $preparationTimes = $serviceOrders
            ->filter(
                fn(OrdenServicio $order): bool => $order->fecha_inicio_preparacion !== null &&
                    $order->fecha_lista !== null,
            )
            ->map(
                fn(OrdenServicio $order): float => $order->fecha_inicio_preparacion->diffInMinutes(
                    $order->fecha_lista,
                ),
            );

        $statusLabels = [
            'abierto' => 'Abiertos',
            'enviado' => 'Enviados',
            'cerrado' => 'Cerrados',
            'cancelado' => 'Cancelados',
        ];

        // El detalle comparte los mismos pedidos que los totales del período.
        $perPage = 12;
        $lastPage = max(1, (int) ceil($orders->count() / $perPage));
        $page = min($lastPage, LengthAwarePaginator::resolveCurrentPage());
        $detail = new LengthAwarePaginator($orders->forPage($page, $perPage), $orders->count(), $perPage, $page);
        $detail->withPath(route('reports.index'))
            ->appends(['desde' => $from->toDateString(), 'hasta' => $to->toDateString()])
            ->fragment('detalle-pedidos');

        return [
            'detail' => $detail,
            'from' => $from,
            'to' => $to,
            'orders' => $orders,
            'closedOrders' => $closedOrders,
            'totalSales' => (float) $closedOrders->sum('total'),
            'averageTicket' => $closedOrders->count() > 0 ? (float) $closedOrders->avg('total') : 0,
            'servedClients' => $closedOrders->pluck('cliente_id')->filter()->unique()->count(),
            'dailySales' => $dailySales,
            'maxDailySales' => max((float) $dailySales->max('total'), 1),
            'topProducts' => $topProducts,
            'orderStatuses' => collect($statusLabels)->map(
                fn(string $label, string $status): array => [
                    'status' => $status,
                    'label' => $label,
                    'count' => $orders->where('estado', $status)->count(),
                ],
            ),
            'tableOrders' => $orders->where('tipo', 'mesa')->count(),
            'takeawayOrders' => $orders->where('tipo', 'llevar')->count(),
            'serviceOrderCount' => $serviceOrders->count(),
            'deliveredServiceOrders' => $serviceOrders->where('estado', 'entregada')->count(),
            'cancelledServiceOrders' => $serviceOrders->where('estado', 'cancelada')->count(),
            'averagePreparationMinutes' => $preparationTimes->isNotEmpty()
                ? (int) round($preparationTimes->avg())
                : null,
        ];
    }

    /**
     * Exportación: genera el archivo CSV de los pedidos filtrados.
     */
    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->dateRange($request);
        $orders = Pedido::query()
            ->with(['cliente', 'mesa', 'usuario', 'detalles'])
            ->whereBetween('fecha_hora', [$from, $to])
            ->oldest('fecha_hora')
            ->orderBy('id')
            ->get();

        $filename = "reporte-pollos-soffy-{$from->toDateString()}-a-{$to->toDateString()}.csv";

        return response()->streamDownload(
            function () use ($orders): void {
                $output = fopen('php://output', 'wb');
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv(
                    $output,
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
                    ';',
                    '"',
                    '',
                    "\r\n",
                );

                foreach ($orders as $order) {
                    fputcsv(
                        $output,
                        [
                            $this->csvText($order->codigo),
                            $order->fecha_hora->format('d/m/Y H:i'),
                            $order->tipo === 'mesa' ? 'Mesa' : 'Para llevar',
                            $order->mesa ? "Piso {$order->mesa->piso} - Mesa {$order->mesa->numero}" : '—',
                            $this->csvText($order->cliente?->nombre ?? 'Consumidor final'),
                            $this->csvText($order->usuario?->nombre ?? 'Usuario eliminado'),
                            ucfirst(str_replace('_', ' ', $order->estado)),
                            number_format((float) $order->total, 2, '.', ''),
                            (int) $order->detalles->sum('cantidad'),
                            number_format(
                                $order->estado === 'cerrado' ? (float) $order->total : 0,
                                2,
                                '.',
                                '',
                            ),
                            str_contains($order->observacion ?? '', '[DEMO-PANEL-5-V1]')
                                ? 'Demostración'
                                : 'Operación',
                        ],
                        ';',
                        '"',
                        '',
                        "\r\n",
                    );
                }

                fclose($output);
            },
            $filename,
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    /**
     * Seguridad: evita interpretar los textos exportados como fórmulas de una hoja de cálculo.
     */
    private function csvText(string $value): string
    {
        // Quoting CSV fields alone does not stop spreadsheet formula execution.
        return preg_match('/^[\p{Z}\p{C}\s]*[=+\-@]|^[\t\r\n]/u', $value) ? "'" . $value : $value;
    }

    /**
     * Período: valida y normaliza las fechas utilizadas por todas las salidas del reporte.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function dateRange(Request $request): array
    {
        $data = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $from = isset($data['desde'])
            ? Carbon::parse($data['desde'])->startOfDay()
            : now()->startOfMonth()->startOfDay();
        $to = isset($data['hasta']) ? Carbon::parse($data['hasta'])->endOfDay() : now()->endOfDay();

        if ($to->lt($from)) {
            throw ValidationException::withMessages([
                'hasta' => 'La fecha final debe ser igual o posterior a la fecha inicial.',
            ]);
        }

        if ($from->diffInDays($to) > 366) {
            throw ValidationException::withMessages([
                'hasta' => 'El período del reporte no puede superar 366 días.',
            ]);
        }

        return [$from, $to];
    }
}
