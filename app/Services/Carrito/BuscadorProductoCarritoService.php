<?php

namespace App\Services\Carrito;

use App\Models\Producto;
use Illuminate\Support\Collection;

/**
 * Búsqueda de productos por texto libre usada por el buscador del carrito
 * (ver CarritoController::buscarProducto()) y, además, por la resolución de
 * ítems reconocidos por voz — ambos necesitan la misma query exacta para no
 * divergir en qué cuenta como "match".
 */
class BuscadorProductoCarritoService
{
    /**
     * @return Collection<int, Producto>
     */
    public function buscar(string $texto, int $empresaId): Collection
    {
        $palabras = array_filter(preg_split('/\s+/', $texto) ?: []);

        return Producto::where('empresa_id', $empresaId)
            ->where('activo', true)
            ->where(function ($query) use ($palabras) {
                // Cada palabra escrita tiene que aparecer en el nombre o el
                // código, en cualquier orden — no la frase completa tal
                // cual se escribió. Con un catálogo de miles de productos
                // con nombres parecidos (ej. cientos de variantes de
                // "sintético" por marca/color/tamaño), esto deja que
                // escribir una palabra más ("sintetico blanco") angoste la
                // lista de verdad, en vez de depender de que el límite de
                // resultados alcance a incluir justo la variante buscada.
                foreach ($palabras as $palabra) {
                    $query->where(function ($sub) use ($palabra) {
                        $sub->where('nombre', 'like', "%{$palabra}%")
                            ->orWhere('codigo', 'like', "%{$palabra}%");
                    });
                }
            })
            // Si el texto es justo un código exacto (lector de código de
            // barras), que aparezca primero sin importar el orden alfabético.
            ->orderByRaw('codigo = ? desc', [$texto])
            ->orderBy('nombre')
            ->limit(20)
            ->get(['id', 'nombre', 'codigo', 'precio', 'unidad']);
    }
}
