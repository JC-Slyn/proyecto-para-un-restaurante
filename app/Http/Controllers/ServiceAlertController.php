<?php

namespace App\Http\Controllers;

use App\Models\OrdenServicio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ServiceAlertController extends Controller
{
    /**
     * Avisos: devuelve las comandas nuevas o listas correspondientes al perfil.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $forKitchen = $user->hasRole('Cocina');
        $state = $forKitchen ? 'pendiente' : 'lista';
        $timestamp = $forKitchen ? 'fecha_envio' : 'fecha_lista';
        $query = OrdenServicio::query()
            ->where('estado', $state)
            ->whereHas('pedido', fn($query) => $query->whereNull('deleted_at')->where('estado', 'enviado'));
        $count = (clone $query)->count();
        $orders = $query->with('pedido.mesa')->orderBy($timestamp)->orderBy('id')->limit(6)->get();

        return response()
            ->json([
                'context' => $user->id_usuario . ':' . $user->id_rol,
                'kind' => $forKitchen ? 'incoming' : 'ready',
                'title' => $forKitchen ? 'Comandas nuevas' : 'Listos para entregar',
                'count' => $count,
                'checked_at' => now()->toIso8601String(),
                'empty_message' => $forKitchen
                    ? 'No hay comandas nuevas por iniciar.'
                    : 'No hay pedidos esperando entrega.',
                'all_url' => route('ordenes.index', ['estado' => $state]),
                'items' => $orders
                    ->map(
                        fn(OrdenServicio $order) => [
                            'id' => $order->id,
                            'code' => $order->pedido->codigo,
                            'location' =>
                                $order->pedido->tipo === 'mesa'
                                    ? 'Mesa ' .
                                        $order->pedido->mesa?->numero .
                                        ' · Piso ' .
                                        $order->pedido->mesa?->piso
                                    : 'Para llevar',
                            'since' => $order->{$timestamp}?->toIso8601String(),
                            'url' => route('ordenes.index', ['estado' => $state, 'ver' => $order->id]),
                        ],
                    )
                    ->values(),
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('Vary', 'Cookie');
    }
}
