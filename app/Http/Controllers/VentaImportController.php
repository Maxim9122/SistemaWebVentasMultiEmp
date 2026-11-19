<?php

namespace App\Http\Controllers;

use App\Http\Requests\ConfirmarMapeoImportacionVentasRequest;
use App\Http\Requests\ProcesarLoteImportacionVentasRequest;
use App\Http\Requests\ResolverClientesImportacionVentasRequest;
use App\Http\Requests\SubirExcelVentasRequest;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\ImportacionVenta;
use App\Models\ImportacionVentaCambio;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Producto;
use App\Services\LectorArchivoExcel;
use App\Services\MapeoColumnasVentaService;
use App\Services\NormalizadorNumeroService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Importa ventas/deuda histórica de otro sistema (cuenta corriente) — a
 * diferencia de ProductoImportController/ClienteImportController, acá cada
 * fila del Excel es una LÍNEA de producto vendido, no una venta entera: se
 * agrupan varias filas en una venta (ver agruparYResolver()) y, para cada
 * venta, hace falta resolver a qué Cliente corresponde — por CUIT cuando se
 * puede (sin ambigüedad posible, igual que ClienteImportController), o a
 * mano cuando no hay CUIT en el archivo (ver resolverClientes()).
 */
class VentaImportController extends Controller
{
    /**
     * Mismo motivo que ProductoImportController::TAMANO_LOTE_IMPORTACION,
     * pero acá el lote se mide en VENTAS agrupadas, no en filas crudas del
     * Excel (una venta puede tener varias líneas de producto).
     */
    private const TAMANO_LOTE_IMPORTACION = 300;

    public function __construct(
        private readonly LectorArchivoExcel $lector,
        private readonly MapeoColumnasVentaService $mapeoColumnas,
        private readonly NormalizadorNumeroService $normalizador,
    ) {}

    public function subir(): View
    {
        return view('ventas.importar.subir');
    }

    public function previsualizar(SubirExcelVentasRequest $request): View
    {
        $archivo = $request->file('archivo');
        $token = (string) Str::uuid();
        $extension = $archivo->getClientOriginalExtension();

        $rutaRelativa = $archivo->storeAs('imports-temp', "{$token}.{$extension}", 'local');
        $rutaAbsoluta = Storage::disk('local')->path($rutaRelativa);

        $lectura = $this->lector->leer($rutaAbsoluta, $this->mapeoColumnas->detectarFilaEncabezado(...));
        $sugerencias = $this->mapeoColumnas->sugerir($lectura['encabezados']);

        Cache::put("import-ventas:{$token}", [
            'empresa_id' => $request->user()->empresa_id,
            'ruta' => $rutaRelativa,
            'encabezados' => $lectura['encabezados'],
            'nombre_archivo' => $archivo->getClientOriginalName(),
        ], now()->addMinutes(30));

        return view('ventas.importar.confirmar', [
            'token' => $token,
            'encabezados' => $lectura['encabezados'],
            'preview' => $lectura['preview'],
            'sugerencias' => $sugerencias,
            'campos' => MapeoColumnasVentaService::CAMPOS,
            'filasTotales' => count($lectura['filas']),
        ]);
    }

    /**
     * Segundo paso: con el mapeo ya elegido, agrupa las filas en ventas y
     * resuelve el cliente de cada una donde se pueda sola (ver
     * agruparYResolver()). Si no queda ninguna pendiente, va directo al
     * resumen final; si queda alguna sin CUIT reconocible, se le pide al
     * usuario que la resuelva a mano (ver resolverClientes()).
     */
    public function confirmar(ConfirmarMapeoImportacionVentasRequest $request): View|RedirectResponse
    {
        $datosImportacion = $request->datosImportacion();

        if (! $datosImportacion) {
            return redirect()->route('ventas.importar.subir')
                ->withErrors(['token' => 'La importación expiró. Volvé a subir el archivo.']);
        }

        $empresaId = $datosImportacion['empresa_id'];
        $mapeoPorIndice = $request->validated('mapeo');
        $rutaAbsoluta = Storage::disk('local')->path($datosImportacion['ruta']);

        $filas = $this->lector->leer($rutaAbsoluta, $this->mapeoColumnas->detectarFilaEncabezado(...))['filas'];

        [$grupos, $erroresDeLectura] = $this->agruparYResolver($filas, $mapeoPorIndice, $empresaId);

        Cache::put('import-ventas:'.$request->validated('token'), [
            ...$datosImportacion,
            'mapeo' => $mapeoPorIndice,
            'grupos' => $grupos,
            'errores_lectura' => $erroresDeLectura,
        ], now()->addMinutes(30));

        $pendientes = array_filter($grupos, fn (array $g) => $g['resolucion']['tipo'] === 'pendiente');

        if ($pendientes === []) {
            return $this->vistaConfirmarFinal($request->validated('token'), $grupos, $erroresDeLectura);
        }

        return view('ventas.importar.revisar-clientes', [
            'token' => $request->validated('token'),
            'pendientes' => $pendientes,
            'clientesParaBuscador' => Cliente::where('empresa_id', $empresaId)->orderBy('nombre')->get(['id', 'nombre', 'cuit']),
        ]);
    }

    /**
     * Tercer paso (solo si hizo falta): el usuario ya eligió, para cada
     * venta ambigua, un cliente existente o los datos para crear uno nuevo
     * — se completa la resolución guardada en el token y se pasa al resumen
     * final. Nada se guarda en la base todavía.
     */
    public function resolverClientes(ResolverClientesImportacionVentasRequest $request): View
    {
        $datosImportacion = $request->datosImportacion();
        $grupos = $datosImportacion['grupos'];
        $resolucion = $request->validated('resolucion');

        foreach ($resolucion as $indice => $eleccion) {
            if (! isset($grupos[$indice]) || $grupos[$indice]['resolucion']['tipo'] !== 'pendiente') {
                continue;
            }

            $grupos[$indice]['resolucion'] = $eleccion['tipo'] === 'existente'
                ? ['tipo' => 'existente', 'cliente_id' => (int) $eleccion['cliente_id']]
                : [
                    'tipo' => 'nuevo',
                    'nombre' => trim((string) $eleccion['nombre_nuevo']),
                    'cuit' => blank($eleccion['cuit_nuevo'] ?? null) ? null : trim((string) $eleccion['cuit_nuevo']),
                ];
        }

        Cache::put('import-ventas:'.$request->validated('token'), [
            ...$datosImportacion,
            'grupos' => $grupos,
        ], now()->addMinutes(30));

        return $this->vistaConfirmarFinal($request->validated('token'), $grupos, $datosImportacion['errores_lectura'] ?? []);
    }

    private function vistaConfirmarFinal(string $token, array $grupos, array $erroresDeLectura): View
    {
        $resueltos = array_filter($grupos, fn (array $g) => $g['resolucion']['tipo'] !== 'pendiente');
        $clientesNuevos = count(array_filter($resueltos, fn (array $g) => in_array($g['resolucion']['tipo'], ['cuit_nuevo', 'telefono_nuevo', 'nuevo'], true)));

        return view('ventas.importar.confirmar-final', [
            'token' => $token,
            'totalVentas' => count($resueltos),
            'clientesNuevos' => $clientesNuevos,
            'totalGeneral' => round(array_sum(array_column($resueltos, 'total')), 2),
            'erroresDeLectura' => $erroresDeLectura,
        ]);
    }

    /**
     * Camino principal (vía JavaScript, ver confirmar-final.blade.php):
     * mismo patrón de lotes que ProductoImportController::procesarLote(),
     * pero acá el offset avanza sobre VENTAS agrupadas (ya resueltas,
     * guardadas en el token), no sobre filas crudas.
     */
    public function procesarLote(ProcesarLoteImportacionVentasRequest $request): JsonResponse
    {
        $datosImportacion = $request->datosImportacion();

        if (! $datosImportacion) {
            return response()->json(['mensaje' => 'La importación expiró. Volvé a subir el archivo.'], 422);
        }

        $empresaId = $datosImportacion['empresa_id'];
        $grupos = $datosImportacion['grupos'];
        $offset = (int) $request->validated('offset');
        $total = count($grupos);

        $importacionId = $request->validated('importacion_id');

        $importacion = $importacionId
            ? ImportacionVenta::where('empresa_id', $empresaId)->findOrFail($importacionId)
            : ImportacionVenta::create([
                'empresa_id' => $empresaId,
                'user_id' => $request->user()->id,
                'nombre_archivo' => $datosImportacion['nombre_archivo'] ?? 'archivo.xlsx',
            ]);

        $gruposLote = array_slice($grupos, $offset, self::TAMANO_LOTE_IMPORTACION);

        $resultado = DB::transaction(fn () => $this->procesarGruposLote($gruposLote, $empresaId, $request->user()->id, $importacion));

        $importacion->update([
            'ventas_creadas_count' => $importacion->ventas_creadas_count + $resultado['creadas'],
            'clientes_creados_count' => $importacion->clientes_creados_count + $resultado['clientesCreados'],
            'monto_total_importado' => $importacion->monto_total_importado + $resultado['montoTotal'],
            'errores_count' => $importacion->errores_count + count($resultado['errores']),
        ]);

        $terminado = ($offset + count($gruposLote)) >= $total;

        if ($terminado) {
            Storage::disk('local')->delete($datosImportacion['ruta']);
            Cache::forget('import-ventas:'.$request->validated('token'));
        }

        return response()->json([
            'importacion_id' => $importacion->id,
            'offset_siguiente' => $offset + count($gruposLote),
            'total' => $total,
            'terminado' => $terminado,
            'creadas' => $resultado['creadas'],
            'clientesCreados' => $resultado['clientesCreados'],
            'errores' => $resultado['errores'],
        ]);
    }

    /**
     * Agrupa las filas crudas (una por línea de producto vendido) en ventas
     * y resuelve el cliente de cada una donde se pueda sin ambigüedad:
     *
     * - Con CUIT: siempre se resuelve solo (existe → se usa; no existe → se
     *   va a crear al confirmar), nunca queda "pendiente" — el CUIT manda,
     *   nunca se pisa el nombre de un cliente ya existente con el del Excel.
     * - Sin CUIT: por nombre normalizado, solo si hay una única coincidencia
     *   exacta se precarga como sugerencia — igual queda "pendiente" (nunca
     *   se acepta sola, hace falta que el usuario la confirme a mano).
     *
     * El matching de PRODUCTO por línea (ver buscarProductoCoincidente(),
     * llamado recién en procesarGruposLote()) es aparte y nunca bloqueante.
     *
     * @param  list<list<mixed>>  $filas
     * @param  array<int, string|null>  $mapeoPorIndice
     * @return array{0: list<array>, 1: list<string>}
     */
    private function agruparYResolver(array $filas, array $mapeoPorIndice, int $empresaId): array
    {
        $gruposPorClave = [];
        $errores = [];

        foreach ($filas as $indiceLocal => $fila) {
            if (collect($fila)->every(fn ($valor) => trim((string) $valor) === '')) {
                continue;
            }

            $numeroFilaExcel = $indiceLocal + 2;
            $datos = $this->extraerDatosFila($fila, $mapeoPorIndice);

            $fecha = $this->parsearFecha($datos['fecha'] ?? null);

            if ($fecha === null) {
                $errores[] = "Fila {$numeroFilaExcel}: la fecha no es válida.";

                continue;
            }

            if (blank($datos['producto_nombre'] ?? null)) {
                $errores[] = "Fila {$numeroFilaExcel}: falta el nombre del producto.";

                continue;
            }

            $cantidadNormalizada = $this->normalizador->normalizar($datos['cantidad'] ?? null);
            $precioNormalizado = $this->normalizador->normalizar($datos['precio_unitario'] ?? null);

            if (! is_numeric($cantidadNormalizada) || (float) $cantidadNormalizada <= 0) {
                $errores[] = "Fila {$numeroFilaExcel}: la cantidad no es un número válido.";

                continue;
            }

            if (! is_numeric($precioNormalizado) || (float) $precioNormalizado < 0) {
                $errores[] = "Fila {$numeroFilaExcel}: el precio unitario no es un número válido.";

                continue;
            }

            $cantidad = (float) $cantidadNormalizada;
            $precioUnitario = (float) $precioNormalizado;

            $clienteNombreExcel = blank($datos['cliente_nombre'] ?? null) ? null : trim((string) $datos['cliente_nombre']);
            $clienteCuitExcel = blank($datos['cliente_cuit'] ?? null) ? null : trim((string) $datos['cliente_cuit']);
            $clienteTelefonoExcel = blank($datos['cliente_telefono'] ?? null) ? null : trim((string) $datos['cliente_telefono']);

            if ($clienteNombreExcel === null && $clienteCuitExcel === null && $clienteTelefonoExcel === null) {
                $errores[] = "Fila {$numeroFilaExcel}: falta el nombre, el CUIT o el teléfono del cliente.";

                continue;
            }

            $referencia = blank($datos['referencia_venta'] ?? null) ? null : trim((string) $datos['referencia_venta']);

            // Sin columna de referencia, se agrupa por cliente+fecha — dos
            // ventas reales al mismo cliente el mismo día se mezclan en una
            // sola (se avisa en la pantalla de subida).
            // Normalizado (sin guiones/puntos ni prefijos de teléfono) para
            // que dos líneas de la misma venta no terminen en grupos
            // distintos solo porque el CUIT o el teléfono se tipeó con un
            // formato levemente distinto entre filas.
            $identificadorParaAgrupar = $this->cuitNormalizadoParaMatch($clienteCuitExcel)
                ?? $this->telefonoNormalizadoParaMatch($clienteTelefonoExcel)
                ?? $this->mapeoColumnas->normalizar((string) $clienteNombreExcel);

            $claveAgrupacion = $referencia !== null
                ? "ref:{$referencia}"
                : "auto:{$identificadorParaAgrupar}:{$fecha}";

            $montoFiadoNormalizado = $this->normalizador->normalizar($datos['monto_fiado'] ?? null);
            $montoFiadoFila = is_numeric($montoFiadoNormalizado) ? (float) $montoFiadoNormalizado : null;

            if (! isset($gruposPorClave[$claveAgrupacion])) {
                $gruposPorClave[$claveAgrupacion] = [
                    'fecha' => $fecha,
                    'cliente_nombre_excel' => $clienteNombreExcel,
                    'cliente_cuit_excel' => $clienteCuitExcel,
                    'cliente_telefono_excel' => $clienteTelefonoExcel,
                    'monto_fiado' => $montoFiadoFila,
                    'lineas' => [],
                ];
            }

            // Se espera repetido igual en todas las líneas de la misma venta
            // — si alguna línea lo trae vacío, se toma el primer valor no
            // vacío del grupo en vez de perderlo.
            if ($gruposPorClave[$claveAgrupacion]['monto_fiado'] === null && $montoFiadoFila !== null) {
                $gruposPorClave[$claveAgrupacion]['monto_fiado'] = $montoFiadoFila;
            }

            $gruposPorClave[$claveAgrupacion]['lineas'][] = [
                'producto_nombre' => trim((string) $datos['producto_nombre']),
                'producto_codigo' => blank($datos['producto_codigo'] ?? null) ? null : trim((string) $datos['producto_codigo']),
                'cantidad' => $cantidad,
                'precio_unitario' => $precioUnitario,
            ];
        }

        $clientesPorCuit = [];
        $clientesPorNombreNormalizado = [];
        $clientesPorTelefono = [];

        foreach (Cliente::where('empresa_id', $empresaId)->get(['id', 'nombre', 'cuit', 'telefono']) as $clienteExistente) {
            $clientesPorNombreNormalizado[$this->mapeoColumnas->normalizar($clienteExistente->nombre)][] = $clienteExistente->id;

            $cuitNormalizado = $this->cuitNormalizadoParaMatch($clienteExistente->cuit);

            if ($cuitNormalizado !== null) {
                $clientesPorCuit[$cuitNormalizado][] = $clienteExistente->id;
            }

            $telefonoNormalizado = $this->telefonoNormalizadoParaMatch($clienteExistente->telefono);

            if ($telefonoNormalizado !== null) {
                $clientesPorTelefono[$telefonoNormalizado][] = $clienteExistente->id;
            }
        }

        $grupos = [];

        foreach ($gruposPorClave as $grupo) {
            $total = round(array_sum(array_map(fn (array $l) => $l['cantidad'] * $l['precio_unitario'], $grupo['lineas'])), 2);

            if ($grupo['monto_fiado'] !== null && $grupo['monto_fiado'] > $total) {
                $errores[] = 'Venta de "'.($grupo['cliente_nombre_excel'] ?? $grupo['cliente_cuit_excel']).'" del '.$grupo['fecha'].": el monto fiado no puede superar el total (\${$total}).";

                continue;
            }

            $grupos[] = [
                'fecha' => $grupo['fecha'],
                'cliente_nombre_excel' => $grupo['cliente_nombre_excel'],
                'cliente_cuit_excel' => $grupo['cliente_cuit_excel'],
                'cliente_telefono_excel' => $grupo['cliente_telefono_excel'],
                'monto_fiado' => $grupo['monto_fiado'],
                'total' => $total,
                'lineas' => $grupo['lineas'],
                'resolucion' => $this->resolverCliente($grupo, $clientesPorCuit, $clientesPorTelefono, $clientesPorNombreNormalizado),
            ];
        }

        return [$grupos, $errores];
    }

    /**
     * Resuelve el cliente de una venta agrupada. CUIT y teléfono son ambos
     * identificadores "fuertes" (se usan solos, sin pedir confirmación) —
     * cuál de los dos trae el Excel es, en la práctica, la única
     * "configuración" que hace falta: si una columna no se mapea, simplemente
     * no participa de la resolución. El nombre, en cambio, nunca alcanza
     * solo — como mucho precarga una sugerencia que el usuario tiene que
     * confirmar a mano (ver revisar-clientes.blade.php).
     *
     * Si la venta trae CUIT y teléfono a la vez, los dos tienen que estar de
     * acuerdo (matchear al mismo cliente existente, o no matchear ninguno
     * todavía) para resolverse solos — si uno encuentra un cliente y el otro
     * encuentra uno distinto (o directamente no encuentra a nadie), no se
     * puede decidir sin arriesgar mezclar a dos clientes o pisar un dato
     * mal tipeado: se deja "pendiente" para que el usuario lo revise a mano.
     *
     * @param  array<string, Cliente>  $clientesPorCuit
     * @param  array<string, list<int>>  $clientesPorCuit
     * @param  array<string, list<int>>  $clientesPorTelefono
     * @param  array<string, list<int>>  $clientesPorNombreNormalizado
     * @return array{tipo: string, cliente_id?: int, nombre?: ?string, cuit?: ?string, telefono?: ?string, sugerencia_cliente_id?: ?int, motivo?: string}
     */
    private function resolverCliente(array $grupo, array $clientesPorCuit, array $clientesPorTelefono, array $clientesPorNombreNormalizado): array
    {
        $cuit = $grupo['cliente_cuit_excel'];
        $telefono = $grupo['cliente_telefono_excel'];

        $cuitNormalizado = $this->cuitNormalizadoParaMatch($cuit);
        $idsPorCuit = $cuitNormalizado !== null ? ($clientesPorCuit[$cuitNormalizado] ?? []) : [];
        $clientePorCuit = count($idsPorCuit) === 1 ? $idsPorCuit[0] : null;

        $telefonoNormalizado = $this->telefonoNormalizadoParaMatch($telefono);
        $idsPorTelefono = $telefonoNormalizado !== null ? ($clientesPorTelefono[$telefonoNormalizado] ?? []) : [];
        $clientePorTelefono = count($idsPorTelefono) === 1 ? $idsPorTelefono[0] : null;

        if ($cuit !== null && $telefono !== null) {
            if ($clientePorCuit !== $clientePorTelefono) {
                return ['tipo' => 'pendiente', 'motivo' => 'conflicto_cuit_telefono', 'sugerencia_cliente_id' => null];
            }

            return $clientePorCuit !== null
                ? ['tipo' => 'cuit_existente', 'cliente_id' => $clientePorCuit]
                : ['tipo' => 'cuit_nuevo', 'nombre' => $grupo['cliente_nombre_excel'] ?? $cuit, 'cuit' => $cuitNormalizado, 'telefono' => $telefono];
        }

        if ($cuit !== null) {
            return $clientePorCuit
                ? ['tipo' => 'cuit_existente', 'cliente_id' => $clientePorCuit]
                : ['tipo' => 'cuit_nuevo', 'nombre' => $grupo['cliente_nombre_excel'] ?? $cuit, 'cuit' => $cuitNormalizado, 'telefono' => null];
        }

        if ($telefono !== null) {
            return $clientePorTelefono
                ? ['tipo' => 'telefono_existente', 'cliente_id' => $clientePorTelefono]
                : ['tipo' => 'telefono_nuevo', 'nombre' => $grupo['cliente_nombre_excel'] ?? $telefono, 'cuit' => null, 'telefono' => $telefono];
        }

        $normalizado = $this->mapeoColumnas->normalizar((string) $grupo['cliente_nombre_excel']);
        $coincidencias = $clientesPorNombreNormalizado[$normalizado] ?? [];

        return [
            'tipo' => 'pendiente',
            'motivo' => 'sin_identificador',
            'sugerencia_cliente_id' => count($coincidencias) === 1 ? $coincidencias[0] : null,
        ];
    }

    /**
     * Normaliza un teléfono para matchear por igualdad exacta sin importar
     * el formato en que haya quedado cargado — nunca se intenta adivinar un
     * match parcial, solo se compara esto contra lo mismo del otro lado.
     *
     * Compara solo por los ÚLTIMOS 8 DÍGITOS (el número de abonado, sin
     * código de área) en vez de los 10 que usa
     * TieneTelefonoWhatsapp::telefonoSoloDigitos() (pensado para armar un
     * link de WhatsApp, no para esto) — así da lo mismo si alguno de los dos
     * lados trae o no el +54, el 9 de celular, el 0 de larga distancia o el
     * 15 típico argentino: todos esos prefijos quedan ANTES del número de
     * abonado, nunca dentro de sus últimos 8 dígitos, así que no hace falta
     * detectar ni remover cada uno por separado para que terminen
     * coincidiendo igual.
     */
    private function telefonoNormalizadoParaMatch(?string $telefono): ?string
    {
        if ($telefono === null) {
            return null;
        }

        $digitos = preg_replace('/\D+/', '', $telefono) ?? '';

        return strlen($digitos) >= 8 ? substr($digitos, -8) : null;
    }

    /**
     * Normaliza un CUIT/DNI para matchear por igualdad exacta sin importar
     * si viene con guiones, puntos o espacios ("20-12345678-9", "20.123.456.78-9",
     * "20 12345678 9") — a diferencia del teléfono, acá no se recorta nada:
     * el CUIT/DNI completo (sin separadores) es el identificador, no hay
     * ningún prefijo "de más" que ignorar.
     */
    private function cuitNormalizadoParaMatch(?string $cuit): ?string
    {
        if ($cuit === null) {
            return null;
        }

        $digitos = preg_replace('/\D+/', '', $cuit) ?? '';

        return $digitos !== '' ? $digitos : null;
    }

    /**
     * Núcleo de la escritura en base: por cada venta ya resuelta del lote,
     * resuelve/crea el Cliente, crea el Pedido en estado ya cobrado y sus
     * PedidoItem (en batch, igual criterio que ImportacionProductoCambio —
     * ver ProductoImportController::procesarLoteFilas()).
     *
     * @param  list<array>  $gruposLote
     * @return array{creadas: int, clientesCreados: int, montoTotal: float, errores: list<string>}
     */
    private function procesarGruposLote(array $gruposLote, int $empresaId, int $usuarioId, ImportacionVenta $importacion): array
    {
        $creadas = 0;
        $montoTotal = 0.0;
        $errores = [];
        $cambiosParaInsertar = [];
        $clientesNuevosPorClave = [];
        $idsClientesCreadosEnEsteLote = [];

        [$productosPorCodigo, $productosPorNombre] = $this->precachearProductosDelLote($gruposLote, $empresaId);

        $empresa = Empresa::where('id', $empresaId)->lockForUpdate()->first();
        $numero = $empresa->ultimo_numero_venta;

        foreach ($gruposLote as $grupo) {
            $resolucion = $grupo['resolucion'];
            $cliente = null;

            if (in_array($resolucion['tipo'], ['cuit_existente', 'telefono_existente', 'existente'], true)) {
                $cliente = Cliente::where('empresa_id', $empresaId)->find($resolucion['cliente_id']);
            } elseif (in_array($resolucion['tipo'], ['cuit_nuevo', 'telefono_nuevo', 'nuevo'], true)) {
                $nombre = trim((string) ($resolucion['nombre'] ?? ''));
                $cuit = blank($resolucion['cuit'] ?? null) ? null : trim((string) $resolucion['cuit']);
                $telefono = blank($resolucion['telefono'] ?? null) ? null : trim((string) $resolucion['telefono']);

                if ($nombre === '') {
                    $errores[] = 'Venta del '.$grupo['fecha'].': falta el nombre para crear el cliente.';

                    continue;
                }

                $clave = $cuit ?? ($telefono !== null ? 'telefono:'.$this->telefonoNormalizadoParaMatch($telefono) : null) ?? ('nombre:'.$this->mapeoColumnas->normalizar($nombre));

                if (! isset($clientesNuevosPorClave[$clave])) {
                    $clientesNuevosPorClave[$clave] = Cliente::create([
                        'empresa_id' => $empresaId,
                        'nombre' => $nombre,
                        'cuit' => $cuit,
                        'telefono' => $telefono,
                        'activo' => true,
                    ]);
                    $idsClientesCreadosEnEsteLote[] = $clientesNuevosPorClave[$clave]->id;
                }

                $cliente = $clientesNuevosPorClave[$clave];
            }

            if (! $cliente) {
                $errores[] = 'Venta de "'.($grupo['cliente_nombre_excel'] ?? $grupo['cliente_cuit_excel'] ?? '?').'" del '.$grupo['fecha'].': no se pudo resolver el cliente.';

                continue;
            }

            $montoFiado = ($grupo['monto_fiado'] ?? null) > 0 ? $grupo['monto_fiado'] : null;
            $numero++;

            $pedido = Pedido::create([
                'empresa_id' => $empresaId,
                'vendedor_id' => $usuarioId,
                'cliente_id' => $cliente->id,
                'cliente_nombre' => $cliente->nombre,
                'estado' => Pedido::ESTADO_COBRADO,
                'importado' => true,
                'total' => $grupo['total'],
                'monto_fiado' => $montoFiado,
                'total_cobrado' => round($grupo['total'] - ($montoFiado ?? 0), 2),
                'forma_pago' => 'importado',
                'tipo_comprobante' => 'remito',
                'cobrado_por' => $usuarioId,
                'numero_venta' => $numero,
                'cobrado_at' => $grupo['fecha'],
            ]);

            $itemsParaInsertar = [];

            foreach ($grupo['lineas'] as $linea) {
                $producto = $this->buscarProductoCoincidente($linea, $productosPorCodigo, $productosPorNombre);

                $itemsParaInsertar[] = [
                    'pedido_id' => $pedido->id,
                    'producto_id' => $producto?->id,
                    'nombre_producto' => $linea['producto_nombre'],
                    'cantidad' => (int) round($linea['cantidad']),
                    'precio_original' => $linea['precio_unitario'],
                    'precio_unitario' => $linea['precio_unitario'],
                    'precio_manual' => false,
                    'subtotal' => round($linea['cantidad'] * $linea['precio_unitario'], 2),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            PedidoItem::insert($itemsParaInsertar);

            $cambiosParaInsertar[] = [
                'importacion_id' => $importacion->id,
                'pedido_id' => $pedido->id,
                'cliente_id' => $cliente->id,
                'cliente_fue_creado' => in_array($cliente->id, $idsClientesCreadosEnEsteLote, true),
                'created_at' => now(),
                'updated_at' => now(),
            ];

            $creadas++;
            $montoTotal += $grupo['total'];
        }

        $empresa->update(['ultimo_numero_venta' => $numero]);

        if ($cambiosParaInsertar !== []) {
            ImportacionVentaCambio::insert($cambiosParaInsertar);
        }

        return [
            'creadas' => $creadas,
            'clientesCreados' => count($idsClientesCreadosEnEsteLote),
            'montoTotal' => $montoTotal,
            'errores' => $errores,
        ];
    }

    /**
     * Precachea en dos consultas (una por código, una por nombre) todos los
     * productos del catálogo que alguna línea del lote podría necesitar —
     * mismo motivo que ProductoImportController::procesarLoteFilas(): evitar
     * una consulta por línea. El matching nunca bloquea la fila: si no
     * aparece ningún producto, el ítem se guarda igual con producto_id=null.
     *
     * @param  list<array>  $gruposLote
     * @return array{0: array<string, Producto>, 1: array<string, Producto>}
     */
    private function precachearProductosDelLote(array $gruposLote, int $empresaId): array
    {
        $codigos = [];
        $nombres = [];

        foreach ($gruposLote as $grupo) {
            foreach ($grupo['lineas'] as $linea) {
                if ($linea['producto_codigo'] !== null) {
                    $codigos[] = $linea['producto_codigo'];
                }

                $nombres[] = $linea['producto_nombre'];
            }
        }

        $productosPorCodigo = $codigos === [] ? [] : Producto::where('empresa_id', $empresaId)
            ->whereIn('codigo', array_unique($codigos))
            ->get()
            ->keyBy('codigo')
            ->all();

        // whereIn() compara con la collation de la columna (utf8mb4_unicode_ci
        // en este proyecto), que ya es case-insensitive — no hace falta
        // normalizar mayúsculas/minúsculas a mano para este match.
        $productosPorNombre = $nombres === [] ? [] : Producto::where('empresa_id', $empresaId)
            ->whereIn('nombre', array_unique($nombres))
            ->get()
            ->keyBy(fn (Producto $p) => mb_strtolower($p->nombre))
            ->all();

        return [$productosPorCodigo, $productosPorNombre];
    }

    /**
     * @param  array<string, Producto>  $productosPorCodigo
     * @param  array<string, Producto>  $productosPorNombre
     */
    private function buscarProductoCoincidente(array $linea, array $productosPorCodigo, array $productosPorNombre): ?Producto
    {
        if ($linea['producto_codigo'] !== null && isset($productosPorCodigo[$linea['producto_codigo']])) {
            return $productosPorCodigo[$linea['producto_codigo']];
        }

        return $productosPorNombre[mb_strtolower($linea['producto_nombre'])] ?? null;
    }

    /**
     * @param  list<mixed>  $fila
     * @param  array<int|string, string|null>  $mapeoPorIndice
     * @return array<string, mixed>
     */
    private function extraerDatosFila(array $fila, array $mapeoPorIndice): array
    {
        $datos = [];

        foreach ($mapeoPorIndice as $indice => $campo) {
            if (blank($campo)) {
                continue;
            }

            $datos[$campo] = $fila[$indice] ?? null;
        }

        return $datos;
    }

    /**
     * Acepta tanto una celda de Excel ya leída como fecha (objeto DateTime,
     * si la columna tenía formato de fecha real) como texto en los formatos
     * más comunes de planillas argentinas — devuelve siempre "Y-m-d" o null
     * si no se pudo interpretar.
     */
    private function parsearFecha(mixed $valor): ?string
    {
        if (blank($valor)) {
            return null;
        }

        if ($valor instanceof \DateTimeInterface) {
            return Carbon::instance($valor)->format('Y-m-d');
        }

        $texto = trim((string) $valor);

        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd/m/y'] as $formato) {
            try {
                return Carbon::createFromFormat($formato, $texto)->format('Y-m-d');
            } catch (\Throwable) {
                continue;
            }
        }

        try {
            return Carbon::parse($texto)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
