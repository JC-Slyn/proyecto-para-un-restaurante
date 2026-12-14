<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Mesa;
use App\Models\OrdenServicio;
use App\Models\Pedido;
use App\Models\Producto;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Resumen: reúne indicadores, actividad semanal y pedidos según el perfil.
     */
    public function index(): View
    {
        $user = request()->user();

        $weekly = collect();
        if ($user->isAdministrator()) {
            $totals = Pedido::where('estado', 'cerrado')
                ->whereBetween('fecha_hora', [today()->subDays(6), now()->endOfDay()])
                ->selectRaw('DATE(fecha_hora) fecha, SUM(total) total, COUNT(*) cantidad')
                ->groupByRaw('DATE(fecha_hora)')
                ->get()
                ->keyBy('fecha');
            for ($days = 6; $days >= 0; $days--) {
                $day = today()->subDays($days);
                $entry = $totals->get($day->toDateString());
                $weekly->push([
                    'fecha' => $day->toDateString(),
                    'dia' => $day->translatedFormat('D'),
                    'total' => (float) ($entry?->total ?? 0),
                    'cantidad' => (int) ($entry?->cantidad ?? 0),
                ]);
            }
        }

        return view('dashboard', [
            'recentOrders' => $user->can('manage-orders')
                ? Pedido::with(['mesa', 'cliente'])
                    ->orderByDesc('fecha_hora')
                    ->orderByDesc('id')
                    ->limit(5)
                    ->get()
                : collect(),
            'weeklyActivity' => $weekly,
            'dashboardRole' => $user->role?->nombre,
            'ordersToday' => Pedido::whereDate('fecha_hora', today())->count(),
            'salesToday' => $user->isAdministrator()
                ? Pedido::whereDate('fecha_hora', today())->where('estado', 'cerrado')->sum('total')
                : null,
            'salesMonth' => $user->isAdministrator()
                ? Pedido::whereYear('fecha_hora', today()->year)
                    ->whereMonth('fecha_hora', today()->month)
                    ->where('estado', 'cerrado')
                    ->sum('total')
                : null,
            'clientCount' => Cliente::count(),
            'availableTables' => Mesa::where('estado', 'disponible')->count(),
            'occupiedTables' => Mesa::where('estado', 'ocupada')->count(),
            'pendingOrders' => Pedido::whereIn('estado', ['abierto', 'enviado'])->count(),
            'unavailableProducts' => Producto::where('disponible', false)->count(),
            'kitchenPending' => OrdenServicio::where('estado', 'pendiente')->count(),
            'kitchenPreparing' => OrdenServicio::where('estado', 'en_preparacion')->count(),
            'kitchenReady' => OrdenServicio::where('estado', 'lista')->count(),
            'kitchenDeliveredToday' => OrdenServicio::where('estado', 'entregada')
                ->whereDate('fecha_entrega', today())
                ->count(),
        ]);
    }
}
