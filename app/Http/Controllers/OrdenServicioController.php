<?php

namespace App\Http\Controllers;

use App\Models\OrdenServicio;
use App\Services\OrdenServicioManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrdenServicioController extends Controller
{
    /**
     * Seguimiento: filtra las órdenes y carga el detalle e historial seleccionados.
     */
    public function index(Request $request): View
    {
        $search = trim($request->string('buscar')->toString());
        $status = $request->string('estado')->toString();
        $todayOnly = $status === 'entregada' && $request->string('periodo')->toString() === 'hoy';

        $orders = OrdenServicio::query()
            ->with(['pedido.mesa', 'pedido.cliente', 'usuarioCocina'])
            ->when(
                $search !== '',
                fn($query) => $query->whereHas(
                    'pedido',
                    fn($pedidoQuery) => $pedidoQuery
                        ->where('codigo', 'like', "%{$search}%")
                        ->orWhereHas(
                            'cliente',
                            fn($clientQuery) => $clientQuery->where('nombre', 'like', "%{$search}%"),
                        ),
                ),
            )
            ->when(
                in_array($status, ['pendiente', 'en_preparacion', 'lista', 'entregada', 'cancelada'], true),
                fn($query) => $query->where('estado', $status),
            )
            ->when($todayOnly, fn($query) => $query->whereDate('fecha_entrega', today()))
            ->latest('fecha_envio')
            ->paginate(12)
            ->withQueryString();

        $selectedOrder = $request->filled('ver')
            ? OrdenServicio::with([
                'pedido.detalles.producto',
                'pedido.mesa',
                'pedido.cliente',
                'historial.usuario',
            ])->findOrFail($request->integer('ver'))
            : null;

        return view('ordenes.index', [
            'orders' => $orders,
            'selectedOrder' => $selectedOrder,
            'search' => $search,
            'status' => $status,
            'todayOnly' => $todayOnly,
            'totalOrders' => OrdenServicio::count(),
            'activeOrders' => OrdenServicio::whereIn('estado', [
                'pendiente',
                'en_preparacion',
                'lista',
            ])->count(),
            'completedOrders' => OrdenServicio::where('estado', 'entregada')->count(),
            'cancelledOrders' => OrdenServicio::where('estado', 'cancelada')->count(),
        ]);
    }

    /**
     * Entrega: confirma la entrega mediante las reglas del servicio de órdenes.
     */
    public function deliver(
        Request $request,
        OrdenServicio $ordenServicio,
        OrdenServicioManager $manager,
    ): RedirectResponse {
        $data = $request->validate([
            'observacion' => ['nullable', 'string', 'max:255'],
        ]);

        $manager->cambiarEstado(
            $ordenServicio,
            'entregada',
            $request->user()->id_usuario,
            $data['observacion'] ?? 'Entrega confirmada por el personal de atención.',
        );

        return back()->with('success', "La orden de {$ordenServicio->pedido->codigo} fue entregada.");
    }
}
