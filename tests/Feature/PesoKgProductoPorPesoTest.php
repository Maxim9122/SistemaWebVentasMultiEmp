<?php

namespace Tests\Feature;

use App\Models\Caja;
use App\Models\Empresa;
use App\Models\Pedido;
use App\Models\PedidoItem;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * DatabaseTransactions contra la base de desarrollo local real, con rollback
 * automático — mismo motivo que los demás tests de este proyecto
 * (RefreshDatabase/sqlite está roto por una migración vieja no portable,
 * preexistente).
 *
 * DB_CONNECTION=mysql DB_DATABASE=sistema_ventas_multiempresa DB_HOST=127.0.0.1 DB_PORT=3306 DB_USERNAME=root DB_PASSWORD= php artisan test tests/Feature/PesoKgProductoPorPesoTest.php
 */
class PesoKgProductoPorPesoTest extends TestCase
{
    use DatabaseTransactions;

    private function crearEmpresa(array $overrides = []): Empresa
    {
        return Empresa::create([
            'razon_social' => 'Empresa de prueba',
            'cuit' => '20111111112',
            'email_contacto' => 'contacto@ejemplo.com',
            'estado' => 'activa',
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

    private function crearProductoPorPeso(Empresa $empresa, float $precio = 4500, ?string $codigo = null): Producto
    {
        return Producto::create([
            'empresa_id' => $empresa->id,
            'nombre' => 'Osobuco',
            'codigo' => $codigo,
            'precio' => $precio,
            'stock' => 0,
            'unidad' => 'Kg',
            'activo' => true,
        ]);
    }

    private function crearCarrito(Empresa $empresa, User $vendedor): Pedido
    {
        return Pedido::create([
            'empresa_id' => $empresa->id,
            'vendedor_id' => $vendedor->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'estado' => Pedido::ESTADO_CARRITO,
        ]);
    }

    // --- Alta manual (carrito) ---

    public function test_agregar_item_manual_por_peso_informando_kilos_los_guarda(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $producto = $this->crearProductoPorPeso($empresa);
        $carrito = $this->crearCarrito($empresa, $admin);

        $this->actingAs($admin)->post(route('carritos.items.store', $carrito), [
            'producto_id' => $producto->id,
            'cantidad' => 1,
            'precio_unitario' => 9000,
            'peso_kg' => 2,
        ])->assertRedirect();

        $item = PedidoItem::where('pedido_id', $carrito->id)->first();
        $this->assertNotNull($item);
        $this->assertSame(1, $item->cantidad);
        $this->assertEqualsWithDelta(2.0, (float) $item->peso_kg, 0.001);
        $this->assertEqualsWithDelta(9000.0, (float) $item->precio_unitario, 0.01);
    }

    public function test_agregar_item_manual_por_peso_sin_informar_kilos_queda_null(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $producto = $this->crearProductoPorPeso($empresa);
        $carrito = $this->crearCarrito($empresa, $admin);

        $this->actingAs($admin)->post(route('carritos.items.store', $carrito), [
            'producto_id' => $producto->id,
            'cantidad' => 1,
            'precio_unitario' => 9000,
        ])->assertRedirect();

        $item = PedidoItem::where('pedido_id', $carrito->id)->first();
        $this->assertNotNull($item);
        $this->assertNull($item->peso_kg);
    }

    public function test_actualizar_item_por_peso_preserva_kilos_si_no_se_reenvian(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $producto = $this->crearProductoPorPeso($empresa);
        $carrito = $this->crearCarrito($empresa, $admin);

        $item = PedidoItem::create([
            'pedido_id' => $carrito->id,
            'producto_id' => $producto->id,
            'nombre_producto' => $producto->nombre,
            'cantidad' => 1,
            'peso_kg' => 2.5,
            'precio_original' => $producto->precio,
            'precio_unitario' => 11250,
            'precio_manual' => true,
            'subtotal' => 11250,
        ]);

        $this->actingAs($admin)->put(route('carritos.items.update', [$carrito, $item]), [
            'cantidad' => 1,
            'precio_unitario' => 11300,
        ])->assertRedirect();

        $this->assertEqualsWithDelta(2.5, (float) $item->refresh()->peso_kg, 0.001);
    }

    // --- Código de balanza ---

    private function configurarBalanza(Empresa $empresa, string $tipo, int $decimales): void
    {
        $empresa->update([
            'balanza_activa' => true,
            'balanza_prefijo' => '20',
            'balanza_pos_codigo' => 2,
            'balanza_largo_codigo' => 6,
            'balanza_pos_valor' => 8,
            'balanza_largo_valor' => 5,
            'balanza_decimales_valor' => $decimales,
            'balanza_tipo_valor' => $tipo,
        ]);
    }

    public function test_buscar_codigo_balanza_tipo_peso_informa_peso_kg(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $this->configurarBalanza($empresa, Empresa::BALANZA_VALOR_PESO, 3);
        $producto = $this->crearProductoPorPeso($empresa, precio: 1000, codigo: '000123');

        // prefijo "20" + código de producto "000123" + valor "02500" (2,5 kg con 3 decimales)
        $codigo = '20'.'000123'.'02500';

        $respuesta = $this->actingAs($admin)
            ->getJson(route('carritos.buscarCodigoBalanza', ['codigo' => $codigo]));

        $respuesta->assertOk();
        $datos = $respuesta->json();

        $this->assertTrue($datos['encontrado']);
        $this->assertSame($producto->id, $datos['producto_id']);
        $this->assertEqualsWithDelta(2500.0, $datos['precio'], 0.01);
        $this->assertEqualsWithDelta(2.5, $datos['peso_kg'], 0.001);
    }

    public function test_buscar_codigo_balanza_tipo_precio_no_informa_peso_kg(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $this->configurarBalanza($empresa, Empresa::BALANZA_VALOR_PRECIO, 2);
        $producto = $this->crearProductoPorPeso($empresa, precio: 1000, codigo: '000123');

        // prefijo "20" + código de producto "000123" + valor "01250" (precio total $12,50 con 2 decimales)
        $codigo = '20'.'000123'.'01250';

        $respuesta = $this->actingAs($admin)
            ->getJson(route('carritos.buscarCodigoBalanza', ['codigo' => $codigo]));

        $respuesta->assertOk();
        $datos = $respuesta->json();

        $this->assertTrue($datos['encontrado']);
        $this->assertSame($producto->id, $datos['producto_id']);
        $this->assertEqualsWithDelta(12.5, $datos['precio'], 0.01);
        $this->assertNull($datos['peso_kg']);
    }

    // --- cantidadParaMostrar() ---

    public function test_cantidad_para_mostrar_devuelve_kilos_cuando_hay_peso_real(): void
    {
        $empresa = $this->crearEmpresa();
        $producto = $this->crearProductoPorPeso($empresa);

        $item = new PedidoItem(['cantidad' => 1, 'peso_kg' => 2.5]);
        $item->setRelation('producto', $producto);

        $this->assertSame('2,500 kg', $item->cantidadParaMostrar());
    }

    public function test_cantidad_para_mostrar_sin_peso_usa_cantidad_normal(): void
    {
        $empresa = $this->crearEmpresa();
        $producto = Producto::create([
            'empresa_id' => $empresa->id,
            'nombre' => 'Fideos',
            'precio' => 800,
            'stock' => 10,
            'activo' => true,
        ]);

        $item = new PedidoItem(['cantidad' => 3]);
        $item->setRelation('producto', $producto);

        $this->assertSame('3', $item->cantidadParaMostrar());
    }

    // --- Mostrar en detalle de venta y reporte (vía cobro real) ---

    private function cobrarPedidoPorPeso(Empresa $empresa, User $admin, Producto $producto, float $pesoKg, float $precioTotal): Pedido
    {
        Caja::create(['empresa_id' => $empresa->id, 'user_id' => $admin->id, 'abierta_at' => now(), 'monto_apertura' => 0]);

        $pedido = Pedido::create([
            'empresa_id' => $empresa->id,
            'vendedor_id' => $admin->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'estado' => Pedido::ESTADO_EN_CAJA,
            'total' => $precioTotal,
        ]);

        PedidoItem::create([
            'pedido_id' => $pedido->id,
            'producto_id' => $producto->id,
            'nombre_producto' => $producto->nombre,
            'cantidad' => 1,
            'peso_kg' => $pesoKg,
            'precio_original' => $producto->precio,
            'precio_unitario' => $precioTotal,
            'precio_manual' => true,
            'subtotal' => $precioTotal,
        ]);

        $this->actingAs($admin)->post(route('caja.cobrar', $pedido), [
            'monto_efectivo' => $precioTotal,
            'tipo_comprobante' => 'remito',
        ])->assertRedirect();

        return $pedido->refresh();
    }

    public function test_detalle_de_venta_muestra_los_kilos_reales_no_uno(): void
    {
        $empresa = $this->crearEmpresa(['controla_stock' => false]);
        $admin = $this->crearAdmin($empresa);
        $producto = $this->crearProductoPorPeso($empresa);

        $pedido = $this->cobrarPedidoPorPeso($empresa, $admin, $producto, 2.5, 11250);

        $this->actingAs($admin)->get(route('ventas.show', $pedido))
            ->assertOk()
            ->assertSee('2,500 kg', false);
    }

    public function test_reporte_de_producto_suma_kilos_reales_para_un_producto_por_peso(): void
    {
        $empresa = $this->crearEmpresa(['controla_stock' => false]);
        $admin = $this->crearAdmin($empresa);
        $producto = $this->crearProductoPorPeso($empresa);

        $this->cobrarPedidoPorPeso($empresa, $admin, $producto, 2.5, 11250);

        $respuesta = $this->actingAs($admin)->get(route('ventas.reporteProducto', ['producto_id' => $producto->id]));

        $respuesta->assertOk();
        $respuesta->assertSee('2,500 kg', false);
    }

    // --- Preservarlo al editar un pedido en caja (ProcesadorDeCobro::resolverItems) ---

    public function test_editar_pedido_en_caja_sin_tocar_la_linea_por_peso_preserva_el_peso_kg(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $producto = $this->crearProductoPorPeso($empresa);

        $pedido = Pedido::create([
            'empresa_id' => $empresa->id,
            'vendedor_id' => $admin->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'estado' => Pedido::ESTADO_EN_CAJA,
            'total' => 11250,
        ]);

        PedidoItem::create([
            'pedido_id' => $pedido->id,
            'producto_id' => $producto->id,
            'nombre_producto' => $producto->nombre,
            'cantidad' => 1,
            'peso_kg' => 2.5,
            'precio_original' => $producto->precio,
            'precio_unitario' => 11250,
            'precio_manual' => true,
            'subtotal' => 11250,
        ]);

        // Misma producto_id + cantidad que ya tenía (la clave que usa
        // resolverItems() para "heredar" la línea anterior) — no se manda
        // precio_unitario a propósito, para forzar que también se herede.
        $this->actingAs($admin)->post(route('caja.actualizarItems', $pedido), [
            'items' => [
                ['producto_id' => $producto->id, 'cantidad' => 1],
            ],
        ])->assertRedirect();

        $itemActualizado = $pedido->items()->first();
        $this->assertEqualsWithDelta(2.5, (float) $itemActualizado->peso_kg, 0.001);
        $this->assertEqualsWithDelta(11250.0, (float) $itemActualizado->precio_unitario, 0.01);
    }
}
