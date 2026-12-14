<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Pedido extends Model
{
    use SoftDeletes;

    protected $table = 'pedidos';

    protected $fillable = [
        'codigo',
        'cliente_id',
        'mesa_id',
        'usuario_id',
        'tipo',
        'estado',
        'fecha_hora',
        'fecha_cierre',
        'total',
        'observacion',
    ];

    /**
     * Conversión: define los tipos con los que se leen y guardan los atributos.
     */
    protected function casts(): array
    {
        return ['fecha_hora' => 'datetime', 'fecha_cierre' => 'datetime', 'total' => 'decimal:2'];
    }

    /**
     * Observación: omite el prefijo de demostración sin eliminar las indicaciones.
     */
    public function getObservacionCocinaAttribute(): ?string
    {
        $note = trim((string) $this->observacion);
        // Hide only the generated demo preamble, never the staff's cooking instructions.
        $demoPreamble = '[DEMO-PANEL-5-V1] Pedido ficticio para demostración. No representa una venta real.';
        if (str_starts_with($note, $demoPreamble)) {
            $note = trim(substr($note, strlen($demoPreamble)));
        }

        return $note !== '' ? $note : null;
    }

    /**
     * Relación: cliente de la atención, incluido su registro histórico.
     */
    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class)->withTrashed();
    }

    /**
     * Relación: mesa de la atención, incluido su registro histórico.
     */
    public function mesa(): BelongsTo
    {
        return $this->belongsTo(Mesa::class)->withTrashed();
    }

    /**
     * Relación: usuario que registró esta operación.
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * Relación: líneas de productos y cantidades del pedido.
     */
    public function detalles(): HasMany
    {
        return $this->hasMany(DetallePedido::class);
    }

    /**
     * Relación: comanda vinculada a esta atención.
     */
    public function ordenServicio(): HasOne
    {
        return $this->hasOne(OrdenServicio::class);
    }
}
