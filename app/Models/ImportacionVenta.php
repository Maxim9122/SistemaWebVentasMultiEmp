<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportacionVenta extends Model
{
    use HasFactory;

    protected $table = 'importaciones_ventas';

    protected $fillable = [
        'empresa_id',
        'user_id',
        'nombre_archivo',
        'ventas_creadas_count',
        'clientes_creados_count',
        'monto_total_importado',
        'errores_count',
        'revertida_at',
    ];

    protected function casts(): array
    {
        return [
            'monto_total_importado' => 'decimal:2',
            'revertida_at' => 'datetime',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function cambios(): HasMany
    {
        return $this->hasMany(ImportacionVentaCambio::class, 'importacion_id');
    }

    public function fueRevertida(): bool
    {
        return $this->revertida_at !== null;
    }
}
