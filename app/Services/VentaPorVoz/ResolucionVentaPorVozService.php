<?php

namespace App\Services\VentaPorVoz;

use App\Models\Cliente;
use App\Models\Producto;
use App\Services\Carrito\BuscadorProductoCarritoService;

/**
 * Toma lo que ya extrajo Claude de una frase dicha por voz (solo texto
 * suelto, sin saber nada del catálogo real — ver
 * InterpretacionVentaPorVozService) y lo resuelve contra los productos y
 * clientes reales de la empresa, siempre en PHP: nunca se le manda el
 * catálogo completo a Claude, y nunca se auto-selecciona un cliente
 * ambiguo (mismo criterio que ya usa la importación de ventas históricas:
 * ante la duda, que elija el cajero).
 */
class ResolucionVentaPorVozService
{
    public function __construct(private BuscadorProductoCarritoService $buscadorProducto)
    {
    }

    /**
     * @param  array{items: list<array{producto_mencionado: string, cantidad: float}>, cliente_mencionado: ?string, forma_pago_mencionada: ?string, tipo_comprobante_mencionado: ?string, tipo_factura_mencionada: ?string}  $interpretado
     */
    public function resolver(array $interpretado, int $empresaId): array
    {
        return [
            'items' => array_map(
                fn (array $item) => $this->resolverItem($item, $empresaId),
                $interpretado['items'],
            ),
            'cliente' => $this->resolverCliente($interpretado['cliente_mencionado'], $empresaId),
            'forma_pago' => $interpretado['forma_pago_mencionada'],
            'tipo_comprobante' => $interpretado['tipo_comprobante_mencionado'],
            'tipo_factura' => $interpretado['tipo_factura_mencionada'],
        ];
    }

    /**
     * @param  array{producto_mencionado: string, cantidad: float}  $item
     */
    private function resolverItem(array $item, int $empresaId): array
    {
        $candidatos = $this->buscadorProducto->buscar($item['producto_mencionado'], $empresaId);
        $cantidad = (float) $item['cantidad'];

        $base = [
            'texto_mencionado' => $item['producto_mencionado'],
            'cantidad_mencionada' => $cantidad,
        ];

        if ($candidatos->isEmpty()) {
            return $base + ['estado' => 'no_encontrado', 'producto' => null, 'precio_sugerido' => null, 'candidatos' => []];
        }

        if ($candidatos->count() > 1) {
            return $base + [
                'estado' => 'ambiguo',
                'producto' => null,
                'precio_sugerido' => null,
                'candidatos' => $candidatos->take(5)->map(fn (Producto $p) => $this->productoResumen($p))->values()->all(),
            ];
        }

        $producto = $candidatos->first();

        return $base + [
            'estado' => 'resuelto',
            'producto' => $this->productoResumen($producto),
            // Solo por peso tiene sentido sugerir un precio ya calculado —
            // para el resto, el precio sale del tramo de cantidad al
            // agregar el ítem de verdad (igual que el alta manual).
            'precio_sugerido' => $producto->esPorPeso() ? round($cantidad * (float) $producto->precio, 2) : null,
            'candidatos' => [],
        ];
    }

    /**
     * @return array{id: int, nombre: string, precio: float, es_por_peso: bool}
     */
    private function productoResumen(Producto $producto): array
    {
        return [
            'id' => $producto->id,
            'nombre' => $producto->nombre,
            'precio' => (float) $producto->precio,
            'es_por_peso' => $producto->esPorPeso(),
        ];
    }

    private function resolverCliente(?string $textoMencionado, int $empresaId): ?array
    {
        $texto = trim((string) $textoMencionado);

        if ($texto === '') {
            return null;
        }

        $textoDigitos = preg_replace('/\D/', '', $texto);

        $candidatos = Cliente::where('empresa_id', $empresaId)
            ->where('activo', true)
            ->where(function ($query) use ($texto, $textoDigitos) {
                $query->where('nombre', 'like', "%{$texto}%");

                if ($textoDigitos !== '') {
                    $query->orWhere('cuit', 'like', "%{$textoDigitos}%");
                }
            })
            ->limit(5)
            ->get(['id', 'nombre', 'cuit']);

        $base = ['texto_mencionado' => $texto];

        if ($candidatos->isEmpty()) {
            return $base + ['estado' => 'no_encontrado', 'cliente' => null, 'candidatos' => []];
        }

        if ($candidatos->count() > 1) {
            return $base + [
                'estado' => 'ambiguo',
                'cliente' => null,
                'candidatos' => $candidatos->map(fn (Cliente $c) => $this->clienteResumen($c))->values()->all(),
            ];
        }

        return $base + [
            'estado' => 'resuelto',
            'cliente' => $this->clienteResumen($candidatos->first()),
            'candidatos' => [],
        ];
    }

    /**
     * @return array{id: int, nombre: string, cuit: ?string}
     */
    private function clienteResumen(Cliente $cliente): array
    {
        return ['id' => $cliente->id, 'nombre' => $cliente->nombre, 'cuit' => $cliente->cuit];
    }
}
