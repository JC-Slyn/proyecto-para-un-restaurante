<?php

namespace App\Services;

use App\Models\Mesa;
use App\Models\OrdenServicio;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrdenServicioManager
{
    /** @var array<string, list<string>> */
    private array $transitions = [
        'pendiente' => ['en_preparacion', 'cancelada'],
        'en_preparacion' => ['lista', 'cancelada'],
        'lista' => ['entregada', 'cancelada'],
        'entregada' => [],
        'cancelada' => [],
    ];

    /**
     * Envío: crea o recupera la comanda del pedido y registra el evento.
     */
    public function enviar(Pedido $pedido, int $userId): OrdenServicio
    {
        $order = OrdenServicio::firstOrCreate(
            ['pedido_id' => $pedido->id],
            ['estado' => 'pendiente', 'fecha_envio' => now()],
        );

        if ($order->wasRecentlyCreated) {
            $this->recordHistory($order, null, 'pendiente', $userId, 'Pedido enviado al área de cocina.');
        }

        return $order;
    }

    /**
     * Flujo: verifica actor y transición y sincroniza orden, historial, pedido y mesa.
     */
    public function cambiarEstado(
        OrdenServicio $order,
        string $newStatus,
        int $userId,
        ?string $observation = null,
    ): void {
        if (
            in_array($newStatus, ['en_preparacion', 'lista'], true) &&
            !User::with('role')
                ->find($userId)
                ?->hasRole(['Administrador', 'Cocina'])
        ) {
            throw new AuthorizationException(
                'Solo un usuario activo de Administración o Cocina puede iniciar la preparación o marcar una orden como lista.',
            );
        }

        DB::transaction(function () use ($order, $newStatus, $userId, $observation): void {
            // All order workflows lock the parent first, then its service order.
            $pedido = Pedido::withTrashed()->whereKey($order->pedido_id)->lockForUpdate()->firstOrFail();
            $order = OrdenServicio::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $previousStatus = $order->estado;
            if (
                $pedido->trashed() ||
                $pedido->estado !== 'enviado' ||
                !in_array($newStatus, $this->transitions[$previousStatus] ?? [], true)
            ) {
                throw ValidationException::withMessages([
                    'estado' =>
                        'El cambio de estado solicitado no es válido. Actualiza la sección para ver el estado actual.',
                ]);
            }
            $updates = ['estado' => $newStatus];
            if ($newStatus === 'en_preparacion') {
                $updates['usuario_cocina_id'] = $userId;
                $updates['fecha_inicio_preparacion'] = now();
            } elseif ($newStatus === 'lista') {
                $updates['fecha_lista'] = now();
            } elseif ($newStatus === 'entregada') {
                $updates['fecha_entrega'] = now();
            }

            $order->update($updates);
            $this->recordHistory($order, $previousStatus, $newStatus, $userId, $observation);

            if ($newStatus === 'entregada') {
                $this->finishPedido($pedido, 'cerrado');
            } elseif ($newStatus === 'cancelada') {
                $this->finishPedido($pedido, 'cancelado');
            }
        });
    }

    /**
     * Cierre: sincroniza la comanda cuando se finaliza desde gestión de pedidos.
     */
    public function finalizarDesdePedido(Pedido $pedido, int $userId): void
    {
        $order = $pedido->ordenServicio()->lockForUpdate()->first();
        if ($order && !in_array($order->estado, ['entregada', 'cancelada'], true)) {
            $previousStatus = $order->estado;
            $order->update(['estado' => 'entregada', 'fecha_entrega' => now()]);
            $this->recordHistory(
                $order,
                $previousStatus,
                'entregada',
                $userId,
                'Pedido cerrado desde gestión de pedidos.',
            );
        }
    }

    /**
     * Cancelación: sincroniza la comanda cuando se cancela desde gestión de pedidos.
     */
    public function cancelarDesdePedido(Pedido $pedido, int $userId): void
    {
        $order = $pedido->ordenServicio()->lockForUpdate()->first();
        if ($order && !in_array($order->estado, ['entregada', 'cancelada'], true)) {
            $previousStatus = $order->estado;
            $order->update(['estado' => 'cancelada']);
            $this->recordHistory(
                $order,
                $previousStatus,
                'cancelada',
                $userId,
                'Pedido cancelado desde gestión de pedidos.',
            );
        }
    }

    /**
     * Atención: asigna estado final y fecha de cierre al pedido.
     */
    private function finishPedido(Pedido $pedido, string $status): void
    {
        $pedido->update(['estado' => $status, 'fecha_cierre' => now()]);
        $this->releaseTable($pedido);
    }

    /**
     * Disponibilidad: libera la mesa si no tiene otra atención activa.
     */
    private function releaseTable(Pedido $pedido): void
    {
        if (
            $pedido->mesa_id &&
            !Pedido::where('mesa_id', $pedido->mesa_id)
                ->whereKeyNot($pedido->id)
                ->whereIn('estado', ['abierto', 'enviado'])
                ->exists()
        ) {
            Mesa::whereKey($pedido->mesa_id)->update(['estado' => 'disponible']);
        }
    }

    /**
     * Trazabilidad: registra estado anterior, nuevo estado, actor, fecha y observación.
     */
    private function recordHistory(
        OrdenServicio $order,
        ?string $previousStatus,
        string $newStatus,
        int $userId,
        ?string $observation,
    ): void {
        $order->historial()->create([
            'usuario_id' => $userId,
            'estado_anterior' => $previousStatus,
            'estado_nuevo' => $newStatus,
            'fecha_hora' => now(),
            'observacion' => $observation,
        ]);
    }
}
