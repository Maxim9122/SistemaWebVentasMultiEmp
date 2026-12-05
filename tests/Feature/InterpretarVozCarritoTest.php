<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * DatabaseTransactions contra la base de desarrollo local real, con rollback
 * automático — mismo motivo que los demás tests de este proyecto.
 *
 * DB_CONNECTION=mysql DB_DATABASE=sistema_ventas_multiempresa DB_HOST=127.0.0.1 DB_PORT=3306 DB_USERNAME=root DB_PASSWORD= php artisan test tests/Feature/InterpretarVozCarritoTest.php
 */
class InterpretarVozCarritoTest extends TestCase
{
    use DatabaseTransactions;

    private function crearEmpresa(): Empresa
    {
        return Empresa::create([
            'razon_social' => 'Empresa de prueba',
            'cuit' => '20111111112',
            'email_contacto' => 'contacto@ejemplo.com',
            'estado' => 'activa',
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

    private function crearCarrito(Empresa $empresa, User $vendedor): Pedido
    {
        return Pedido::create([
            'empresa_id' => $empresa->id,
            'vendedor_id' => $vendedor->id,
            'cliente_nombre' => Pedido::CLIENTE_POR_DEFECTO,
            'estado' => Pedido::ESTADO_CARRITO,
        ]);
    }

    private function fakearClaude(array $datos): void
    {
        config(['services.anthropic.api_key' => 'test-key']);
        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [['type' => 'text', 'text' => json_encode($datos)]],
            ], 200),
        ]);
    }

    private function datosVacios(array $overrides = []): array
    {
        return [
            'items' => [],
            'cliente_mencionado' => null,
            'forma_pago_mencionada' => null,
            'tipo_comprobante_mencionado' => null,
            'tipo_factura_mencionada' => null,
            ...$overrides,
        ];
    }

    public function test_sin_api_key_configurada_devuelve_404(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $carrito = $this->crearCarrito($empresa, $admin);
        config(['services.anthropic.api_key' => null]);

        $this->actingAs($admin)->postJson(route('carritos.interpretarVoz', $carrito), [
            'transcripcion' => 'dos kilos de osobuco',
        ])->assertNotFound();
    }

    public function test_resuelve_producto_unico_por_peso_y_cliente_unico(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $carrito = $this->crearCarrito($empresa, $admin);
        $osobuco = Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Osobuco', 'precio' => 4500, 'unidad' => 'Kg', 'stock' => 0, 'activo' => true]);
        $cliente = Cliente::create(['empresa_id' => $empresa->id, 'nombre' => 'Julia Pérez', 'activo' => true]);

        $this->fakearClaude($this->datosVacios([
            'items' => [['producto_mencionado' => 'osobuco', 'cantidad' => 2]],
            'cliente_mencionado' => 'Julia',
            'forma_pago_mencionada' => 'efectivo',
            'tipo_comprobante_mencionado' => 'factura',
            'tipo_factura_mencionada' => 'B',
        ]));

        $respuesta = $this->actingAs($admin)->postJson(route('carritos.interpretarVoz', $carrito), [
            'transcripcion' => 'dos kilos de osobuco para la cliente Julia, paga en efectivo, factura B',
        ]);

        $respuesta->assertOk();
        $datos = $respuesta->json();

        $this->assertCount(1, $datos['items']);
        $this->assertSame('resuelto', $datos['items'][0]['estado']);
        $this->assertSame($osobuco->id, $datos['items'][0]['producto']['id']);
        $this->assertTrue($datos['items'][0]['producto']['es_por_peso']);
        $this->assertEqualsWithDelta(9000.0, $datos['items'][0]['precio_sugerido'], 0.01);

        $this->assertSame('resuelto', $datos['cliente']['estado']);
        $this->assertSame($cliente->id, $datos['cliente']['cliente']['id']);

        $this->assertSame('efectivo', $datos['forma_pago']);
        $this->assertSame('factura', $datos['tipo_comprobante']);
        $this->assertSame('B', $datos['tipo_factura']);
    }

    public function test_producto_ambiguo_devuelve_candidatos(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $carrito = $this->crearCarrito($empresa, $admin);
        Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Costilla especial novillo', 'precio' => 3000, 'unidad' => 'Kg', 'stock' => 0, 'activo' => true]);
        Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Costilla especial cerdo', 'precio' => 2500, 'unidad' => 'Kg', 'stock' => 0, 'activo' => true]);

        $this->fakearClaude($this->datosVacios([
            'items' => [['producto_mencionado' => 'costilla especial', 'cantidad' => 3]],
        ]));

        $respuesta = $this->actingAs($admin)->postJson(route('carritos.interpretarVoz', $carrito), [
            'transcripcion' => 'tres kilos de costilla especial',
        ]);

        $respuesta->assertOk();
        $datos = $respuesta->json();

        $this->assertSame('ambiguo', $datos['items'][0]['estado']);
        $this->assertNull($datos['items'][0]['producto']);
        $this->assertCount(2, $datos['items'][0]['candidatos']);
    }

    public function test_producto_no_encontrado(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $carrito = $this->crearCarrito($empresa, $admin);

        $this->fakearClaude($this->datosVacios([
            'items' => [['producto_mencionado' => 'inexistente total', 'cantidad' => 1]],
        ]));

        $respuesta = $this->actingAs($admin)->postJson(route('carritos.interpretarVoz', $carrito), [
            'transcripcion' => 'un inexistente total',
        ]);

        $respuesta->assertOk();
        $datos = $respuesta->json();

        $this->assertSame('no_encontrado', $datos['items'][0]['estado']);
        $this->assertNull($datos['items'][0]['producto']);
    }

    public function test_cliente_no_mencionado_devuelve_cliente_null(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $carrito = $this->crearCarrito($empresa, $admin);

        $this->fakearClaude($this->datosVacios());

        $respuesta = $this->actingAs($admin)->postJson(route('carritos.interpretarVoz', $carrito), [
            'transcripcion' => 'nada en particular',
        ]);

        $respuesta->assertOk();
        $this->assertNull($respuesta->json('cliente'));
        $this->assertSame([], $respuesta->json('items'));
    }

    public function test_falla_de_conexion_devuelve_422(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $carrito = $this->crearCarrito($empresa, $admin);

        config(['services.anthropic.api_key' => 'test-key']);
        Http::fake(function () {
            throw new \Illuminate\Http\Client\ConnectionException('timeout');
        });

        $this->actingAs($admin)->postJson(route('carritos.interpretarVoz', $carrito), [
            'transcripcion' => 'dos kilos de osobuco',
        ])->assertStatus(422);
    }

    public function test_carrito_no_vigente_devuelve_409_json(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $carrito = $this->crearCarrito($empresa, $admin);
        $carrito->update(['estado' => Pedido::ESTADO_CANCELADO]);

        $this->fakearClaude($this->datosVacios());

        $this->actingAs($admin)->postJson(route('carritos.interpretarVoz', $carrito), [
            'transcripcion' => 'dos kilos de osobuco',
        ])->assertStatus(409);
    }

    public function test_no_autorizado_para_un_carrito_de_otro_vendedor_devuelve_404(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $otroVendedor = $this->crearAdmin($empresa);
        $carritoAjeno = $this->crearCarrito($empresa, $otroVendedor);

        $this->fakearClaude($this->datosVacios());

        $this->actingAs($admin)->postJson(route('carritos.interpretarVoz', $carritoAjeno), [
            'transcripcion' => 'dos kilos de osobuco',
        ])->assertNotFound();
    }
}
