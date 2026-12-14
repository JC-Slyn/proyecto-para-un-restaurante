<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrdenServicio extends Model
{
    protected $table = 'ordenes_servicio';

    protected $fillable = [
        'pedido_id',
        'usuario_cocina_id',
        'estado',
        'fecha_envio',
        'fecha_inicio_preparacion',
        'fecha_lista',
        'fecha_entrega',
    ];

    /**
     * Conversión: define los tipos con los que se leen y guardan los atributos.
     */
    protected function casts(): array
    {
        return [
            'fecha_envio' => 'datetime',
            'fecha_inicio_preparacion' => 'datetime',
            'fecha_lista' => 'datetime',
            'fecha_entrega' => 'datetime',
        ];
    }

    /**
     * Relación: pedido al que pertenece este registro.
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class)->withTrashed();
    }

    /**
     * Relación interna: actor asociado a la preparación de la comanda.
     */
    public function usuarioCocina(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_cocina_id');
    }

    /**
     * Relación: cambios de estado registrados para esta comanda.
     */
    public function historial(): HasMany
    {
        return $this->hasMany(HistorialEstadoOrden::class)->orderBy('fecha_hora');
    }
}
