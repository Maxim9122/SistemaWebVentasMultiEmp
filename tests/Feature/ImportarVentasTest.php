<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\ImportacionVenta;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Prueba end-to-end del flujo completo de "Importar ventas" (deuda histórica
 * / cuenta corriente) con un Excel real, cubriendo los 4 casos de resolución
 * de cliente: CUIT ya existente, CUIT nuevo, sin CUIT con sugerencia por
 * nombre, y sin CUIT sin ninguna coincidencia. Corre contra sqlite en
 * memoria (ver phpunit.xml) — no toca la base de datos local ni la de
 * producción.
 */
/**
 * Corre con DatabaseTransactions (no RefreshDatabase) contra la base de
 * desarrollo local real, con rollback automático al final de cada test —
 * el proyecto no tiene una base de testing en sqlite utilizable (una
 * migración vieja no portable rompe RefreshDatabase para todo el
 * proyecto, preexistente, no introducido por esta funcionalidad). Hay que
 * forzar DB_CONNECTION=mysql como variable de entorno del proceso (phpunit.xml
 * fuerza sqlite pero sin force="true", así que respeta la del proceso):
 * ver el comando exacto en la nota al pie de este archivo.
 */
class ImportarVentasTest extends TestCase
{
    use DatabaseTransactions;

    private string $rutaExcelTemporal = '';

    protected function tearDown(): void
    {
        if ($this->rutaExcelTemporal !== '' && file_exists($this->rutaExcelTemporal)) {
            unlink($this->rutaExcelTemporal);
        }

        parent::tearDown();
    }

    private function crearEmpresa(bool $controlaStock = false): Empresa
    {
        return Empresa::create([
            'razon_social' => 'Ferreteria de prueba',
            'cuit' => '20111111112',
            'email_contacto' => 'contacto@ejemplo.com',
            'estado' => 'activa',
            'controla_stock' => $controlaStock,
            'ultimo_numero_venta' => 0,
        ]);
    }

    private function crearAdmin(Empresa $empresa): User
    {
        return User::create([
            'empresa_id' => $empresa->id,
            'role' => 'admin',
            'name' => 'Admin de prueba',
            'email' => 'admin'.$empresa->id.'@ejemplo.com',
            'password' => Hash::make('password'),
            'activo' => true,
        ]);
    }

    private function generarExcelDePrueba(): UploadedFile
    {
        return $this->generarExcelConFilas(
            ['Comprobante', 'Cliente', 'CUIT/DNI', 'Fecha', 'Producto', 'Codigo', 'Cantidad', 'Precio', 'Saldo'],
            [
                // Venta A (ref F001): cliente con CUIT ya existente, 2 líneas (una matchea producto, otra no), fiado parcial.
                ['F001', 'Juan Perez', '20111111112', '01/03/2025', 'Tornillo 1/4', 'TOR01', 10, 50, 300],
                ['F001', 'Juan Perez', '20111111112', '01/03/2025', 'Clavo caja x100', '', 2, 100, 300],
                // Venta B (ref F002): CUIT nuevo (crea cliente), sin fiado (ya cobrada, solo historial).
                ['F002', 'Maria Gomez', '20333333334', '02/03/2025', 'Pintura latex', 'PIN01', 1, 1000, ''],
                // Venta C (sin referencia, agrupa por nombre+fecha): sin CUIT, nombre coincide exacto con cliente existente.
                ['', 'Carlos Ruiz', '', '03/03/2025', 'Destornillador', '', 3, 150, 450],
                // Venta D (sin referencia): sin CUIT, sin ninguna coincidencia -> crea cliente nuevo.
                ['', 'Cliente Desconocido XYZ', '', '04/03/2025', 'Pala', '', 1, 2000, ''],
            ],
        );
    }

    private function generarExcelConFilas(array $encabezados, array $filas): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $hoja = $spreadsheet->getActiveSheet();

        $hoja->fromArray($encabezados, null, 'A1');
        $hoja->fromArray($filas, null, 'A2');

        $this->rutaExcelTemporal = tempnam(sys_get_temp_dir(), 'ventas_test_').'.xlsx';
        (new Xlsx($spreadsheet))->save($this->rutaExcelTemporal);

        return new UploadedFile(
            $this->rutaExcelTemporal,
            'ventas_prueba.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    public function test_flujo_completo_de_importacion_resuelve_los_cuatro_casos_de_cliente(): void
    {
        $empresa = $this->crearEmpresa(controlaStock: true);
        $admin = $this->crearAdmin($empresa);

        $juan = Cliente::create(['empresa_id' => $empresa->id, 'nombre' => 'Juan Perez', 'cuit' => '20111111112', 'activo' => true]);
        $carlos = Cliente::create(['empresa_id' => $empresa->id, 'nombre' => 'Carlos Ruiz', 'cuit' => null, 'activo' => true]);

        $tornillo = Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Tornillo 1/4', 'codigo' => 'TOR01', 'precio' => 60, 'stock' => 5, 'activo' => true]);
        Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Pintura latex', 'codigo' => 'PIN01', 'precio' => 1200, 'stock' => 3, 'activo' => true]);

        // Venta real previa (no importada) para confirmar que el correlativo de numero_venta sigue sin chocar.
        $ventaPrevia = Pedido::create([
            'empresa_id' => $empresa->id,
            'vendedor_id' => $admin->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'estado' => Pedido::ESTADO_COBRADO,
            'total' => 100,
            'total_cobrado' => 100,
            'forma_pago' => 'efectivo',
            'tipo_comprobante' => 'remito',
            'cobrado_por' => $admin->id,
            'numero_venta' => 1,
            'cobrado_at' => now(),
            'importado' => false,
        ]);
        $empresa->update(['ultimo_numero_venta' => 1]);

        $archivo = $this->generarExcelDePrueba();

        $this->actingAs($admin)->get(route('ventas.importar.subir'))->assertOk();

        $respuestaPrevia = $this->actingAs($admin)->post(route('ventas.importar.previsualizar'), ['archivo' => $archivo]);
        $respuestaPrevia->assertOk()->assertViewIs('ventas.importar.confirmar');

        $token = $respuestaPrevia->viewData('token');
        $sugerencias = $respuestaPrevia->viewData('sugerencias');

        // El mapeo automático por sinónimos tiene que reconocer las 9 columnas solo.
        $this->assertCount(9, array_filter($sugerencias));

        $respuestaConfirmar = $this->actingAs($admin)->post(route('ventas.importar.confirmar'), [
            'token' => $token,
            'mapeo' => $sugerencias,
        ]);
        $respuestaConfirmar->assertOk()->assertViewIs('ventas.importar.revisar-clientes');

        $pendientes = $respuestaConfirmar->viewData('pendientes');
        $this->assertCount(2, $pendientes);

        $indices = array_keys($pendientes);
        $indiceCarlos = null;
        $indiceDesconocido = null;

        foreach ($pendientes as $indice => $venta) {
            if ($venta['cliente_nombre_excel'] === 'Carlos Ruiz') {
                $indiceCarlos = $indice;
            } else {
                $indiceDesconocido = $indice;
            }
        }

        $this->assertSame($carlos->id, $pendientes[$indiceCarlos]['resolucion']['sugerencia_cliente_id']);
        $this->assertNull($pendientes[$indiceDesconocido]['resolucion']['sugerencia_cliente_id']);

        $respuestaResolver = $this->actingAs($admin)->post(route('ventas.importar.resolverClientes'), [
            'token' => $token,
            'resolucion' => [
                $indiceCarlos => ['tipo' => 'existente', 'cliente_id' => $carlos->id],
                $indiceDesconocido => ['tipo' => 'nuevo', 'nombre_nuevo' => 'Cliente Desconocido XYZ', 'cuit_nuevo' => null],
            ],
        ]);
        $respuestaResolver->assertOk()->assertViewIs('ventas.importar.confirmar-final');
        $this->assertSame(4, $respuestaResolver->viewData('totalVentas'));
        $this->assertSame(2, $respuestaResolver->viewData('clientesNuevos'));
        $this->assertEqualsWithDelta(4150.0, $respuestaResolver->viewData('totalGeneral'), 0.01);

        $respuestaLote = $this->actingAs($admin)->postJson(route('ventas.importar.procesarLote'), [
            'token' => $token,
            'offset' => 0,
            'importacion_id' => null,
        ]);
        $respuestaLote->assertOk()->assertJson([
            'offset_siguiente' => 4,
            'total' => 4,
            'terminado' => true,
            'creadas' => 4,
            'clientesCreados' => 2,
            'errores' => [],
        ]);

        $importacionId = $respuestaLote->json('importacion_id');

        // --- Verificaciones en base ---

        $this->assertSame(4, Pedido::where('empresa_id', $empresa->id)->where('importado', true)->count());

        $pedidoJuan = Pedido::where('cliente_id', $juan->id)->where('importado', true)->first();
        $this->assertNotNull($pedidoJuan);
        $this->assertSame('2025-03-01', $pedidoJuan->cobrado_at->format('Y-m-d'));
        $this->assertEqualsWithDelta(700.0, (float) $pedidoJuan->total, 0.01);
        $this->assertEqualsWithDelta(300.0, (float) $pedidoJuan->monto_fiado, 0.01);
        $this->assertSame('remito', $pedidoJuan->tipo_comprobante);
        $this->assertSame('importado', $pedidoJuan->forma_pago);
        $this->assertSame(2, $pedidoJuan->numero_venta);
        $this->assertCount(2, $pedidoJuan->items);
        $itemConProducto = $pedidoJuan->items->firstWhere('nombre_producto', 'Tornillo 1/4');
        $this->assertSame($tornillo->id, $itemConProducto->producto_id);
        $itemSinProducto = $pedidoJuan->items->firstWhere('nombre_producto', 'Clavo caja x100');
        $this->assertNull($itemSinProducto->producto_id);

        $clienteMaria = Cliente::where('empresa_id', $empresa->id)->where('cuit', '20333333334')->first();
        $this->assertNotNull($clienteMaria);
        $pedidoMaria = Pedido::where('cliente_id', $clienteMaria->id)->first();
        $this->assertEqualsWithDelta(1000.0, (float) $pedidoMaria->total, 0.01);
        $this->assertNull($pedidoMaria->monto_fiado);
        $this->assertSame(3, $pedidoMaria->numero_venta);

        $pedidoCarlos = Pedido::where('cliente_id', $carlos->id)->where('importado', true)->first();
        $this->assertNotNull($pedidoCarlos);
        $this->assertEqualsWithDelta(450.0, (float) $pedidoCarlos->total, 0.01);
        $this->assertEqualsWithDelta(450.0, (float) $pedidoCarlos->monto_fiado, 0.01);
        $this->assertSame(4, $pedidoCarlos->numero_venta);

        $clienteXyz = Cliente::where('empresa_id', $empresa->id)->where('nombre', 'Cliente Desconocido XYZ')->first();
        $this->assertNotNull($clienteXyz);
        $this->assertNull($clienteXyz->cuit);
        $pedidoXyz = Pedido::where('cliente_id', $clienteXyz->id)->first();
        $this->assertEqualsWithDelta(2000.0, (float) $pedidoXyz->total, 0.01);
        $this->assertSame(5, $pedidoXyz->numero_venta);

        $this->assertSame(5, $empresa->refresh()->ultimo_numero_venta);

        $importacion = ImportacionVenta::find($importacionId);
        $this->assertSame(4, $importacion->ventas_creadas_count);
        $this->assertSame(2, $importacion->clientes_creados_count);
        $this->assertSame(0, $importacion->errores_count);
        $this->assertEqualsWithDelta(4150.0, (float) $importacion->monto_total_importado, 0.01);
        $this->assertCount(4, $importacion->cambios);

        $this->assertEqualsWithDelta(300.0, $juan->refresh()->saldoPendiente(), 0.01);
        $this->assertEqualsWithDelta(450.0, $carlos->refresh()->saldoPendiente(), 0.01);

        // --- Una venta importada no se puede editar ni reabrir, pero sí anular ---

        $itemsValidos = ['items' => [['producto_id' => $tornillo->id, 'cantidad' => 1]]];

        $this->actingAs($admin)->get(route('ventas.edit', $pedidoJuan))->assertForbidden();
        $this->actingAs($admin)->post(route('ventas.update', $pedidoJuan), $itemsValidos)->assertForbidden();
        $this->actingAs($admin)->post(route('ventas.confirmarReapertura', $pedidoJuan), $itemsValidos)->assertForbidden();

        // La venta real previa (no importada) sigue funcionando normal.
        $this->actingAs($admin)->get(route('ventas.edit', $ventaPrevia))->assertOk();

        $this->actingAs($admin)->post(route('ventas.anularRemito', $pedidoJuan), ['motivo' => 'Prueba de anulación'])
            ->assertRedirect(route('ventas.show', $pedidoJuan));

        $pedidoJuan->refresh();
        $this->assertNotNull($pedidoJuan->anulado_at);
        // controla_stock=true: anular una venta importada devuelve stock igual que una venta real, solo para la línea que matcheó producto.
        $this->assertSame(15, $tornillo->refresh()->stock);

        // --- Deshacer la importación borra las ventas pero no los clientes creados ---

        $this->actingAs($admin)->post(route('ventas.importaciones.deshacer', $importacion))
            ->assertRedirect(route('ventas.importaciones.index'));

        $this->assertNull(Pedido::find($pedidoJuan->id));
        $this->assertNull(Pedido::find($pedidoMaria->id));
        $this->assertNull(Pedido::find($pedidoCarlos->id));
        $this->assertNull(Pedido::find($pedidoXyz->id));
        $this->assertNotNull(Cliente::find($clienteMaria->id));
        $this->assertNotNull(Cliente::find($clienteXyz->id));
        $this->assertNotNull(Cliente::find($juan->id));
        $this->assertNotNull(Cliente::find($carlos->id));
        $this->assertTrue($importacion->refresh()->fueRevertida());

        $this->actingAs($admin)->post(route('ventas.importaciones.deshacer', $importacion))
            ->assertRedirect()
            ->assertSessionHasErrors('importacion');
    }

    public function test_sin_token_valido_pide_volver_a_subir_el_archivo(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);

        $this->actingAs($admin)->post(route('ventas.importar.confirmar'), [
            'token' => 'token-inexistente',
            'mapeo' => [0 => 'fecha', 1 => 'producto_nombre', 2 => 'cantidad', 3 => 'precio_unitario', 4 => 'cliente_nombre'],
        ])->assertStatus(302)->assertSessionHasErrors('token');
    }

    public function test_un_cajero_no_puede_acceder_a_la_importacion(): void
    {
        $empresa = $this->crearEmpresa();
        $cajero = User::create([
            'empresa_id' => $empresa->id,
            'role' => 'cajero',
            'name' => 'Cajero de prueba',
            'email' => 'cajero@ejemplo.com',
            'password' => Hash::make('password'),
            'activo' => true,
        ]);

        $this->actingAs($cajero)->get(route('ventas.importar.subir'))->assertForbidden();
    }

    public function test_matchea_por_telefono_con_cualquier_formato_y_detecta_conflicto_con_cuit(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);

        $pedro = Cliente::create(['empresa_id' => $empresa->id, 'nombre' => 'Pedro Lopez', 'telefono' => '011 15-4444-5555', 'activo' => true]);
        $ana = Cliente::create(['empresa_id' => $empresa->id, 'nombre' => 'Ana Torres', 'cuit' => '20555555553', 'activo' => true]);
        $rosa = Cliente::create(['empresa_id' => $empresa->id, 'nombre' => 'Rosa Diaz', 'cuit' => '20666666664', 'telefono' => '+54 9 11 7777-8888', 'activo' => true]);

        $archivo = $this->generarExcelConFilas(
            ['Comprobante', 'Cliente', 'CUIT/DNI', 'Telefono', 'Fecha', 'Producto', 'Cantidad', 'Precio', 'Saldo'],
            [
                // Venta E: sin CUIT, teléfono con otro formato (+54 9 11 en vez de 011 15) -> matchea a Pedro por teléfono.
                ['E1', 'Pedro Lopez', '', '+54 9 11 4444-5555', '10/03/2025', 'Pala', 1, 500, ''],
                // Venta F: CUIT con guiones -> matchea a Ana (guardado sin guiones).
                ['E2', 'Ana Torres', '20-55555555-3', '', '11/03/2025', 'Rastrillo', 1, 300, ''],
                // Venta G: CUIT nuevo (no existe) pero el teléfono coincide con Rosa (otro cliente) -> conflicto, pendiente.
                ['E3', 'Conflictivo', '20999999995', '011 15-7777-8888', '12/03/2025', 'Pico', 1, 400, ''],
                // Venta H: sin CUIT, teléfono que no coincide con nadie -> crea cliente nuevo.
                ['E4', 'Nuevo Por Telefono', '', '011 15-1111-2222', '13/03/2025', 'Pala', 1, 600, ''],
            ],
        );

        $respuestaPrevia = $this->actingAs($admin)->post(route('ventas.importar.previsualizar'), ['archivo' => $archivo]);
        $token = $respuestaPrevia->viewData('token');
        $sugerencias = $respuestaPrevia->viewData('sugerencias');
        $this->assertCount(9, array_filter($sugerencias));

        $respuestaConfirmar = $this->actingAs($admin)->post(route('ventas.importar.confirmar'), [
            'token' => $token,
            'mapeo' => $sugerencias,
        ]);
        $respuestaConfirmar->assertOk()->assertViewIs('ventas.importar.revisar-clientes');

        $pendientes = $respuestaConfirmar->viewData('pendientes');
        $this->assertCount(1, $pendientes);
        $indiceConflicto = array_key_first($pendientes);
        $this->assertSame('conflicto_cuit_telefono', $pendientes[$indiceConflicto]['resolucion']['motivo']);
        $this->assertNull($pendientes[$indiceConflicto]['resolucion']['sugerencia_cliente_id']);

        $respuestaResolver = $this->actingAs($admin)->post(route('ventas.importar.resolverClientes'), [
            'token' => $token,
            'resolucion' => [
                $indiceConflicto => ['tipo' => 'existente', 'cliente_id' => $rosa->id],
            ],
        ]);
        $respuestaResolver->assertOk()->assertViewIs('ventas.importar.confirmar-final');
        $this->assertSame(4, $respuestaResolver->viewData('totalVentas'));
        $this->assertSame(1, $respuestaResolver->viewData('clientesNuevos'));

        $respuestaLote = $this->actingAs($admin)->postJson(route('ventas.importar.procesarLote'), [
            'token' => $token,
            'offset' => 0,
            'importacion_id' => null,
        ]);
        $respuestaLote->assertOk()->assertJson(['creadas' => 4, 'clientesCreados' => 1, 'errores' => []]);

        $this->assertNotNull(Pedido::where('cliente_id', $pedro->id)->first());
        $this->assertNotNull(Pedido::where('cliente_id', $ana->id)->first());
        $this->assertNotNull(Pedido::where('cliente_id', $rosa->id)->first());

        $clienteNuevo = Cliente::where('empresa_id', $empresa->id)->where('nombre', 'Nuevo Por Telefono')->first();
        $this->assertNotNull($clienteNuevo);
        $this->assertNull($clienteNuevo->cuit);
        $this->assertSame('011 15-1111-2222', $clienteNuevo->telefono);
    }
}

// Correr este archivo puntual (phpunit.xml fuerza sqlite, que no sirve para
// ningún test Feature de este proyecto — ver la clase arriba):
//
// DB_CONNECTION=mysql DB_DATABASE=sistema_ventas_multiempresa DB_HOST=127.0.0.1 DB_PORT=3306 DB_USERNAME=root DB_PASSWORD= php artisan test tests/Feature/ImportarVentasTest.php
