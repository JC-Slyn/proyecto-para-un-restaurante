<?php

namespace App\Http\Controllers;

use App\Models\OrdenServicio;
use App\Services\OrdenServicioManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CocinaController extends Controller
{
    /**
     * Tablero: agrupa las comandas por etapa de preparación.
     */
    public function index(): View
    {
        $orders = OrdenServicio::query()
            ->with(['pedido.detalles.producto', 'pedido.mesa', 'pedido.cliente'])
            ->whereIn('estado', ['pendiente', 'en_preparacion', 'lista'])
            ->orderBy('fecha_envio')
            ->get()
            ->groupBy('estado');

        return view('cocina.index', [
            'orders' => $orders,
            'pendingCount' => ($orders['pendiente'] ?? collect())->count(),
            'preparingCount' => ($orders['en_preparacion'] ?? collect())->count(),
            'readyCount' => ($orders['lista'] ?? collect())->count(),
            'deliveredToday' => OrdenServicio::where('estado', 'entregada')
                ->whereDate('fecha_entrega', today())
                ->count(),
        ]);
    }

    /**
     * Acciones: valida el cambio permitido al actor y lo delega al servicio de órdenes.
     */
    public function update(
        Request $request,
        OrdenServicio $ordenServicio,
        OrdenServicioManager $manager,
    ): RedirectResponse {
        $allowedStatuses = $request->user()->isAdministrator()
            ? ['en_preparacion', 'lista', 'entregada', 'cancelada']
            : ($request->user()->hasRole('Cocina')
                ? ['en_preparacion', 'lista']
                : []);

        $data = $request->validate(
            [
                'estado' => ['required', Rule::in($allowedStatuses)],
                'observacion' => ['nullable', 'string', 'max:255'],
            ],
            [
                'estado.in' => 'Tu rol no tiene permiso para realizar este cambio de estado.',
            ],
        );

        $manager->cambiarEstado(
            $ordenServicio,
            $data['estado'],
            $request->user()->id_usuario,
            $data['observacion'] ?? null,
        );

        return back()->with('success', "La orden de {$ordenServicio->pedido->codigo} fue actualizada.");
    }
}
