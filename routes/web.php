<?php

use App\Http\Controllers\AjustePrecioBusquedaController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\AyudaController;
use App\Http\Controllers\CajaController;
use App\Http\Controllers\CajaSesionController;
use App\Http\Controllers\CarritoController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\ClienteImportController;
use App\Http\Controllers\ConfiguracionEmpresaController;
use App\Http\Controllers\CreditoController;
use App\Http\Controllers\EgresoController;
use App\Http\Controllers\FacturacionElectronicaController;
use App\Http\Controllers\GrupoProductoController;
use App\Http\Controllers\HistorialCajasController;
use App\Http\Controllers\HistorialSesionesController;
use App\Http\Controllers\ImportacionClienteController;
use App\Http\Controllers\ImportacionProductoController;
use App\Http\Controllers\ImportacionVentaController;
use App\Http\Controllers\MercadoPagoConfiguracionController;
use App\Http\Controllers\MotivoEgresoController;
use App\Http\Controllers\PedidoController;
use App\Http\Controllers\PresupuestoController;
use App\Http\Controllers\ProductoCargaRapidaController;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\ProductoImportController;
use App\Http\Controllers\PromocionController;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\ReposicionStockController;
use App\Http\Controllers\RegistroEmpresaController;
use App\Http\Controllers\ReporteProductoController;
use App\Http\Controllers\SeguridadAccesoController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\Superadmin\EmpresaController as SuperadminEmpresaController;
use App\Http\Controllers\Superadmin\PerfilController as SuperadminPerfilController;
use App\Http\Controllers\Superadmin\VencimientoController as SuperadminVencimientoController;
use App\Http\Controllers\TicketPublicoController;
use App\Http\Controllers\VentaController;
use App\Http\Controllers\VentaImportController;
use Illuminate\Support\Facades\Route;

// No es un simple Route::redirect('/', '/login'): el middleware 'guest' de
// Laravel, al no encontrar ninguna ruta llamada 'dashboard' ni 'home', cae de
// vuelta acá para un usuario ya logueado — con un redirect fijo a /login eso
// es un loop infinito para cualquiera que ya tenga sesión (se vio en la PWA,
// que siempre arranca en '/', mandando ERR_TOO_MANY_REDIRECTS; ver
// User::rutaInicio()).
Route::get('/', fn () => auth()->check()
    ? redirect()->route(auth()->user()->rutaInicio())
    : redirect()->route('login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1');

    Route::get('/registro-empresa', [RegistroEmpresaController::class, 'create'])->name('empresas.registro');
    Route::post('/registro-empresa', [RegistroEmpresaController::class, 'store'])->name('empresas.registro.store')->middleware('throttle:10,1');

    Route::get('/forgot-password', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'store'])->name('password.email')->middleware('throttle:6,1');
    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'store'])->name('password.update')->middleware('throttle:6,1');
});

// Pública a propósito (ni 'guest' ni 'auth'): hay que poder leerla antes de
// registrarse (sin sesión) y también después, ya logueado (link en el pie
// de página) — ver resources/views/legal/terminos.blade.php.
Route::get('/terminos', fn () => view('legal.terminos'))->name('terminos');

// Sin login: el link que se manda por WhatsApp al teléfono del cliente nunca
// tiene sesión en el sistema. La seguridad depende 100% de la firma de la
// URL (middleware `signed`), no de `auth`/`role` — ver TicketPublicoController.
Route::get('/comprobantes/compartido/{pedido}/{tipo}', TicketPublicoController::class)
    ->name('ticket.publico')
    ->middleware('signed');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::middleware(['cuenta.activa', 'sesion.actividad'])->group(function () {
        Route::prefix('ayuda')->name('ayuda.')->group(function () {
            Route::get('/', [AyudaController::class, 'index'])->name('index');
            Route::get('/{seccion}', [AyudaController::class, 'seccion'])->name('seccion');
            Route::get('/{seccion}/{tema}', [AyudaController::class, 'tema'])->name('tema');
        });

        // Prefijo aparte (no "ayuda/widget") a propósito: si fuera un
        // sub-path de /ayuda, colisionaría con la ruta comodín
        // /ayuda/{seccion} ("widget" matchearía ahí primero). Estas 3 rutas
        // devuelven el mismo contenido con un layout mínimo, para el
        // <iframe> del globo flotante — ver partials.ayuda-flotante.
        Route::prefix('ayuda-widget')->name('ayuda.widget.')->group(function () {
            Route::get('/', [AyudaController::class, 'indexWidget'])->name('index');
            Route::get('/{seccion}', [AyudaController::class, 'seccionWidget'])->name('seccion');
            Route::get('/{seccion}/{tema}', [AyudaController::class, 'temaWidget'])->name('tema');
        });

        Route::prefix('staff')->name('staff.')->middleware('role:admin')->group(function () {
            Route::get('/', [StaffController::class, 'index'])->name('index');
            Route::get('/nuevo', [StaffController::class, 'create'])->name('create');
            Route::post('/', [StaffController::class, 'store'])->name('store');
            Route::get('/{staff}/editar', [StaffController::class, 'edit'])->name('edit');
            Route::put('/{staff}', [StaffController::class, 'update'])->name('update');
            Route::post('/{staff}/activar', [StaffController::class, 'activar'])->name('activar');
            Route::post('/{staff}/desactivar', [StaffController::class, 'desactivar'])->name('desactivar');
            Route::get('/sesiones', [HistorialSesionesController::class, 'index'])->name('sesiones');

            Route::prefix('seguridad')->name('seguridad.')->group(function () {
                Route::get('/', [SeguridadAccesoController::class, 'edit'])->name('edit');
                Route::put('/ip', [SeguridadAccesoController::class, 'actualizarIp'])->name('ip.update');
                Route::put('/horario', [SeguridadAccesoController::class, 'actualizarHorarioHabilitado'])->name('horario.update');
                Route::post('/turnos', [SeguridadAccesoController::class, 'guardarTurno'])->name('turnos.store');
                Route::delete('/turnos/{turno}', [SeguridadAccesoController::class, 'eliminarTurno'])->name('turnos.destroy');
            });
        });

        Route::prefix('productos')->name('productos.')->middleware('role:admin')->group(function () {
            Route::get('/', [ProductoController::class, 'index'])->name('index');
            Route::get('/exportar', [ProductoController::class, 'exportar'])->name('exportar');
            Route::match(['GET', 'POST'], '/exportar-pdf', [ProductoController::class, 'exportarPdf'])->name('exportarPdf');
            Route::get('/nuevo', [ProductoController::class, 'create'])->name('create');
            Route::post('/', [ProductoController::class, 'store'])->name('store');
            Route::post('/buscar-codigo-barra', [ProductoController::class, 'buscarPorCodigoBarra'])
                ->middleware('throttle:30,1')
                ->name('buscarCodigoBarra');
            Route::get('/buscar-para-reponer', [ProductoController::class, 'buscarParaReponer'])
                ->middleware('throttle:60,1')
                ->name('buscarParaReponer');
            Route::get('/ids-filtrados', [ProductoController::class, 'idsFiltrados'])
                ->middleware('throttle:60,1')
                ->name('idsFiltrados');
            Route::post('/carga-rapida', [ProductoCargaRapidaController::class, 'agregar'])
                ->middleware('throttle:60,1')
                ->name('cargaRapida');
            Route::post('/por-ids', [ProductoController::class, 'porIds'])
                ->middleware('throttle:60,1')
                ->name('porIds');
            Route::get('/{producto}/editar', [ProductoController::class, 'edit'])->name('edit');
            Route::put('/{producto}', [ProductoController::class, 'update'])->name('update');
            Route::post('/ajustar-precio-busqueda', [ProductoController::class, 'ajustarPrecioBusqueda'])->name('ajustarPrecioBusqueda');

            Route::prefix('ajustes-precio')->name('ajustesPrecio.')->group(function () {
                Route::get('/', [AjustePrecioBusquedaController::class, 'index'])->name('index');
                Route::post('/{ajuste}/deshacer', [AjustePrecioBusquedaController::class, 'deshacer'])->name('deshacer');
            });
            Route::post('/{producto}/activar', [ProductoController::class, 'activar'])->name('activar');
            Route::post('/{producto}/desactivar', [ProductoController::class, 'desactivar'])->name('desactivar');

            Route::get('/importar', [ProductoImportController::class, 'subir'])->name('importar.subir');
            Route::post('/importar', [ProductoImportController::class, 'previsualizar'])->name('importar.previsualizar');
            Route::post('/importar/confirmar', [ProductoImportController::class, 'confirmar'])->name('importar.confirmar');
            Route::post('/importar/procesar-lote', [ProductoImportController::class, 'procesarLote'])->name('importar.procesarLote');

            Route::prefix('importar-foto')->name('importarFoto.')->group(function () {
                Route::get('/', [ProductoImportController::class, 'subirFoto'])->name('subir');
                Route::post('/extraer', [ProductoImportController::class, 'extraerFoto'])
                    ->middleware('throttle:5,1') // única ruta que llama a la API paga
                    ->name('extraer');
                Route::post('/confirmar', [ProductoImportController::class, 'confirmarExtraccion'])->name('confirmar');
            });

            Route::prefix('importar-pdf')->name('importarPdf.')->group(function () {
                Route::get('/', [ProductoImportController::class, 'subirPdf'])->name('subir');
                Route::post('/convertir', [ProductoImportController::class, 'convertirPdf'])->name('convertir');
                Route::post('/extraer-pagina', [ProductoImportController::class, 'extraerPaginaPdf'])
                    ->middleware('throttle:40,1') // única ruta que llama a la API paga, una vez por página (hasta 30 páginas + margen)
                    ->name('extraerPagina');
                Route::post('/revisar', [ProductoImportController::class, 'mostrarRevisionPdf'])->name('revisar');
            });

            Route::prefix('grupos')->name('grupos.')->group(function () {
                Route::get('/', [GrupoProductoController::class, 'index'])->name('index');
                Route::post('/', [GrupoProductoController::class, 'store'])->name('store');
                Route::get('/{grupo}', [GrupoProductoController::class, 'show'])->name('show');
                Route::get('/{grupo}/exportar', [GrupoProductoController::class, 'exportar'])->name('exportar');
                Route::post('/{grupo}/agregar-productos', [GrupoProductoController::class, 'agregarProductos'])->name('agregarProductos');
                Route::delete('/{grupo}', [GrupoProductoController::class, 'destroy'])->name('destroy');
                Route::post('/{grupo}/ajustar-precio', [GrupoProductoController::class, 'ajustarPrecio'])->name('ajustarPrecio');
            });

            Route::prefix('proveedores')->name('proveedores.')->group(function () {
                Route::get('/', [ProveedorController::class, 'index'])->name('index');
                Route::get('/nuevo', [ProveedorController::class, 'create'])->name('create');
                Route::post('/', [ProveedorController::class, 'store'])->name('store');
                Route::get('/{proveedor}/editar', [ProveedorController::class, 'edit'])->name('edit');
                Route::put('/{proveedor}', [ProveedorController::class, 'update'])->name('update');
                Route::post('/{proveedor}/activar', [ProveedorController::class, 'activar'])->name('activar');
                Route::post('/{proveedor}/desactivar', [ProveedorController::class, 'desactivar'])->name('desactivar');
            });

            Route::prefix('importaciones')->name('importaciones.')->group(function () {
                Route::get('/', [ImportacionProductoController::class, 'index'])->name('index');
                Route::post('/{importacion}/deshacer', [ImportacionProductoController::class, 'deshacer'])->name('deshacer');
            });

            Route::prefix('reposiciones')->name('reposiciones.')->group(function () {
                Route::get('/', [ReposicionStockController::class, 'index'])->name('index');
                Route::post('/', [ReposicionStockController::class, 'store'])->name('store');

                // Antes del /{reposicion} de abajo: si quedara después, ese
                // wildcard se comería "importar-foto" como si fuera un id.
                Route::prefix('importar-foto')->name('importarFoto.')->group(function () {
                    Route::get('/', [ReposicionStockController::class, 'subirFoto'])->name('subir');
                    Route::post('/extraer', [ReposicionStockController::class, 'extraerFoto'])
                        ->middleware('throttle:5,1') // única ruta que llama a la API paga
                        ->name('extraer');
                });

                Route::get('/{reposicion}', [ReposicionStockController::class, 'show'])->name('show');
                Route::put('/{reposicion}', [ReposicionStockController::class, 'update'])->name('update');
                Route::post('/{reposicion}/deshacer', [ReposicionStockController::class, 'deshacer'])->name('deshacer');
            });

            Route::prefix('promociones')->name('promociones.')->group(function () {
                Route::post('/previsualizar', [PromocionController::class, 'previsualizar'])->name('previsualizar');
                Route::post('/', [PromocionController::class, 'store'])->name('store');
                Route::get('/{promocion}/editar', [PromocionController::class, 'edit'])->name('edit');
                Route::put('/{promocion}', [PromocionController::class, 'update'])->name('update');
            });
        });

        Route::prefix('clientes')->name('clientes.')->middleware('role:admin')->group(function () {
            Route::get('/', [ClienteController::class, 'index'])->name('index');
            Route::get('/exportar', [ClienteController::class, 'exportar'])->name('exportar');
            Route::get('/nuevo', [ClienteController::class, 'create'])->name('create');
            Route::post('/', [ClienteController::class, 'store'])->name('store');
            Route::get('/{cliente}/editar', [ClienteController::class, 'edit'])->name('edit');
            Route::put('/{cliente}', [ClienteController::class, 'update'])->name('update');
            Route::post('/{cliente}/activar', [ClienteController::class, 'activar'])->name('activar');
            Route::post('/{cliente}/desactivar', [ClienteController::class, 'desactivar'])->name('desactivar');

            Route::get('/importar', [ClienteImportController::class, 'subir'])->name('importar.subir');
            Route::post('/importar', [ClienteImportController::class, 'previsualizar'])->name('importar.previsualizar');
            Route::post('/importar/confirmar', [ClienteImportController::class, 'confirmar'])->name('importar.confirmar');

            Route::prefix('importar-foto')->name('importarFoto.')->group(function () {
                Route::get('/', [ClienteImportController::class, 'subirFoto'])->name('subir');
                Route::post('/extraer', [ClienteImportController::class, 'extraerFoto'])
                    ->middleware('throttle:5,1') // única ruta que llama a la API paga
                    ->name('extraer');
                Route::post('/confirmar', [ClienteImportController::class, 'confirmarExtraccion'])->name('confirmar');
            });

            Route::prefix('importaciones')->name('importaciones.')->group(function () {
                Route::get('/', [ImportacionClienteController::class, 'index'])->name('index');
                Route::post('/{importacion}/deshacer', [ImportacionClienteController::class, 'deshacer'])->name('deshacer');
            });
        });

        Route::middleware('role:admin')->group(function () {
            Route::get('/configuracion', [ConfiguracionEmpresaController::class, 'edit'])->name('configuracion.edit');
            Route::put('/configuracion', [ConfiguracionEmpresaController::class, 'update'])->name('configuracion.update');
            Route::put('/configuracion/datos-empresa', [ConfiguracionEmpresaController::class, 'actualizarDatos'])->name('configuracion.datos.update');
            Route::put('/configuracion/logo', [ConfiguracionEmpresaController::class, 'actualizarLogo'])->name('configuracion.logo.update');
            Route::delete('/configuracion/logo', [ConfiguracionEmpresaController::class, 'eliminarLogo'])->name('configuracion.logo.destroy');
            Route::post('/configuracion/balanza/probar', [ConfiguracionEmpresaController::class, 'probarCodigoBalanza'])
                ->middleware('throttle:60,1')
                ->name('configuracion.balanza.probar');

            Route::post('/configuracion/facturacion-electronica', [FacturacionElectronicaController::class, 'iniciar'])
                ->name('configuracion.facturacion.iniciar');
            Route::get('/configuracion/facturacion-electronica/estado', [FacturacionElectronicaController::class, 'estado'])
                ->name('configuracion.facturacion.estado');

            Route::get('/configuracion/mercadopago/conectar', [MercadoPagoConfiguracionController::class, 'conectar'])
                ->name('configuracion.mercadopago.conectar');
            Route::post('/configuracion/mercadopago/conectar', [MercadoPagoConfiguracionController::class, 'conectarConfirmado'])
                ->middleware('throttle:5,1')
                ->name('configuracion.mercadopago.conectar.confirmar');
            Route::get('/configuracion/mercadopago/callback', [MercadoPagoConfiguracionController::class, 'callback'])
                ->name('configuracion.mercadopago.callback');
            Route::post('/configuracion/mercadopago/configurar-pos', [MercadoPagoConfiguracionController::class, 'configurarPos'])
                ->name('configuracion.mercadopago.configurar-pos');
            Route::get('/configuracion/mercadopago/qr-descargar', [MercadoPagoConfiguracionController::class, 'descargarQr'])
                ->name('configuracion.mercadopago.qr-descargar');

            Route::get('/egresos', [EgresoController::class, 'index'])->name('egresos.index');

            Route::prefix('cajas')->name('cajas.')->group(function () {
                Route::get('/', [HistorialCajasController::class, 'index'])->name('index');
                Route::get('/{caja}', [HistorialCajasController::class, 'show'])->name('show');
            });

            Route::prefix('egresos/motivos')->name('egresos.motivos.')->group(function () {
                Route::get('/', [MotivoEgresoController::class, 'index'])->name('index');
                Route::post('/', [MotivoEgresoController::class, 'store'])->name('store');
                Route::post('/{motivo}/activar', [MotivoEgresoController::class, 'activar'])->name('activar');
                Route::post('/{motivo}/desactivar', [MotivoEgresoController::class, 'desactivar'])->name('desactivar');
                Route::post('/{motivo}/alternar-requiere-producto', [MotivoEgresoController::class, 'alternarRequiereProducto'])->name('alternarRequiereProducto');
                Route::post('/{motivo}/alternar-solo-proveedores', [MotivoEgresoController::class, 'alternarSoloProveedores'])->name('alternarSoloProveedores');
            });
        });

        Route::prefix('carritos')->name('carritos.')->middleware('role:admin,vendedor,cajero_vendedor')->group(function () {
            Route::get('/', [CarritoController::class, 'index'])->name('index');
            Route::post('/', [CarritoController::class, 'store'])->name('store');
            Route::get('/buscar-producto', [CarritoController::class, 'buscarProducto'])
                ->middleware('throttle:120,1')
                ->name('buscarProducto');
            Route::get('/buscar-codigo-balanza', [CarritoController::class, 'buscarCodigoBalanza'])
                ->middleware('throttle:120,1')
                ->name('buscarCodigoBalanza');
            Route::get('/{pedido}', [CarritoController::class, 'show'])->name('show');
            Route::post('/{pedido}/interpretar-voz', [CarritoController::class, 'interpretarVoz'])
                ->middleware('throttle:20,1')
                ->name('interpretarVoz');
            Route::put('/{pedido}/nombre', [CarritoController::class, 'renombrar'])->name('renombrar');
            Route::post('/{pedido}/items', [CarritoController::class, 'agregarItem'])->name('items.store');
            Route::post('/{pedido}/items/lote', [CarritoController::class, 'agregarItemsEnLote'])->name('items.storeLote');
            Route::put('/{pedido}/items/{item}', [CarritoController::class, 'actualizarItem'])->name('items.update');
            Route::delete('/{pedido}/items/{item}', [CarritoController::class, 'quitarItem'])->name('items.destroy');
            Route::post('/{pedido}/cerrar', [CarritoController::class, 'cerrar'])->name('cerrar');
            Route::post('/{pedido}/cancelar', [CarritoController::class, 'cancelar'])->name('cancelar');
        });

        Route::prefix('caja')->name('caja.')->middleware('role:admin,cajero,cajero_vendedor')->group(function () {
            Route::get('/', [CajaController::class, 'index'])->name('index');
            Route::get('/buscar-producto', [CajaController::class, 'buscarProducto'])
                ->middleware('throttle:120,1')
                ->name('buscarProducto');
            Route::get('/{pedido}', [CajaController::class, 'show'])->name('show');
            Route::get('/{pedido}/editar', [CajaController::class, 'editar'])->name('editar');
            Route::post('/{pedido}/editar', [CajaController::class, 'actualizarItems'])->name('actualizarItems');
            Route::post('/{pedido}/cobrar', [CajaController::class, 'cobrar'])->name('cobrar');
            Route::get('/intentos-mercadopago/{intento}/estado', [CajaController::class, 'estadoIntento'])->name('mercadopago.estado');
            Route::post('/intentos-mercadopago/{intento}/cancelar', [CajaController::class, 'cancelarIntento'])->name('mercadopago.cancelar');
        });

        Route::prefix('mi-caja')->name('caja-sesion.')->middleware('role:admin,cajero,cajero_vendedor')->group(function () {
            Route::get('/', [CajaSesionController::class, 'show'])->name('show');
            Route::post('/abrir', [CajaSesionController::class, 'abrir'])->name('abrir');
            Route::post('/cerrar', [CajaSesionController::class, 'cerrar'])->name('cerrar');
            Route::get('/{caja}', [CajaSesionController::class, 'detalle'])->name('detalle');
        });

        Route::post('/egresos', [EgresoController::class, 'store'])->name('egresos.store')->middleware('role:admin,cajero,cajero_vendedor');
        Route::get('/egresos/buscar-producto', [EgresoController::class, 'buscarProducto'])
            ->name('egresos.buscarProducto')
            ->middleware(['role:admin,cajero,cajero_vendedor', 'throttle:120,1']);

        Route::prefix('creditos')->name('creditos.')->middleware('role:admin,cajero,cajero_vendedor')->group(function () {
            Route::get('/', [CreditoController::class, 'index'])->name('index');
            Route::post('/pagos', [CreditoController::class, 'registrarPago'])->name('pagos.store');
            Route::get('/pagos/{pago}/comprobante.pdf', [CreditoController::class, 'comprobantePagoPdf'])->name('pagos.comprobantePdf');
            Route::get('/pagos/{pago}/imprimir', [CreditoController::class, 'imprimirPago'])->name('pagos.imprimir');
            Route::put('/pagos/{pago}', [CreditoController::class, 'actualizarPago'])->name('pagos.update');
            Route::post('/pagos/{pago}/anular', [CreditoController::class, 'anularPago'])->name('pagos.anular');
            Route::put('/clientes/{cliente}/promesa-pago', [CreditoController::class, 'actualizarPromesaPago'])->name('clientes.promesaPago.update');
            Route::post('/promesa-pago-masiva', [CreditoController::class, 'actualizarPromesaPagoMasiva'])->name('promesaPagoMasiva');
        });

        Route::prefix('presupuestos')->name('presupuestos.')->middleware('role:admin,cajero,cajero_vendedor')->group(function () {
            Route::get('/', [PresupuestoController::class, 'index'])->name('index');
            Route::post('/', [PresupuestoController::class, 'store'])->name('store');
            Route::get('/buscar-producto', [PresupuestoController::class, 'buscarProducto'])
                ->middleware('throttle:120,1')
                ->name('buscarProducto');
            Route::get('/buscar-codigo-balanza', [PresupuestoController::class, 'buscarCodigoBalanza'])
                ->middleware('throttle:120,1')
                ->name('buscarCodigoBalanza');
            Route::get('/{pedido}', [PresupuestoController::class, 'show'])->name('show');
            Route::put('/{pedido}/cliente', [PresupuestoController::class, 'actualizarCliente'])->name('cliente.update');
            Route::post('/{pedido}/items', [PresupuestoController::class, 'agregarItem'])->name('items.store');
            Route::put('/{pedido}/items/{item}', [PresupuestoController::class, 'actualizarItem'])->name('items.update');
            Route::delete('/{pedido}/items/{item}', [PresupuestoController::class, 'quitarItem'])->name('items.destroy');
            Route::post('/{pedido}/cobrar', [PresupuestoController::class, 'cobrar'])->name('cobrar');
            Route::post('/{pedido}/cancelar', [PresupuestoController::class, 'cancelar'])->name('cancelar');
            Route::get('/{pedido}/ticket.pdf', [PresupuestoController::class, 'ticketPdf'])->name('ticketPdf');
            Route::get('/{pedido}/ticket/imprimir', [PresupuestoController::class, 'imprimirTicket'])->name('imprimirTicket');
            Route::post('/{pedido}/enviar-email', [PresupuestoController::class, 'enviarEmail'])->name('enviarEmail')->middleware('throttle:10,1');
        });

        Route::prefix('pedidos')->name('pedidos.')->middleware('role:admin,vendedor,cajero,cajero_vendedor')->group(function () {
            Route::get('/', [PedidoController::class, 'index'])->name('index');
            Route::get('/buscar-producto', [PedidoController::class, 'buscarProducto'])
                ->middleware('throttle:120,1')
                ->name('buscarProducto');
            Route::get('/{pedido}', [PedidoController::class, 'show'])->name('show');
            Route::get('/{pedido}/editar', [PedidoController::class, 'editar'])->name('editar');
            Route::post('/{pedido}/editar', [PedidoController::class, 'actualizarItems'])->name('actualizarItems');
            Route::post('/{pedido}/pasar-a-caja', [PedidoController::class, 'pasarACaja'])->name('pasarACaja');
            Route::post('/{pedido}/cancelar', [PedidoController::class, 'cancelar'])->name('cancelar');
        });

        Route::prefix('ventas')->name('ventas.')->middleware('role:admin,cajero,cajero_vendedor')->group(function () {
            Route::get('/', [VentaController::class, 'index'])->name('index');
            Route::get('/exportar-pdf', [VentaController::class, 'exportarPdf'])->name('exportarPdf');
            Route::get('/reporte-producto', [ReporteProductoController::class, 'index'])->name('reporteProducto');
            Route::get('/reporte-producto/buscar-producto', [ReporteProductoController::class, 'buscarProducto'])
                ->name('reporteProducto.buscarProducto')
                ->middleware('throttle:60,1');
            Route::get('/buscar-producto', [VentaController::class, 'buscarProducto'])
                ->name('buscarProducto')
                ->middleware('throttle:60,1');

            // Antes del wildcard /{pedido} de abajo — si quedara después, ese
            // wildcard capturaría /ventas/importar como si "importar" fuera
            // un id de pedido (mismo motivo ya aplicado en otros lados del
            // proyecto, ej. productos/importar-foto).
            Route::middleware('role:admin')->group(function () {
                Route::get('/importar', [VentaImportController::class, 'subir'])->name('importar.subir');
                Route::post('/importar', [VentaImportController::class, 'previsualizar'])->name('importar.previsualizar');
                Route::post('/importar/confirmar', [VentaImportController::class, 'confirmar'])->name('importar.confirmar');
                Route::post('/importar/resolver-clientes', [VentaImportController::class, 'resolverClientes'])->name('importar.resolverClientes');
                Route::post('/importar/procesar-lote', [VentaImportController::class, 'procesarLote'])->name('importar.procesarLote');

                Route::prefix('importaciones')->name('importaciones.')->group(function () {
                    Route::get('/', [ImportacionVentaController::class, 'index'])->name('index');
                    Route::post('/{importacion}/deshacer', [ImportacionVentaController::class, 'deshacer'])->name('deshacer');
                });
            });

            Route::get('/{pedido}', [VentaController::class, 'show'])->name('show');
            Route::get('/{pedido}/editar', [VentaController::class, 'edit'])->name('edit');
            Route::post('/{pedido}/editar', [VentaController::class, 'update'])->name('update');
            Route::post('/{pedido}/confirmar-reapertura', [VentaController::class, 'confirmarReapertura'])->name('confirmarReapertura');
            Route::post('/{pedido}/reintentar-facturacion', [VentaController::class, 'reintentarFacturacion'])->name('reintentarFacturacion');
            Route::post('/{pedido}/enviar-email', [VentaController::class, 'enviarEmail'])->name('enviarEmail')->middleware('throttle:10,1');
            Route::get('/{pedido}/comprobante.pdf', [VentaController::class, 'comprobantePdf'])->name('comprobantePdf');
            Route::get('/{pedido}/remito.pdf', [VentaController::class, 'remitoPdf'])->name('remitoPdf');
            Route::get('/{pedido}/comprobante/imprimir', [VentaController::class, 'imprimirComprobante'])->name('imprimirComprobante');
            Route::get('/{pedido}/remito/imprimir', [VentaController::class, 'imprimirRemito'])->name('imprimirRemito');
            Route::post('/{pedido}/anular', [VentaController::class, 'anularFactura'])->name('anularFactura');
            Route::post('/{pedido}/anular-remito', [VentaController::class, 'anularRemito'])->name('anularRemito');
            Route::post('/{pedido}/reintentar-nota-credito', [VentaController::class, 'reintentarNotaCredito'])->name('reintentarNotaCredito');
            Route::post('/{pedido}/reembolsar-mercadopago', [VentaController::class, 'reembolsarMercadoPago'])->name('reembolsarMercadoPago');
            Route::get('/{pedido}/nota-credito.pdf', [VentaController::class, 'notaCreditoPdf'])->name('notaCreditoPdf');
            Route::get('/{pedido}/nota-credito/imprimir', [VentaController::class, 'imprimirNotaCredito'])->name('imprimirNotaCredito');
        });
    });

    Route::prefix('superadmin')->name('superadmin.')->middleware('role:superadmin')->group(function () {
        Route::get('/perfil', [SuperadminPerfilController::class, 'edit'])->name('perfil.edit');
        Route::put('/perfil', [SuperadminPerfilController::class, 'update'])->name('perfil.update');
        Route::put('/perfil/icono', [SuperadminPerfilController::class, 'actualizarIcono'])->name('perfil.icono.update');
        Route::delete('/perfil/icono', [SuperadminPerfilController::class, 'eliminarIcono'])->name('perfil.icono.destroy');

        Route::get('/empresas', [SuperadminEmpresaController::class, 'index'])->name('empresas.index');
        Route::get('/empresas/{empresa}', [SuperadminEmpresaController::class, 'show'])->name('empresas.show');
        Route::post('/empresas/{empresa}/aprobar', [SuperadminEmpresaController::class, 'aprobar'])->name('empresas.aprobar');
        Route::post('/empresas/{empresa}/rechazar', [SuperadminEmpresaController::class, 'rechazar'])->name('empresas.rechazar');
        Route::post('/empresas/{empresa}/suspender', [SuperadminEmpresaController::class, 'suspender'])->name('empresas.suspender');
        Route::post('/empresas/{empresa}/reactivar', [SuperadminEmpresaController::class, 'reactivar'])->name('empresas.reactivar');
        Route::post('/empresas/{empresa}/pagos', [SuperadminEmpresaController::class, 'registrarPago'])->name('empresas.pagos.store');
        Route::delete('/empresas/{empresa}/pagos/{pago}', [SuperadminEmpresaController::class, 'eliminarPago'])->name('empresas.pagos.destroy');
        Route::post('/empresas/{empresa}/usuarios/{usuario}/resetear-password', [SuperadminEmpresaController::class, 'resetearPassword'])->name('empresas.usuarios.resetearPassword');

        Route::get('/vencimientos', [SuperadminVencimientoController::class, 'index'])->name('vencimientos.index');
    });
});
