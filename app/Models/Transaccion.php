<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaccion extends Model
{
    use HasFactory;

    protected $table = 'transacciones';

    protected $fillable = [
        'comercio_id',
        'monto',
        'cliente_nombre',
        'estado',
    ];

    /**
     * E-02 (CL-16): valor por defecto en el modelo, igual al de la columna.
     * Sin esto, create() no conoce el estado y la respuesta trae "estado": null.
     */
    protected $attributes = [
        'estado' => 'Iniciada',
    ];

    protected $casts = [
        'monto' => 'decimal:2',
    ];

    /**
     * Una Transacción pertenece a un Comercio.
     */
    public function comercio(): BelongsTo
    {
        return $this->belongsTo(Comercio::class);
    }

    /**
     * Una Transacción tiene muchos Eventos (bitácora/auditoría).
     */
    public function eventos(): HasMany
    {
        return $this->hasMany(EventoTransaccion::class);
    }
}
