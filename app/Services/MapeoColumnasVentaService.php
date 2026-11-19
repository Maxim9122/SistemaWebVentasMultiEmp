<?php

namespace App\Services;

/**
 * Mismo algoritmo de `MapeoColumnasService` (normalizar + sinónimo exacto +
 * similitud), aplicado al esquema de una línea de venta importada (una fila
 * por producto vendido, agrupadas en una venta — ver VentaImportController).
 */
class MapeoColumnasVentaService extends MapeoColumnasService
{
    public const CAMPOS = [
        'referencia_venta',
        'cliente_nombre',
        'cliente_cuit',
        'cliente_telefono',
        'fecha',
        'producto_nombre',
        'producto_codigo',
        'cantidad',
        'precio_unitario',
        'monto_fiado',
    ];

    protected const SINONIMOS = [
        'referencia_venta' => ['referencia', 'comprobante', 'numero comprobante', 'nro comprobante', 'ticket', 'nro venta', 'numero venta', 'factura', 'nro factura'],
        'cliente_nombre' => ['nombre', 'cliente', 'razon social', 'apellido y nombre', 'apellido nombre', 'denominacion'],
        'cliente_cuit' => ['cuit', 'dni', 'documento', 'cuit dni', 'nro documento', 'numero documento', 'cuit cuil'],
        'cliente_telefono' => ['telefono', 'celular', 'whatsapp', 'tel', 'nro telefono', 'numero telefono', 'cel'],
        'fecha' => ['fecha', 'fecha venta', 'fecha de venta', 'dia', 'fecha emision'],
        'producto_nombre' => ['producto', 'articulo', 'descripcion', 'detalle', 'item', 'denominacion producto'],
        'producto_codigo' => ['codigo', 'cod', 'sku', 'cod barras', 'codigo barras', 'ean', 'codigo producto'],
        'cantidad' => ['cantidad', 'cant', 'unidades'],
        'precio_unitario' => ['precio', 'precio unitario', 'precio venta', 'pvp', 'importe unitario'],
        'monto_fiado' => ['saldo', 'deuda', 'saldo pendiente', 'monto adeudado', 'debe', 'saldo deudor', 'fiado'],
    ];
}
