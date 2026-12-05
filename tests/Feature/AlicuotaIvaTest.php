<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\CredencialFacturacion;
use App\Models\Empresa;
use App\Models\Factura;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Producto;
use App\Models\User;
use App\Services\Facturacion\ComprobantePdfService;
use App\Services\Facturacion\EmisionComprobanteService;
use App\Services\ProcesadorDeCobro;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * DatabaseTransactions contra la base de desarrollo local real, con rollback
 * automático — mismo motivo que los demás tests de este proyecto.
 *
 * DB_CONNECTION=mysql DB_DATABASE=sistema_ventas_multiempresa DB_HOST=127.0.0.1 DB_PORT=3306 DB_USERNAME=root DB_PASSWORD= php artisan test tests/Feature/AlicuotaIvaTest.php
 */
class AlicuotaIvaTest extends TestCase
{
    use DatabaseTransactions;

    private function crearEmpresa(array $overrides = []): Empresa
    {
        return Empresa::create([
            'razon_social' => 'Empresa de prueba',
            'cuit' => '20111111112',
            'email_contacto' => 'contacto@ejemplo.com',
            'estado' => 'activa',
            'condicion_fiscal' => Empresa::CONDICION_RESPONSABLE_INSCRIPTO,
            'factura_habilitada' => true,
            'controla_stock' => false,
            ...$overrides,
        ]);
    }

    private function crearUsuario(Empresa $empresa, string $role = 'admin'): User
    {
        return User::create([
            'empresa_id' => $empresa->id,
            'role' => $role,
            'name' => 'Usuario de prueba',
            'email' => $role.$empresa->id.random_int(1000, 9999).'@ejemplo.com',
            'password' => Hash::make('password'),
            'activo' => true,
        ]);
    }

    private function crearProducto(Empresa $empresa, float $precio = 1000): Producto
    {
        return Producto::create([
            'empresa_id' => $empresa->id,
            'nombre' => 'Producto de prueba',
            'precio' => $precio,
            'stock' => 0,
            'activo' => true,
        ]);
    }

    private function crearCarritoConItem(Empresa $empresa, User $vendedor, Producto $producto): Pedido
    {
        $pedido = Pedido::create([
            'empresa_id' => $empresa->id,
            'vendedor_id' => $vendedor->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'estado' => Pedido::ESTADO_EN_CAJA,
            'total' => $producto->precio,
        ]);

        PedidoItem::create([
            'pedido_id' => $pedido->id,
            'producto_id' => $producto->id,
            'nombre_producto' => $producto->nombre,
            'cantidad' => 1,
            'precio_original' => $producto->precio,
            'precio_unitario' => $producto->precio,
            'precio_manual' => false,
            'subtotal' => $producto->precio,
        ]);

        return $pedido;
    }

    private function abrirCaja(Empresa $empresa, User $usuario): void
    {
        Caja::create(['empresa_id' => $empresa->id, 'user_id' => $usuario->id, 'abierta_at' => now(), 'monto_apertura' => 0]);
    }

    // --- Default y permisos al cobrar ---

    public function test_sin_configurar_nada_la_factura_sale_al_21_por_ciento_por_defecto(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearUsuario($empresa);
        $producto = $this->crearProducto($empresa);
        $pedido = $this->crearCarritoConItem($empresa, $admin, $producto);
        $this->abrirCaja($empresa, $admin);

        $this->actingAs($admin)->post(route('caja.cobrar', $pedido), [
            'monto_efectivo' => $producto->precio,
            'tipo_comprobante' => 'factura',
            'tipo_factura' => 'B',
        ])->assertRedirect();

        $factura = $pedido->refresh()->factura;
        $this->assertNotNull($factura);
        $this->assertEqualsWithDelta(21.0, (float) $factura->alicuota_iva, 0.001);
    }

    public function test_admin_puede_elegir_10_5_aunque_el_flag_de_empresa_este_apagado(): void
    {
        $empresa = $this->crearEmpresa(['permite_cajero_elegir_alicuota' => false]);
        $admin = $this->crearUsuario($empresa);
        $producto = $this->crearProducto($empresa);
        $pedido = $this->crearCarritoConItem($empresa, $admin, $producto);
        $this->abrirCaja($empresa, $admin);

        $this->actingAs($admin)->post(route('caja.cobrar', $pedido), [
            'monto_efectivo' => $producto->precio,
            'tipo_comprobante' => 'factura',
            'tipo_factura' => 'B',
            'alicuota_iva' => '10.5',
        ])->assertRedirect();

        $factura = $pedido->refresh()->factura;
        $this->assertEqualsWithDelta(10.5, (float) $factura->alicuota_iva, 0.001);
    }

    public function test_cajero_sin_permiso_no_puede_cambiar_la_alicuota_aunque_la_mande_en_el_post(): void
    {
        $empresa = $this->crearEmpresa(['permite_cajero_elegir_alicuota' => false, 'alicuota_iva_defecto' => 21.00]);
        $cajero = $this->crearUsuario($empresa, 'cajero');
        $producto = $this->crearProducto($empresa);
        $pedido = $this->crearCarritoConItem($empresa, $cajero, $producto);
        $this->abrirCaja($empresa, $cajero);

        $this->actingAs($cajero)->post(route('caja.cobrar', $pedido), [
            'monto_efectivo' => $producto->precio,
            'tipo_comprobante' => 'factura',
            'tipo_factura' => 'B',
            'alicuota_iva' => '10.5',
        ])->assertRedirect();

        $factura = $pedido->refresh()->factura;
        $this->assertEqualsWithDelta(21.0, (float) $factura->alicuota_iva, 0.001);
    }

    public function test_cajero_con_permiso_si_puede_cambiar_la_alicuota(): void
    {
        $empresa = $this->crearEmpresa(['permite_cajero_elegir_alicuota' => true]);
        $cajero = $this->crearUsuario($empresa, 'cajero');
        $producto = $this->crearProducto($empresa);
        $pedido = $this->crearCarritoConItem($empresa, $cajero, $producto);
        $this->abrirCaja($empresa, $cajero);

        $this->actingAs($cajero)->post(route('caja.cobrar', $pedido), [
            'monto_efectivo' => $producto->precio,
            'tipo_comprobante' => 'factura',
            'tipo_factura' => 'B',
            'alicuota_iva' => '10.5',
        ])->assertRedirect();

        $factura = $pedido->refresh()->factura;
        $this->assertEqualsWithDelta(10.5, (float) $factura->alicuota_iva, 0.001);
    }

    public function test_factura_c_monotributo_no_discrimina_iva_sin_importar_el_default(): void
    {
        $empresa = $this->crearEmpresa([
            'condicion_fiscal' => Empresa::CONDICION_MONOTRIBUTISTA,
            'alicuota_iva_defecto' => 10.50,
        ]);
        $admin = $this->crearUsuario($empresa);
        $producto = $this->crearProducto($empresa);
        $pedido = $this->crearCarritoConItem($empresa, $admin, $producto);
        $this->abrirCaja($empresa, $admin);

        $this->actingAs($admin)->post(route('caja.cobrar', $pedido), [
            'monto_efectivo' => $producto->precio,
            'tipo_comprobante' => 'factura',
            'tipo_factura' => 'C',
        ])->assertRedirect();

        $factura = $pedido->refresh()->factura;
        $this->assertNull($factura->alicuota_iva);
    }

    // --- Emisión a ARCA (Id correcto según alícuota) ---

    private function crearFacturaConCredencial(Empresa $empresa, float $alicuota): array
    {
        config(['services.facturacion.url' => 'https://facturacion.test']);

        CredencialFacturacion::create([
            'empresa_id' => $empresa->id,
            'ambiente' => 'testing',
            'punto_venta' => 1,
            'api_key' => 'clave-de-prueba',
            'estado' => CredencialFacturacion::ESTADO_ACTIVA,
        ]);

        $admin = $this->crearUsuario($empresa);

        $pedido = Pedido::create([
            'empresa_id' => $empresa->id,
            'vendedor_id' => $admin->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'estado' => Pedido::ESTADO_COBRADO,
            'total' => 1210,
        ]);

        $factura = Factura::create([
            'empresa_id' => $empresa->id,
            'pedido_id' => $pedido->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'tipo_factura' => 'B',
            'alicuota_iva' => $alicuota,
        ]);

        return [$factura, $pedido];
    }

    public function test_emision_manda_el_id_afip_4_para_10_5_por_ciento(): void
    {
        $empresa = $this->crearEmpresa();
        [$factura, $pedido] = $this->crearFacturaConCredencial($empresa, 10.5);

        Http::fake(['facturacion.test/*' => Http::response(['cae' => '123', 'numero' => '00001-00000001', 'id' => 99], 200)]);

        app(EmisionComprobanteService::class)->emitir($factura, $pedido);

        Http::assertSent(fn ($request) => ($request->data()['iva_detalle'][0]['Id'] ?? null) === 4);
    }

    public function test_emision_manda_el_id_afip_5_para_21_por_ciento(): void
    {
        $empresa = $this->crearEmpresa();
        [$factura, $pedido] = $this->crearFacturaConCredencial($empresa, 21.0);

        Http::fake(['facturacion.test/*' => Http::response(['cae' => '123', 'numero' => '00001-00000001', 'id' => 99], 200)]);

        app(EmisionComprobanteService::class)->emitir($factura, $pedido);

        Http::assertSent(fn ($request) => ($request->data()['iva_detalle'][0]['Id'] ?? null) === 5);
    }

    // --- Ticket ---

    public function test_el_ticket_muestra_la_alicuota_elegida_no_siempre_21(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearUsuario($empresa);

        $pedido = Pedido::create([
            'empresa_id' => $empresa->id,
            'vendedor_id' => $admin->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'estado' => Pedido::ESTADO_COBRADO,
            'total' => 1105,
        ])->load('items', 'vendedor', 'cajero');

        $factura = Factura::create([
            'empresa_id' => $empresa->id,
            'pedido_id' => $pedido->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'tipo_factura' => 'B',
            'alicuota_iva' => 10.5,
        ]);

        $html = app(ComprobantePdfService::class)->generarFacturaHtml($factura, $pedido, modoWeb: true);

        $this->assertStringContainsString('10,5%', $html);
        $this->assertStringNotContainsString('21%', $html);
    }

    // --- Edición de venta ya facturada ---

    public function test_editar_venta_facturada_preserva_la_alicuota_de_la_factura_original(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearUsuario($empresa);
        $producto = $this->crearProducto($empresa, 1105);

        $pedido = Pedido::create([
            'empresa_id' => $empresa->id,
            'vendedor_id' => $admin->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'estado' => Pedido::ESTADO_COBRADO,
            'total' => 1105,
            'total_cobrado' => 1105,
        ]);

        PedidoItem::create([
            'pedido_id' => $pedido->id,
            'producto_id' => $producto->id,
            'nombre_producto' => $producto->nombre,
            'cantidad' => 1,
            'precio_original' => $producto->precio,
            'precio_unitario' => $producto->precio,
            'precio_manual' => false,
            'subtotal' => $producto->precio,
        ]);

        $facturaOriginal = Factura::create([
            'empresa_id' => $empresa->id,
            'pedido_id' => $pedido->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'tipo_factura' => 'B',
            'alicuota_iva' => 10.5,
            'estado' => Factura::ESTADO_APROBADA,
            'cae' => '12345678901234',
            'comprobante_externo_id' => '1',
        ]);
        $pedido->update(['factura_id' => $facturaOriginal->id]);

        $resultado = app(ProcesadorDeCobro::class)->editarVentaFacturada(
            $pedido,
            $admin,
            [['producto_id' => $producto->id, 'cantidad' => 1]],
            'Corrección de prueba',
        );

        $this->assertEqualsWithDelta(10.5, (float) $resultado['facturaNueva']->alicuota_iva, 0.001);
    }

    // --- Formulario de cobro: el value del campo oculto tiene que ser "21", no "21.00" ---

    public function test_el_campo_oculto_de_alicuota_manda_un_valor_que_matchea_la_validacion(): void
    {
        $empresa = $this->crearEmpresa(['permite_cajero_elegir_alicuota' => false]);
        $cajero = $this->crearUsuario($empresa, 'cajero_vendedor');
        $pedido = Pedido::create([
            'empresa_id' => $empresa->id,
            'vendedor_id' => $cajero->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'estado' => Pedido::ESTADO_CARRITO,
        ]);

        $html = $this->actingAs($cajero)->get(route('carritos.show', $pedido))->getContent();

        $this->assertStringContainsString('name="alicuota_iva" value="21"', $html);
        $this->assertStringNotContainsString('value="21.00"', $html);
    }

    // --- Configuración ---

    public function test_configuracion_guarda_el_default_y_el_permiso_de_cajero(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearUsuario($empresa);

        $this->actingAs($admin)->put(route('configuracion.update'), [
            'comprobante_predeterminado' => 'B',
            'formato_comprobante' => Empresa::FORMATO_COMPROBANTE_TICKET,
            'comportamiento_impresion' => Empresa::IMPRESION_PREGUNTAR,
            'ajuste_efectivo_porcentaje' => 0,
            'ajuste_tarjeta_porcentaje' => 0,
            'ajuste_transferencia_porcentaje' => 0,
            'ajuste_mercadopago_porcentaje' => 0,
            'alicuota_iva_defecto' => '10.5',
            'permite_cajero_elegir_alicuota' => '1',
        ])->assertRedirect(route('configuracion.edit'));

        $empresa->refresh();
        $this->assertEqualsWithDelta(10.5, (float) $empresa->alicuota_iva_defecto, 0.001);
        $this->assertTrue($empresa->permite_cajero_elegir_alicuota);
    }
}
