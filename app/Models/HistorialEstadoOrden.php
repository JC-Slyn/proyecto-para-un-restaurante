<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistorialEstadoOrden extends Model
{
    protected $table = 'historial_estado_orden';

    protected $fillable = ['usuario_id', 'estado_anterior', 'estado_nuevo', 'fecha_hora', 'observacion'];

    /**
     * Conversión: define los tipos con los que se leen y guardan los atributos.
     */
    protected function casts(): array
    {
        return ['fecha_hora' => 'datetime'];
    }

    /**
     * Relación: comanda vinculada a esta atención.
     */
    public function ordenServicio(): BelongsTo
    {
        return $this->belongsTo(OrdenServicio::class);
    }

    /**
     * Relación: usuario que registró esta operación.
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
