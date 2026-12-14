<?php

namespace App\Console\Commands;

use App\Models\OrdenServicio;
use App\Models\Pedido;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class RepairKitchenResponsible extends Command
{
    protected $signature = 'soffy:corregir-responsable {pedido : Código exacto del pedido} {--cocinero= : Correo del usuario activo de Cocina} {--apply : Aplicar la corrección; sin esta opción solo consultar}';

    protected $description = 'Corrige por mantenimiento un responsable administrador en una orden en preparación, con respaldo privado e historial explícito.';

    /**
     * Mantenimiento: revisa y corrige asignaciones únicamente al ejecutar este comando.
     */
    public function handle(): int
    {
        try {
            $result = DB::transaction(function (): array {
                // Keep the same parent/service lock order as the service workflow.
                $pedido = Pedido::withTrashed()
                    ->where('codigo', $this->argument('pedido'))
                    ->lockForUpdate()
                    ->first();
                if (!$pedido || $pedido->trashed() || $pedido->estado !== 'enviado') {
                    throw new RuntimeException(
                        'La corrección requiere un pedido existente, no eliminado y en estado enviado.',
                    );
                }

                $order = OrdenServicio::where('pedido_id', $pedido->id)->lockForUpdate()->first();
                if (!$order || $order->estado !== 'en_preparacion') {
                    throw new RuntimeException('La corrección requiere una orden en preparación.');
                }

                $email = trim((string) $this->option('cocinero'));
                $cook =
                    $email !== ''
                        ? User::with('role')->where('correo', $email)->lockForUpdate()->first()
                        : null;
                if (!$cook?->hasRole('Cocina')) {
                    throw new RuntimeException(
                        'Indica --cocinero con el correo de un usuario activo cuyo rol Cocina también esté activo.',
                    );
                }

                if ($order->usuario_cocina_id === $cook->id_usuario) {
                    return [
                        'pedido' => $pedido->codigo,
                        'resultado' => 'Sin cambios: el cocinero indicado ya es el responsable.',
                    ];
                }

                $previous = User::with('role')->whereKey($order->usuario_cocina_id)->lockForUpdate()->first();
                if (!$previous?->isAdministrator()) {
                    throw new RuntimeException(
                        'Esta reparación solo admite un responsable anterior Administrador activo; no reemplaza a otro cocinero.',
                    );
                }

                $result = [
                    'pedido' => $pedido->codigo,
                    'pedido_id' => $pedido->id,
                    'orden_servicio_id' => $order->id,
                    'estado' => $order->estado,
                    'responsable_anterior' => ['id' => $previous->id_usuario, 'nombre' => $previous->nombre],
                    'responsable_correcto' => [
                        'id' => $cook->id_usuario,
                        'nombre' => $cook->nombre,
                        'correo' => $cook->correo,
                    ],
                ];

                if (!$this->option('apply')) {
                    return $result + [
                        'resultado' =>
                            'Simulación: sin cambios ni archivos de respaldo. Usa --apply para aplicar esta corrección.',
                    ];
                }

                $backup = [
                    'fecha_respaldo' => now()->toIso8601String(),
                    'motivo' => 'Corrección administrativa del responsable de cocina.',
                    'pedido' => $pedido->getAttributes(),
                    'servicio' => $order->getAttributes(),
                    'historial' => $order
                        ->historial()
                        ->get()
                        ->map(fn($entry): array => $entry->getAttributes())
                        ->all(),
                ];
                $path =
                    'maintenance/kitchen-responsible/' .
                    $pedido->id .
                    '-' .
                    $order->id .
                    '-' .
                    Str::uuid() .
                    '.json';
                $json = json_encode(
                    $backup,
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                );
                $disk = Storage::disk('local');
                if (!$disk->put($path, $json, ['visibility' => 'private']) || $disk->get($path) !== $json) {
                    throw new RuntimeException(
                        'No se pudo verificar el respaldo privado. La orden no fue modificada.',
                    );
                }

                $order->update(['usuario_cocina_id' => $cook->id_usuario]);
                $oldLabel = Str::limit($previous->nombre, 40, '…') . ' (#' . $previous->id_usuario . ')';
                $newLabel = Str::limit($cook->nombre, 40, '…') . ' (#' . $cook->id_usuario . ')';
                $order->historial()->create([
                    'usuario_id' => $previous->id_usuario,
                    'estado_anterior' => 'en_preparacion',
                    'estado_nuevo' => 'en_preparacion',
                    'fecha_hora' => now(),
                    'observacion' => "Corrección administrativa del responsable: {$oldLabel} → {$newLabel}. No cambia el estado ni los tiempos de preparación.",
                ]);

                return $result + [
                    'resultado' => 'Corrección aplicada por mantenimiento.',
                    'respaldo_privado' => $path,
                ];
            });

            $this->line(
                json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            );

            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
    }
}
