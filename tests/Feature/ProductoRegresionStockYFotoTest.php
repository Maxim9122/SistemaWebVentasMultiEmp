<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Reproduce dos errores 500 reportados en producción el 2026-12-03 (antes
 * de estos fixes, no relacionados con los cambios de "detalle de producto" /
 * "cliente simple al cobrar" del mismo día):
 *
 * 1. Crear un producto con el campo "stock" vacío tiraba
 *    "SQLSTATE[23000]: Column 'stock' cannot be null" — GuardarProductoRequest
 *    ahora normaliza stock a 0 antes de validar.
 * 2. Entrar a "Importar por foto" y que la foto no se pudiera leer (API
 *    caída, foto ilegible, etc.) tiraba un TypeError porque
 *    ProductoImportController::extraerFoto() estaba tipado para devolver
 *    solo View, pero ese caso devuelve un redirect.
 *
 * DatabaseTransactions (no RefreshDatabase) contra la base de desarrollo
 * local real, con rollback automático — RefreshDatabase/sqlite está roto
 * para todo el proyecto por una migración vieja no portable, preexistente.
 *
 * DB_CONNECTION=mysql DB_DATABASE=sistema_ventas_multiempresa DB_HOST=127.0.0.1 DB_PORT=3306 DB_USERNAME=root DB_PASSWORD= php artisan test tests/Feature/ProductoRegresionStockYFotoTest.php
 */
class ProductoRegresionStockYFotoTest extends TestCase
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

    public function test_crear_producto_con_stock_vacio_no_rompe_y_queda_en_cero(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);

        // Mismo caso real que rompió en producción: "stock" llega como
        // cadena vacía (campo del formulario vaciado), no ausente.
        $this->actingAs($admin)->post(route('productos.store'), [
            'nombre' => 'Combo 4',
            'precio' => 55600,
            'stock' => '',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $producto = Producto::where('empresa_id', $empresa->id)->where('nombre', 'Combo 4')->first();
        $this->assertNotNull($producto);
        $this->assertSame(0, $producto->stock);
    }

    public function test_crear_producto_sin_mandar_stock_tambien_queda_en_cero(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);

        $this->actingAs($admin)->post(route('productos.store'), [
            'nombre' => 'Producto sin stock enviado',
            'precio' => 100,
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $producto = Producto::where('empresa_id', $empresa->id)->where('nombre', 'Producto sin stock enviado')->first();
        $this->assertNotNull($producto);
        $this->assertSame(0, $producto->stock);
    }

    public function test_editar_producto_con_stock_vacio_tambien_queda_en_cero_en_vez_de_romper(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $producto = Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Ya existente', 'precio' => 10, 'stock' => 5, 'activo' => true]);

        $this->actingAs($admin)->put(route('productos.update', $producto), [
            'nombre' => 'Ya existente',
            'precio' => 10,
            'stock' => '',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertSame(0, $producto->refresh()->stock);
    }

    public function test_importar_por_foto_cuando_la_api_falla_redirige_con_error_en_vez_de_dar_500(): void
    {
        config(['services.anthropic.api_key' => 'test-key']);
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => 'fake failure'], 500)]);

        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);

        $foto = UploadedFile::fake()->image('lista-precios.jpg', 800, 600);

        $this->actingAs($admin)->post(route('productos.importarFoto.extraer'), [
            'foto' => $foto,
        ])->assertRedirect()->assertSessionHasErrors('foto');
    }
}
