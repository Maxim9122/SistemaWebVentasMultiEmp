<?php

namespace Tests\Feature;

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
 * automático — mismo motivo que los demás tests de este proyecto.
 *
 * DB_CONNECTION=mysql DB_DATABASE=sistema_ventas_multiempresa DB_HOST=127.0.0.1 DB_PORT=3306 DB_USERNAME=root DB_PASSWORD= php artisan test tests/Feature/AgregarItemsEnLoteCarritoTest.php
 */
class AgregarItemsEnLoteCarritoTest extends TestCase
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

    private function crearUsuario(Empresa $empresa, string $role = 'admin'): User
    {
        return User::create([
            'empresa_id' => $empresa->id,
            'role' => $role,
            'name' => 'Usuario de prueba',
            'email' => 'usuario'.$empresa->id.random_int(1000, 9999).'@ejemplo.com',
            'password' => Hash::make('password'),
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

    public function test_agrega_varios_items_mezclando_normales_y_por_peso_en_una_transaccion(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearUsuario($empresa);
        $carrito = $this->crearCarrito($empresa, $admin);

        $fideos = Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Fideos', 'precio' => 800, 'stock' => 10, 'activo' => true]);
        $osobuco = Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Osobuco', 'precio' => 4500, 'unidad' => 'Kg', 'stock' => 0, 'activo' => true]);

        $this->actingAs($admin)->post(route('carritos.items.storeLote', $carrito), [
            'items' => [
                ['producto_id' => $fideos->id, 'cantidad' => 3],
                ['producto_id' => $osobuco->id, 'precio_unitario' => 9000, 'peso_kg' => 2],
            ],
        ])->assertRedirect(route('carritos.show', $carrito));

        $itemFideos = PedidoItem::where('pedido_id', $carrito->id)->where('producto_id', $fideos->id)->first();
        $itemOsobuco = PedidoItem::where('pedido_id', $carrito->id)->where('producto_id', $osobuco->id)->first();

        $this->assertNotNull($itemFideos);
        $this->assertSame(3, $itemFideos->cantidad);
        $this->assertNull($itemFideos->peso_kg);

        $this->assertNotNull($itemOsobuco);
        $this->assertSame(1, $itemOsobuco->cantidad);
        $this->assertEqualsWithDelta(2.0, (float) $itemOsobuco->peso_kg, 0.001);
        $this->assertEqualsWithDelta(9000.0, (float) $itemOsobuco->precio_unitario, 0.01);

        $this->assertEqualsWithDelta(3 * 800 + 9000, (float) $carrito->refresh()->total, 0.01);
    }

    public function test_un_producto_normal_que_ya_estaba_en_el_carrito_se_fusiona_sumando_cantidad(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearUsuario($empresa);
        $carrito = $this->crearCarrito($empresa, $admin);
        $fideos = Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Fideos', 'precio' => 800, 'stock' => 10, 'activo' => true]);

        PedidoItem::create([
            'pedido_id' => $carrito->id,
            'producto_id' => $fideos->id,
            'nombre_producto' => $fideos->nombre,
            'cantidad' => 2,
            'precio_original' => $fideos->precio,
            'precio_unitario' => $fideos->precio,
            'precio_manual' => false,
            'subtotal' => 1600,
        ]);

        $this->actingAs($admin)->post(route('carritos.items.storeLote', $carrito), [
            'items' => [
                ['producto_id' => $fideos->id, 'cantidad' => 3],
            ],
        ])->assertRedirect();

        $this->assertSame(1, PedidoItem::where('pedido_id', $carrito->id)->count());
        $this->assertSame(5, PedidoItem::where('pedido_id', $carrito->id)->first()->cantidad);
    }

    public function test_un_producto_por_peso_se_fusiona_sumando_kilos_y_precio_si_ya_habia_una_linea(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearUsuario($empresa);
        $carrito = $this->crearCarrito($empresa, $admin);
        $osobuco = Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Osobuco', 'precio' => 4500, 'unidad' => 'Kg', 'stock' => 0, 'activo' => true]);

        PedidoItem::create([
            'pedido_id' => $carrito->id,
            'producto_id' => $osobuco->id,
            'nombre_producto' => $osobuco->nombre,
            'cantidad' => 1,
            'peso_kg' => 1.0,
            'precio_original' => $osobuco->precio,
            'precio_unitario' => 4500,
            'precio_manual' => true,
            'subtotal' => 4500,
        ]);

        $this->actingAs($admin)->post(route('carritos.items.storeLote', $carrito), [
            'items' => [
                ['producto_id' => $osobuco->id, 'precio_unitario' => 9000, 'peso_kg' => 2],
            ],
        ])->assertRedirect();

        $this->assertSame(1, PedidoItem::where('pedido_id', $carrito->id)->where('producto_id', $osobuco->id)->count());

        $item = PedidoItem::where('pedido_id', $carrito->id)->where('producto_id', $osobuco->id)->first();
        $this->assertEqualsWithDelta(3.0, (float) $item->peso_kg, 0.001);
        $this->assertEqualsWithDelta(13500.0, (float) $item->precio_unitario, 0.01);
        $this->assertEqualsWithDelta(13500.0, (float) $item->subtotal, 0.01);
        $this->assertTrue((bool) $item->precio_manual);
    }

    public function test_item_por_peso_sin_precio_unitario_falla_validacion_sin_crear_nada(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearUsuario($empresa);
        $carrito = $this->crearCarrito($empresa, $admin);
        $osobuco = Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Osobuco', 'precio' => 4500, 'unidad' => 'Kg', 'stock' => 0, 'activo' => true]);

        $this->actingAs($admin)->post(route('carritos.items.storeLote', $carrito), [
            'items' => [
                ['producto_id' => $osobuco->id, 'peso_kg' => 2],
            ],
        ])->assertSessionHasErrors('items.0.precio_unitario');

        $this->assertSame(0, PedidoItem::where('pedido_id', $carrito->id)->count());
    }

    public function test_un_usuario_sin_permiso_de_precio_manual_no_puede_mandar_precio_especial(): void
    {
        $empresa = $this->crearEmpresa();
        $vendedor = $this->crearUsuario($empresa, 'vendedor');
        $carrito = $this->crearCarrito($empresa, $vendedor);
        $fideos = Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Fideos', 'precio' => 800, 'stock' => 10, 'activo' => true]);

        $this->actingAs($vendedor)->post(route('carritos.items.storeLote', $carrito), [
            'items' => [
                ['producto_id' => $fideos->id, 'cantidad' => 1, 'precio_unitario' => 1],
            ],
        ])->assertRedirect();

        $item = PedidoItem::where('pedido_id', $carrito->id)->first();
        $this->assertFalse((bool) $item->precio_manual);
        $this->assertEqualsWithDelta(800.0, (float) $item->precio_unitario, 0.01);
    }

    public function test_carrito_no_vigente_redirige_en_vez_de_agregar(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearUsuario($empresa);
        $carrito = $this->crearCarrito($empresa, $admin);
        $carrito->update(['estado' => Pedido::ESTADO_CANCELADO]);
        $fideos = Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Fideos', 'precio' => 800, 'stock' => 10, 'activo' => true]);

        $this->actingAs($admin)->post(route('carritos.items.storeLote', $carrito), [
            'items' => [
                ['producto_id' => $fideos->id, 'cantidad' => 1],
            ],
        ])->assertRedirect(route('carritos.index'));

        $this->assertSame(0, PedidoItem::where('pedido_id', $carrito->id)->count());
    }
}
