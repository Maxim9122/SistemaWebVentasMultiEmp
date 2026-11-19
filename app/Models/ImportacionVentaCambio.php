<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportacionVentaCambio extends Model
{
    use HasFactory;

    protected $table = 'importacion_venta_cambios';

    protected $fillable = [
        'importacion_id',
        'pedido_id',
        'cliente_id',
        'cliente_fue_creado',
    ];

    protected function casts(): array
    {
        return [
            'cliente_fue_creado' => 'boolean',
        ];
    }

    public function importacion(): BelongsTo
    {
        return $this->belongsTo(ImportacionVenta::class, 'importacion_id');
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }
}
