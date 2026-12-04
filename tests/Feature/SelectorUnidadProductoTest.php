<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * DatabaseTransactions (no RefreshDatabase) contra la base de desarrollo
 * local real, con rollback automático — mismo motivo que los demás tests
 * de este proyecto (RefreshDatabase/sqlite está roto por una migración
 * vieja no portable, preexistente).
 *
 * DB_CONNECTION=mysql DB_DATABASE=sistema_ventas_multiempresa DB_HOST=127.0.0.1 DB_PORT=3306 DB_USERNAME=root DB_PASSWORD= php artisan test tests/Feature/SelectorUnidadProductoTest.php
 */
class SelectorUnidadProductoTest extends TestCase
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

    public function test_el_alta_renderiza_el_selector_con_las_opciones_estandar(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);

        $respuesta = $this->actingAs($admin)->get(route('productos.create'));

        $respuesta->assertOk();

        foreach (Producto::UNIDADES as $opcion) {
            $respuesta->assertSee($opcion, false);
        }

        $respuesta->assertSee('Otra (escribir)', false);
    }

    public function test_crear_producto_sin_tocar_nada_queda_con_unidad_por_defecto(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);

        // El selector arranca en "Unidad" y el JS copia ese valor al input
        // real antes de enviar el formulario — se simula acá mandando
        // directamente lo que el input ya tendría.
        $this->actingAs($admin)->post(route('productos.store'), [
            'nombre' => 'Tornillo suelto',
            'precio' => 10,
            'unidad' => 'Unidad',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $producto = Producto::where('empresa_id', $empresa->id)->where('nombre', 'Tornillo suelto')->first();
        $this->assertSame('Unidad', $producto->unidad);
    }

    public function test_crear_producto_con_una_de_las_opciones_estandar_la_guarda_tal_cual(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);

        $this->actingAs($admin)->post(route('productos.store'), [
            'nombre' => 'Arena',
            'precio' => 500,
            'unidad' => 'Bulto',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $producto = Producto::where('empresa_id', $empresa->id)->where('nombre', 'Arena')->first();
        $this->assertSame('Bulto', $producto->unidad);
    }

    public function test_crear_producto_con_unidad_libre_fuera_de_la_lista_sigue_funcionando(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);

        // El selector tiene "Otra" para no bloquear casos no previstos en
        // la lista estándar — el backend sigue aceptando cualquier texto.
        $this->actingAs($admin)->post(route('productos.store'), [
            'nombre' => 'Papel higienico',
            'precio' => 300,
            'unidad' => 'Resma',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $producto = Producto::where('empresa_id', $empresa->id)->where('nombre', 'Papel higienico')->first();
        $this->assertSame('Resma', $producto->unidad);
    }

    public function test_el_modal_de_edicion_en_el_listado_sigue_renderizando_sin_romperse(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Producto con unidad vieja', 'precio' => 10, 'stock' => 0, 'unidad' => 'Kilo', 'activo' => true]);

        $respuesta = $this->actingAs($admin)->get(route('productos.index'));

        $respuesta->assertOk();
        $respuesta->assertSee('data-unidad="Kilo"', false);
        $respuesta->assertSee('Otra (escribir)', false);
    }

    public function test_la_pagina_completa_de_edicion_renderiza_sin_romperse(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $producto = Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Producto viejo', 'precio' => 10, 'stock' => 0, 'unidad' => 'LTS', 'activo' => true]);

        $respuesta = $this->actingAs($admin)->get(route('productos.edit', $producto));

        $respuesta->assertOk();
        $respuesta->assertSee('value="LTS"', false);
    }

    public function test_editar_producto_cambiando_la_unidad_a_una_estandar_la_actualiza(): void
    {
        $empresa = $this->crearEmpresa();
        $admin = $this->crearAdmin($empresa);
        $producto = Producto::create(['empresa_id' => $empresa->id, 'nombre' => 'Producto a normalizar', 'precio' => 10, 'stock' => 0, 'unidad' => 'LTS', 'activo' => true]);

        $this->actingAs($admin)->put(route('productos.update', $producto), [
            'nombre' => 'Producto a normalizar',
            'precio' => 10,
            'unidad' => 'Litro',
        ])->assertRedirect()->assertSessionDoesntHaveErrors();

        $this->assertSame('Litro', $producto->refresh()->unidad);
    }
}
