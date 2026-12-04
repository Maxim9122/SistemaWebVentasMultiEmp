<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Corre con DatabaseTransactions contra la base de desarrollo local real,
 * con rollback automático al final de cada test (mismo motivo que
 * ImportarVentasTest: RefreshDatabase/sqlite está roto para todo el
 * proyecto por una migración vieja no portable, preexistente). Forzar
 * DB_CONNECTION=mysql como variable de entorno del proceso:
 *
 * DB_CONNECTION=mysql DB_DATABASE=sistema_ventas_multiempresa DB_HOST=127.0.0.1 DB_PORT=3306 DB_USERNAME=root DB_PASSWORD= php artisan test tests/Feature/DetalleProductoYClienteSimpleTest.php
 */
class DetalleProductoYClienteSimpleTest extends TestCase
{
    use DatabaseTransactions;

    private function crearEmpresa(array $overrides = []): Empresa
    {
        return Empresa::create([
            'razon_social' => 'Empresa de prueba',
            'cuit' => '20111111112',
            'email_contacto' => 'contacto@ejemplo.com',
            'estado' => 'activa',
            'permite_fiado' => true,
            ...$overrides,
        ]);
    }

    private function crearAdmin(Empresa $empresa): User
    {
        return User::create([
            'empresa_id' => $empresa->id,
            'role' => 'admin',
            'name' => 'Admin de prueba',
            'email' => 'admin'.$empresa->id.random_int(1000, 9999).'@ejemplo.com',
            'password' => Hash::make('password'),
            'activo' => true,
        ]);
    }

    private function abrirCaja(User $user): Caja
    {
        return Caja::create([
            'empresa_id' => $user->empresa_id,
            'user_id' => $user->id,
            'abierta_at' => now(),
            'monto_apertura' => 0,
        ]);
    }

    private function crearPedidoEnCaja(Empresa $empresa, User $vendedor, float $total): Pedido
    {
        $pedido = Pedido::create([
            'empresa_id' => $empresa->id,
            'vendedor_id' => $vendedor->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'estado' => Pedido::ESTADO_EN_CAJA,
            'total' => $total,
        ]);

        PedidoItem::create([
            'pedido_id' => $pedido->id,
            'producto_id' => null,
            'nombre_producto' => 'Producto de prueba',
            'cantidad' => 1,
            'precio_original' => $total,
            'precio_unitario' => $total,
            'precio_manual' => false,
            'subtotal' => $total,
        ]);

        return $pedido;
    }

    // --- Detalle de producto ---

    public function test_se_puede_crear_y_editar_un_producto_con_detalle(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);

        $this->actingAs($admin)->post(route('productos.store'), [
            'nombre' => 'Taladro percutor',
            'detalle' => 'Taladro percutor 650W, incluye maletín y 2 brocas.',
            'precio' => 25000,
            'stock' => 0,
        ])->assertRedirect();

        $producto = Producto::where('empresa_id', $empresa->id)->where('nombre', 'Taladro percutor')->first();
        $this->assertNotNull($producto);
        $this->assertSame('Taladro percutor 650W, incluye maletín y 2 brocas.', $producto->detalle);

        $this->actingAs($admin)->get(route('productos.index'))
            ->assertOk()
            ->assertSee('Taladro percutor 650W', false);

        $this->actingAs($admin)->put(route('productos.update', $producto), [
            'nombre' => $producto->nombre,
            'detalle' => 'Detalle actualizado.',
            'precio' => 25000,
            'stock' => 0,
        ])->assertRedirect();

        $this->assertSame('Detalle actualizado.', $producto->refresh()->detalle);
    }

    public function test_el_detalle_es_opcional(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);

        $this->actingAs($admin)->post(route('productos.store'), [
            'nombre' => 'Producto sin detalle',
            'precio' => 100,
            'stock' => 0,
        ])->assertRedirect();

        $producto = Producto::where('empresa_id', $empresa->id)->where('nombre', 'Producto sin detalle')->first();
        $this->assertNotNull($producto);
        $this->assertNull($producto->detalle);
    }

    // --- Cliente simple (solo nombre) al cobrar un Remito ---

    public function test_remito_con_cliente_nuevo_solo_nombre_crea_el_cliente_sin_cuit(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $this->abrirCaja($admin);
        $pedido = $this->crearPedidoEnCaja($empresa, $admin, 500);

        // El formulario de cobro ahora renderiza el bloque de cliente
        // siempre (antes se omitía del HTML si la empresa no facturaba ni
        // tenía fiado habilitado) — se confirma acá que la vista sigue
        // renderizando sin romperse y que el bloque aparece en el HTML.
        $this->actingAs($admin)->get(route('caja.show', $pedido))
            ->assertOk()
            ->assertSee('Buscar por nombre o CUIT', false);

        $this->actingAs($admin)->post(route('caja.cobrar', $pedido), [
            'monto_efectivo' => 500,
            'tipo_comprobante' => 'remito',
            'cliente_nombre' => 'Cliente Simple',
        ])->assertRedirect(route('caja.index'));

        $pedido->refresh();
        $this->assertSame(Pedido::ESTADO_COBRADO, $pedido->estado);
        $this->assertSame('Cliente Simple', $pedido->cliente_nombre);

        $cliente = Cliente::where('empresa_id', $empresa->id)->where('nombre', 'Cliente Simple')->first();
        $this->assertNotNull($cliente);
        $this->assertNull($cliente->cuit);
        $this->assertSame($cliente->id, $pedido->cliente_id);
    }

    public function test_dos_clientes_nuevos_sin_cuit_en_remitos_distintos_no_se_mezclan(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $this->abrirCaja($admin);

        $pedidoA = $this->crearPedidoEnCaja($empresa, $admin, 100);
        $this->actingAs($admin)->post(route('caja.cobrar', $pedidoA), [
            'monto_efectivo' => 100,
            'tipo_comprobante' => 'remito',
            'cliente_nombre' => 'Primer Cliente',
        ])->assertRedirect();

        $pedidoB = $this->crearPedidoEnCaja($empresa, $admin, 200);
        $this->actingAs($admin)->post(route('caja.cobrar', $pedidoB), [
            'monto_efectivo' => 200,
            'tipo_comprobante' => 'remito',
            'cliente_nombre' => 'Segundo Cliente',
        ])->assertRedirect();

        $clienteA = Cliente::where('empresa_id', $empresa->id)->where('nombre', 'Primer Cliente')->first();
        $clienteB = Cliente::where('empresa_id', $empresa->id)->where('nombre', 'Segundo Cliente')->first();

        $this->assertNotNull($clienteA);
        $this->assertNotNull($clienteB);
        $this->assertNotSame($clienteA->id, $clienteB->id);
    }

    public function test_remito_con_cliente_existente_elegido_sigue_funcionando(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $this->abrirCaja($admin);
        $cliente = Cliente::create(['empresa_id' => $empresa->id, 'nombre' => 'Cliente Ya Cargado', 'activo' => true]);
        $pedido = $this->crearPedidoEnCaja($empresa, $admin, 300);

        $this->actingAs($admin)->post(route('caja.cobrar', $pedido), [
            'monto_efectivo' => 300,
            'tipo_comprobante' => 'remito',
            'cliente_id' => $cliente->id,
        ])->assertRedirect();

        $pedido->refresh();
        $this->assertSame($cliente->id, $pedido->cliente_id);
        $this->assertSame('Cliente Ya Cargado', $pedido->cliente_nombre);
    }

    public function test_remito_sin_ningun_dato_de_cliente_sigue_cobrando_a_consumidor_final(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $this->abrirCaja($admin);
        $pedido = $this->crearPedidoEnCaja($empresa, $admin, 150);

        $this->actingAs($admin)->post(route('caja.cobrar', $pedido), [
            'monto_efectivo' => 150,
            'tipo_comprobante' => 'remito',
        ])->assertRedirect();

        $pedido->refresh();
        $this->assertNull($pedido->cliente_id);
        $this->assertSame(Pedido::CLIENTE_POR_DEFECTO, $pedido->cliente_nombre);
        $this->assertSame(Pedido::ESTADO_COBRADO, $pedido->estado);
    }

    public function test_fiado_con_cliente_nuevo_solo_nombre_ahora_alcanza(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $this->abrirCaja($admin);
        $pedido = $this->crearPedidoEnCaja($empresa, $admin, 1000);

        $this->actingAs($admin)->post(route('caja.cobrar', $pedido), [
            'monto_efectivo' => 400,
            'monto_fiado' => 600,
            'tipo_comprobante' => 'remito',
            'cliente_nombre' => 'Deudor Nuevo',
        ])->assertRedirect();

        $pedido->refresh();
        $this->assertSame(600.0, (float) $pedido->monto_fiado);

        $cliente = Cliente::where('empresa_id', $empresa->id)->where('nombre', 'Deudor Nuevo')->first();
        $this->assertNotNull($cliente);
        $this->assertEqualsWithDelta(600.0, $cliente->saldoPendiente(), 0.01);
    }

    public function test_fiado_sin_ningun_cliente_sigue_rechazado(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $this->abrirCaja($admin);
        $pedido = $this->crearPedidoEnCaja($empresa, $admin, 500);

        $this->actingAs($admin)->post(route('caja.cobrar', $pedido), [
            'monto_efectivo' => 0,
            'monto_fiado' => 500,
            'tipo_comprobante' => 'remito',
        ])->assertSessionHasErrors('cliente_nombre');

        $this->assertSame(Pedido::ESTADO_EN_CAJA, $pedido->refresh()->estado);
    }

    public function test_cerrar_carrito_directo_con_cliente_nuevo_solo_nombre_tambien_funciona(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $this->abrirCaja($admin);

        $carrito = Pedido::create([
            'empresa_id' => $empresa->id,
            'vendedor_id' => $admin->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'estado' => Pedido::ESTADO_CARRITO,
            'total' => 250,
        ]);
        PedidoItem::create([
            'pedido_id' => $carrito->id,
            'nombre_producto' => 'Producto de prueba',
            'cantidad' => 1,
            'precio_original' => 250,
            'precio_unitario' => 250,
            'precio_manual' => false,
            'subtotal' => 250,
        ]);

        $this->actingAs($admin)->post(route('carritos.cerrar', $carrito), [
            'destino' => 'inmediato',
            'monto_efectivo' => 250,
            'tipo_comprobante' => 'remito',
            'cliente_nombre' => 'Cliente Del Carrito',
        ])->assertRedirect();

        $carrito->refresh();
        $this->assertSame(Pedido::ESTADO_COBRADO, $carrito->estado);
        $this->assertSame('Cliente Del Carrito', $carrito->cliente_nombre);
        $this->assertNotNull(Cliente::where('empresa_id', $empresa->id)->where('nombre', 'Cliente Del Carrito')->first());
    }

    public function test_cobrar_presupuesto_con_cliente_nuevo_solo_nombre_tambien_funciona(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $this->abrirCaja($admin);

        $presupuesto = Pedido::create([
            'empresa_id' => $empresa->id,
            'vendedor_id' => $admin->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'estado' => Pedido::ESTADO_PRESUPUESTO,
            'numero_presupuesto' => 1,
            'total' => 400,
        ]);
        PedidoItem::create([
            'pedido_id' => $presupuesto->id,
            'nombre_producto' => 'Producto de prueba',
            'cantidad' => 1,
            'precio_original' => 400,
            'precio_unitario' => 400,
            'precio_manual' => false,
            'subtotal' => 400,
        ]);

        $this->actingAs($admin)->post(route('presupuestos.cobrar', $presupuesto), [
            'monto_efectivo' => 400,
            'tipo_comprobante' => 'remito',
            'cliente_nombre' => 'Cliente Del Presupuesto',
        ])->assertRedirect();

        $presupuesto->refresh();
        $this->assertSame(Pedido::ESTADO_COBRADO, $presupuesto->estado);
        $this->assertSame('Cliente Del Presupuesto', $presupuesto->cliente_nombre);
        $this->assertNotNull(Cliente::where('empresa_id', $empresa->id)->where('nombre', 'Cliente Del Presupuesto')->first());
    }

    public function test_las_vistas_de_carrito_y_presupuesto_tambien_renderizan_el_bloque_de_cliente(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);

        $carrito = Pedido::create([
            'empresa_id' => $empresa->id,
            'vendedor_id' => $admin->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'estado' => Pedido::ESTADO_CARRITO,
            'total' => 0,
        ]);

        $this->actingAs($admin)->get(route('carritos.show', $carrito))
            ->assertOk()
            ->assertSee('Buscar por nombre o CUIT', false);

        $presupuesto = Pedido::create([
            'empresa_id' => $empresa->id,
            'vendedor_id' => $admin->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'estado' => Pedido::ESTADO_PRESUPUESTO,
            'numero_presupuesto' => 1,
            'total' => 0,
        ]);

        $this->actingAs($admin)->get(route('presupuestos.show', $presupuesto))
            ->assertOk()
            ->assertSee('Buscar por nombre o CUIT', false);
    }

    public function test_factura_a_sigue_exigiendo_cuit_no_alcanza_solo_el_nombre(): void
    {
        $empresa = $this->crearEmpresa(['condicion_fiscal' => Empresa::CONDICION_RESPONSABLE_INSCRIPTO, 'factura_habilitada' => true]);
        $admin = $this->crearAdmin($empresa);
        $this->abrirCaja($admin);
        $pedido = $this->crearPedidoEnCaja($empresa, $admin, 500);

        $this->actingAs($admin)->post(route('caja.cobrar', $pedido), [
            'monto_efectivo' => 500,
            'tipo_comprobante' => 'factura',
            'tipo_factura' => 'A',
            'cliente_nombre' => 'Sin Cuit SA',
        ])->assertSessionHasErrors('cliente_nombre');

        $this->assertSame(Pedido::ESTADO_EN_CAJA, $pedido->refresh()->estado);
    }
}
