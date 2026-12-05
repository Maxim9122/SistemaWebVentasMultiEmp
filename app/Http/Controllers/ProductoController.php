<?php

namespace App\Http\Controllers;

use App\Http\Requests\GuardarProductoRequest;
use App\Models\AjustePrecioBusqueda;
use App\Models\GrupoProducto;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\ReposicionStock;
use App\Services\AjustePrecioService;
use App\Services\BusquedaProductoPorCodigoBarraService;
use App\Services\ClaudeVision\ClaudeVisionApiClient;
use App\Services\ExportadorProductosExcel;
use App\Services\ReportePdfService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductoController extends Controller
{
    /**
     * Probado en producción con el catálogo real más grande que tenemos
     * (6815 productos): el PDF (dompdf, que arma todo el documento en
     * memoria antes de renderizar, sin streaming) se quedaba sin los 1536M
     * de memory_limit del servidor y tiraba 500. Medido con cortes reales:
     * 500 prod. ≈ 158MB, 1000 ≈ 362MB, 1500 ≈ 652MB — el crecimiento no es
     * lineal, así que 1500 deja margen de sobra sin arriesgarse a acercarse
     * al límite real.
     */
    private const LIMITE_PRODUCTOS_PDF = 1500;

    public function __construct(
        private readonly ExportadorProductosExcel $exportador,
        private readonly ClaudeVisionApiClient $claudeVision,
    ) {}

    public function index(Request $request): View
    {
        $porPagina = (int) $request->input('por_pagina', 10);

        if (! in_array($porPagina, [10, 50, 100], true)) {
            $porPagina = 10;
        }

        $ordenables = ['nombre', 'categoria', 'marca'];
        $orden = in_array($request->input('orden'), $ordenables, true) ? $request->input('orden') : 'nombre';
        $direccion = $request->input('dir') === 'desc' ? 'desc' : 'asc';
        $buscar = trim((string) $request->input('buscar', ''));
        $marca = trim((string) $request->input('marca', ''));
        $categoria = trim((string) $request->input('categoria', ''));
        $proveedorId = $request->filled('proveedor_id') ? (int) $request->input('proveedor_id') : null;

        $empresaId = $request->user()->empresa_id;

        $productos = $this->productosFiltrados($request, $buscar, $marca, $categoria, $proveedorId)
            ->with('proveedor')
            ->orderBy($orden, $direccion)
            ->paginate($porPagina)
            ->withQueryString();

        $grupos = GrupoProducto::where('empresa_id', $empresaId)
            ->orderBy('nombre')
            ->get(['id', 'nombre']);

        return view('productos.index', [
            'productos' => $productos,
            'orden' => $orden,
            'direccion' => $direccion,
            'porPagina' => $porPagina,
            'buscar' => $buscar,
            'marca' => $marca,
            'categoria' => $categoria,
            'proveedorId' => $proveedorId,
            'grupos' => $grupos,
            'marcasDisponibles' => Producto::where('empresa_id', $empresaId)->whereNotNull('marca')->where('marca', '!=', '')->distinct()->orderBy('marca')->pluck('marca'),
            'categoriasDisponibles' => Producto::where('empresa_id', $empresaId)->whereNotNull('categoria')->where('categoria', '!=', '')->distinct()->orderBy('categoria')->pluck('categoria'),
            'proveedoresDisponibles' => Proveedor::where('empresa_id', $empresaId)->orderBy('nombre')->get(['id', 'nombre']),
            // Si se viene desde "Editar reposición" (botón en
            // productos.reposiciones.show), el modal de reponer stock se
            // abre solo, ya cargado con las líneas de ese lote.
            'reposicionParaEditar' => $this->reposicionParaEditar($request, $empresaId),
            'descripcionFiltro' => $this->descripcionFiltroProductos($buscar, $marca, $categoria, $proveedorId),
            'claudeVisionConfigurado' => $this->claudeVision->configurada(),
            'puedeCambiarPrecio' => $request->user()->puedeCambiarPrecioVenta(),
        ]);
    }

    /**
     * Ajuste de precio por % aplicado solo a los productos tildados (a mano,
     * o con el check "seleccionar todo el resultado de la búsqueda", que en
     * el navegador tilda uno por uno todos los ids de todas las páginas del
     * filtro actual — ver `idsAjustablesBusqueda` en index()).
     *
     * Igual, nunca se confía a ciegas en los ids que mande el navegador: acá
     * se vuelven a filtrar contra `productosFiltrados()` (mismo filtro que
     * armó el listado, tomado del request) — así, si quedaron ids viejos
     * tildados de una búsqueda anterior (la selección persiste en
     * localStorage entre búsquedas), solo pasan los que además siguen
     * coincidiendo con el filtro de ahora. Mismo criterio de intersección
     * que ya usa GrupoProductoController::ajustarPrecio.
     */
    public function ajustarPrecioBusqueda(Request $request, AjustePrecioService $ajustador): RedirectResponse
    {
        $datos = $request->validate([
            'porcentaje' => ['required', 'numeric', 'between:-100,1000'],
            'productos_ids' => ['required', 'array', 'min:1'],
            'productos_ids.*' => ['integer'],
        ]);

        $buscar = trim((string) $request->input('buscar', ''));
        $marca = trim((string) $request->input('marca', ''));
        $categoria = trim((string) $request->input('categoria', ''));
        $proveedorId = $request->filled('proveedor_id') ? (int) $request->input('proveedor_id') : null;

        $idsSolicitados = array_map('intval', $datos['productos_ids']);

        // Las promos quedan afuera a propósito — su precio es un valor final
        // armado a mano por el admin (no un precio de catálogo), mismo
        // criterio que ya las excluye de entrar a un grupo (ni siquiera
        // tienen checkbox en la fila).
        $productos = $this->productosFiltrados($request, $buscar, $marca, $categoria, $proveedorId)
            ->where('es_promocion', false)
            ->whereIn('productos.id', $idsSolicitados)
            ->get();

        if ($productos->isEmpty()) {
            return back()->withErrors(['porcentaje' => 'Ninguno de los productos seleccionados coincide con la búsqueda actual — revisá el filtro o la selección.']);
        }

        $descripcionFiltro = $this->descripcionFiltroProductos($buscar, $marca, $categoria, $proveedorId);

        $ajustador->aplicar($productos, (float) $datos['porcentaje'], $request->user()->empresa_id, $request->user()->id, $descripcionFiltro);

        return redirect()->route('productos.index', $request->only(['buscar', 'marca', 'categoria', 'proveedor_id', 'orden', 'dir', 'por_pagina']))
            ->with('status', count($productos).' producto(s) actualizados con el ajuste de precio. Podés deshacerlo desde "Historial de ajustes de precio".');
    }

    private function reposicionParaEditar(Request $request, int $empresaId): ?array
    {
        if (! $request->filled('editar_reposicion')) {
            return null;
        }

        $reposicion = ReposicionStock::where('id', $request->input('editar_reposicion'))
            ->where('empresa_id', $empresaId)
            ->with('items.producto')
            ->first();

        if (! $reposicion || $reposicion->fueRevertida()) {
            return null;
        }

        return [
            'id' => $reposicion->id,
            'proveedor_id' => $reposicion->proveedor_id,
            'nota' => $reposicion->nota,
            // codigo/stock salen de la relación (no de un volcado del
            // catálogo entero — ver buscarParaReponer) porque acá solo
            // hacen falta para los pocos productos de ESTA reposición.
            'items' => $reposicion->items->map(fn ($item) => [
                'producto_id' => $item->producto_id,
                'nombre' => $item->nombre_producto,
                'cantidad' => $item->cantidad_agregada,
                'codigo' => $item->producto?->codigo,
                'stock' => $item->producto?->stock,
            ]),
        ];
    }

    /**
     * Mismo criterio que CarritoController/CajaController::buscarProducto():
     * búsqueda en el servidor en vez de mandar el catálogo entero inline en
     * la página. Esta pantalla lo hacía (ver productosParaReponer, ya
     * sacado) — con el catálogo de 6800+ productos de una empresa real, eso
     * eran varios cientos de KB de JSON en CADA carga de Productos, se abra
     * o no el modal de reponer stock.
     */
    public function buscarParaReponer(Request $request): JsonResponse
    {
        $texto = trim((string) $request->input('q', ''));

        if ($texto === '') {
            return response()->json([]);
        }

        $productos = Producto::where('empresa_id', $request->user()->empresa_id)
            ->where('activo', true)
            ->where(function ($query) use ($texto) {
                $query->where('nombre', 'like', "%{$texto}%")
                    ->orWhere('codigo', 'like', "%{$texto}%");
            })
            ->orderByRaw('codigo = ? desc', [$texto])
            ->orderBy('nombre')
            ->limit(8)
            ->get(['id', 'nombre', 'codigo', 'stock', 'precio']);

        return response()->json($productos);
    }

    /**
     * Ids de TODO el resultado del filtro actual (no solo la página que se
     * ve), sin promos — usado por el check "seleccionar todo el resultado de
     * la búsqueda" en productos.index. A propósito NO va embebido en la
     * página (como estaba antes): con un catálogo de miles de productos esos
     * ids solos pesaban ~55KB de JSON en CADA carga de Productos, se usara o
     * no el check — se pide por AJAX solo cuando hace falta de verdad.
     */
    public function idsFiltrados(Request $request): JsonResponse
    {
        $buscar = trim((string) $request->input('buscar', ''));
        $marca = trim((string) $request->input('marca', ''));
        $categoria = trim((string) $request->input('categoria', ''));
        $proveedorId = $request->filled('proveedor_id') ? (int) $request->input('proveedor_id') : null;

        $ids = $this->productosFiltrados($request, $buscar, $marca, $categoria, $proveedorId)
            ->where('es_promocion', false)
            ->pluck('id');

        return response()->json(['ids' => $ids]);
    }

    /**
     * Datos (nombre/precio/si es por peso) de un lote de productos por id —
     * usado por el modal de "agregar varios al carrito/presupuesto" (ver
     * btn-carga-rapida en la vista): la selección puede incluir productos
     * de otras páginas del listado (el check "todo el resultado" los trae
     * de cualquier página), así que no alcanza con los data-* del DOM
     * actual. Tope de 30 a propósito: este modal pide cantidad/precio fila
     * por fila a mano, no tiene sentido (ni es usable) para una selección
     * de cientos o miles de productos — para eso ya existen "Ajustar precio"
     * y "Crear grupo", que sí operan en bloque sin pedir nada por producto.
     */
    public function porIds(Request $request): JsonResponse
    {
        $ids = array_slice(array_filter((array) $request->input('ids', []), fn ($id) => is_numeric($id)), 0, 30);

        $productos = Producto::where('empresa_id', $request->user()->empresa_id)
            ->where('activo', true)
            ->whereIn('id', $ids)
            ->get(['id', 'nombre', 'precio', 'unidad']);

        return response()->json($productos->map(fn (Producto $producto) => [
            'id' => $producto->id,
            'nombre' => $producto->nombre,
            'precio' => (float) $producto->precio,
            'esPorPeso' => $producto->esPorPeso(),
        ]));
    }

    public function exportar(Request $request): StreamedResponse
    {
        $buscar = trim((string) $request->input('buscar', ''));
        $marca = trim((string) $request->input('marca', ''));
        $categoria = trim((string) $request->input('categoria', ''));
        $proveedorId = $request->filled('proveedor_id') ? (int) $request->input('proveedor_id') : null;

        $productos = $this->productosFiltrados($request, $buscar, $marca, $categoria, $proveedorId)
            ->with('proveedor')
            ->orderBy('nombre')
            ->get();

        $spreadsheet = $this->exportador->generar($productos);

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, 'productos.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * PDF apaisado para imprimir — o bien el listado filtrado actual
     * (búsqueda + marca/categoría/proveedor), o bien exactamente los
     * productos que el usuario tildó a mano en la lista (mismo mecanismo de
     * selección por checkbox + localStorage que ya usan Grupos/Promos:
     * `productos_ids[]` llega por POST).
     */
    public function exportarPdf(Request $request, ReportePdfService $reportes): Response|JsonResponse
    {
        $empresaId = $request->user()->empresa_id;
        $idsSeleccionados = $request->input('productos_ids', []);

        if (! empty($idsSeleccionados)) {
            $query = Producto::where('empresa_id', $empresaId)->whereIn('id', $idsSeleccionados);
            $descripcionFiltro = 'Seleccionados a mano ('.count($idsSeleccionados).')';
        } else {
            $buscar = trim((string) $request->input('buscar', ''));
            $marca = trim((string) $request->input('marca', ''));
            $categoria = trim((string) $request->input('categoria', ''));
            $proveedorId = $request->filled('proveedor_id') ? (int) $request->input('proveedor_id') : null;

            $query = $this->productosFiltrados($request, $buscar, $marca, $categoria, $proveedorId);
            $descripcionFiltro = $this->descripcionFiltroProductos($buscar, $marca, $categoria, $proveedorId);
        }

        // Contar ANTES de traer los modelos — con catálogos grandes, el
        // ->get() solo ya pesa; no tiene sentido cargarlo para después
        // descartarlo si de entrada sabemos que no entra.
        $cantidad = (clone $query)->count();

        if ($cantidad > self::LIMITE_PRODUCTOS_PDF) {
            return response()->json([
                'message' => "Hay {$cantidad} productos y el PDF no soporta tantos de una vez (se queda sin memoria el servidor). Achicá el resultado filtrando por proveedor, marca, categoría, o buscando un texto puntual — o descargá el Excel, que no tiene ese límite.",
            ], 422);
        }

        $productos = $query->with('proveedor')->orderBy('nombre')->get();

        $pdf = $reportes->generarProductos($productos, $request->user()->empresa, $descripcionFiltro);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="productos.pdf"',
        ]);
    }

    private function descripcionFiltroProductos(string $buscar, string $marca, string $categoria, ?int $proveedorId): string
    {
        $partes = [];

        if ($buscar !== '') {
            $partes[] = 'Búsqueda: "'.$buscar.'"';
        }

        if ($marca !== '') {
            $partes[] = 'Marca: '.$marca;
        }

        if ($categoria !== '') {
            $partes[] = 'Categoría: '.$categoria;
        }

        if ($proveedorId) {
            $partes[] = 'Proveedor: '.(Proveedor::find($proveedorId)?->nombre ?? '—');
        }

        return $partes === [] ? 'Todos los productos' : implode(' — ', $partes);
    }

    private function productosFiltrados(Request $request, string $buscar, string $marca = '', string $categoria = '', ?int $proveedorId = null): Builder
    {
        return Producto::query()
            ->where('empresa_id', $request->user()->empresa_id)
            ->when($buscar !== '', function ($query) use ($buscar) {
                $query->where(function ($q) use ($buscar) {
                    $q->where('nombre', 'like', "%{$buscar}%")
                        ->orWhere('categoria', 'like', "%{$buscar}%")
                        ->orWhere('marca', 'like', "%{$buscar}%");
                });
            })
            ->when($marca !== '', fn ($q) => $q->where('marca', $marca))
            ->when($categoria !== '', fn ($q) => $q->where('categoria', $categoria))
            ->when($proveedorId, fn ($q) => $q->where('proveedor_id', $proveedorId));
    }

    public function create(Request $request): View
    {
        return view('productos.create', [
            'proveedores' => $this->proveedoresParaSelect($request),
            'abrirEscaner' => $request->boolean('escanear'),
            'cargaPorLotePreseleccionada' => $request->boolean('carga_por_lote'),
            'proveedorIdPreseleccionado' => $request->filled('proveedor_id') ? (int) $request->input('proveedor_id') : null,
            'categoriaPreseleccionada' => (string) $request->input('categoria', ''),
        ]);
    }

    public function store(GuardarProductoRequest $request): RedirectResponse
    {
        [$producto, $mensaje] = $this->guardarSegunModoDuplicado($request);

        $escaneando = $request->boolean('escaneo_continuo');
        $cargaPorLote = $request->boolean('carga_por_lote');

        // Si venía escaneando y/o cargando varios productos seguidos para el
        // mismo proveedor y categoría (ver productos/create.blade.php), lo
        // mandamos de nuevo al alta en vez del listado — con la cámara
        // abierta si estaba escaneando, y con proveedor/categoría ya
        // precargados (tal como quedaron en este producto) si estaba en modo
        // "varios del mismo proveedor y categoría".
        if ($escaneando || $cargaPorLote) {
            $parametros = $escaneando ? ['escanear' => 1] : [];

            if ($cargaPorLote) {
                $parametros['carga_por_lote'] = 1;
                $parametros['proveedor_id'] = $producto->proveedor_id;
                $parametros['categoria'] = $producto->categoria;
            }

            return redirect()->route('productos.create', $parametros)
                ->with('status', $mensaje.' Podés seguir cargando.');
        }

        return redirect()->route('productos.index')->with('status', $mensaje);
    }

    /**
     * Mismas 3 opciones que ya existen para duplicados al importar desde
     * Excel (ver ProductoImportController::confirmar): si el alta por
     * escaneo encontró un código que ya es un producto de esta empresa (ver
     * BusquedaProductoPorCodigoBarraService), el usuario elige "actualizar"
     * (pisa el producto existente con los datos del formulario), "ignorar"
     * (lo deja como está, no crea ni toca nada) o "copiar" (crea uno nuevo
     * sin código, para no chocar con el que ya existe) — mismas palabras y
     * mismo criterio que el importador, por consistencia.
     *
     * @return array{0: Producto, 1: string}
     */
    private function guardarSegunModoDuplicado(GuardarProductoRequest $request): array
    {
        $modo = $request->input('modo_duplicados');
        $productoDuplicadoId = $request->input('producto_duplicado_id');

        if ($modo && $productoDuplicadoId) {
            // GuardarProductoRequest ya validó que este id es de la empresa
            // actual — se vuelve a filtrar acá antes de tocarlo, nunca se
            // confía a ciegas en lo que mandó el navegador.
            $productoExistente = Producto::where('empresa_id', $request->user()->empresa_id)
                ->where('id', $productoDuplicadoId)
                ->first();

            if ($productoExistente) {
                if ($modo === 'ignorar') {
                    return [$productoExistente, 'No se hizo nada — el producto existente quedó como estaba.'];
                }

                if ($modo === 'actualizar') {
                    $productoExistente->update($request->validated());

                    return [$productoExistente, 'Producto actualizado.'];
                }

                $copia = Producto::create([
                    ...$request->validated(),
                    'empresa_id' => $request->user()->empresa_id,
                    'activo' => true,
                    'codigo' => null,
                ]);

                return [$copia, 'Se creó una copia nueva, sin código (para no chocar con el producto existente).'];
            }
        }

        $producto = Producto::create([
            ...$request->validated(),
            'empresa_id' => $request->user()->empresa_id,
            'activo' => true,
        ]);

        return [$producto, 'Producto creado.'];
    }

    /**
     * Alta rápida por código de barras: busca si el código ya es un
     * producto de esta empresa y, si no, intenta autocompletar
     * nombre/marca/categoría desde la web (ver
     * BusquedaProductoPorCodigoBarraService). El precio nunca se
     * autocompleta, siempre queda manual. Nunca falla "ruidoso" — si la
     * fuente externa no encuentra nada, el formulario de alta sigue
     * funcionando vacío y 100% manual como siempre.
     */
    public function buscarPorCodigoBarra(Request $request, BusquedaProductoPorCodigoBarraService $servicio): JsonResponse
    {
        $datos = $request->validate([
            'codigo' => ['required', 'string', 'max:255'],
        ]);

        return response()->json(
            $servicio->buscar($datos['codigo'], $request->user()->empresa_id)
        );
    }

    public function edit(Request $request, Producto $producto): View
    {
        $this->autorizar($request, $producto);
        $this->rechazarSiEsPromocion($producto);

        return view('productos.edit', [
            'producto' => $producto,
            'proveedores' => $this->proveedoresParaSelect($request, $producto),
        ]);
    }

    public function update(GuardarProductoRequest $request, Producto $producto): RedirectResponse
    {
        $this->autorizar($request, $producto);
        $this->rechazarSiEsPromocion($producto);

        $producto->update($request->validated());

        // back() en vez de redirect a productos.index a secas: la edición se
        // hace desde un modal en la misma lista (ver el botón "Editar" en
        // index.blade.php), así que volver a la URL anterior (con back())
        // mantiene la búsqueda/marca/categoría/proveedor que el usuario tenía
        // filtrados — con redirect() a la ruta "pelada" se perdían todos esos
        // filtros apenas se guardaba una edición.
        return back()->with('status', 'Producto actualizado.');
    }

    public function activar(Request $request, Producto $producto): RedirectResponse
    {
        $this->autorizar($request, $producto);

        $producto->update(['activo' => true]);

        return back()->with('status', 'Producto activado.');
    }

    public function desactivar(Request $request, Producto $producto): RedirectResponse
    {
        $this->autorizar($request, $producto);

        $producto->update(['activo' => false]);

        return back()->with('status', 'Producto desactivado.');
    }

    private function autorizar(Request $request, Producto $producto): void
    {
        if ($producto->empresa_id !== $request->user()->empresa_id) {
            abort(404);
        }
    }

    private function rechazarSiEsPromocion(Producto $producto): void
    {
        if ($producto->es_promocion) {
            abort(404);
        }
    }

    private function proveedoresParaSelect(Request $request, ?Producto $producto = null)
    {
        return Proveedor::query()
            ->where('empresa_id', $request->user()->empresa_id)
            ->where(function ($query) use ($producto) {
                $query->where('activo', true);

                if ($producto?->proveedor_id) {
                    $query->orWhere('id', $producto->proveedor_id);
                }
            })
            ->orderBy('nombre')
            ->get();
    }
}
