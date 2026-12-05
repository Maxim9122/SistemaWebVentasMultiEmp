<?php

namespace App\Http\Controllers;

use App\Models\Empresa;
use App\Models\Producto;
use App\Services\Facturacion\AlicuotaIva;
use App\Services\Facturacion\Exceptions\CertificadoYaValidadoException;
use App\Services\Facturacion\Exceptions\CuitYaRegistradoException;
use App\Services\Facturacion\OnboardingFacturacionService;
use App\Services\LectorCodigoBalanza;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ConfiguracionEmpresaController extends Controller
{
    public function edit(Request $request): View
    {
        return view('configuracion.edit', ['empresa' => $request->user()->empresa->load('credencialFacturacion', 'credencialMercadoPago')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $empresa = $request->user()->empresa;

        $datos = $request->validate([
            'condicion_fiscal' => [
                'nullable',
                Rule::in([Empresa::CONDICION_RESPONSABLE_INSCRIPTO, Empresa::CONDICION_MONOTRIBUTISTA]),
                // El CUIT no se pide más al registrar la empresa (solo hace
                // falta para facturar) — así que se exige recién acá, en el
                // único momento en que realmente se necesita: al elegir una
                // condición fiscal. $empresa->cuit (no un campo de este
                // form) porque el CUIT se carga en "Datos de la empresa".
                function ($attribute, $value, $fail) use ($empresa) {
                    if ($value && ! $empresa->cuit) {
                        $fail('Para configurar la condición fiscal primero necesitás cargar el CUIT de la empresa, en "Datos de la empresa".');
                    }
                },
            ],
            'comprobante_predeterminado' => [
                'required',
                Rule::in([Empresa::COMPROBANTE_REMITO, 'A', 'B', 'C']),
            ],
            'formato_comprobante' => [
                'required',
                Rule::in([Empresa::FORMATO_COMPROBANTE_TICKET, Empresa::FORMATO_COMPROBANTE_A4]),
            ],
            'comportamiento_impresion' => [
                'required',
                Rule::in([Empresa::IMPRESION_PREGUNTAR, Empresa::IMPRESION_AUTOMATICO, Empresa::IMPRESION_SIN_TICKET]),
            ],
            'balanza_prefijo' => ['nullable', 'string', 'regex:/^\d{1,4}$/'],
            'balanza_pos_codigo' => ['nullable', 'integer', 'min:0', 'max:12'],
            'balanza_largo_codigo' => ['nullable', 'integer', 'min:1', 'max:13'],
            'balanza_pos_valor' => ['nullable', 'integer', 'min:0', 'max:12'],
            'balanza_largo_valor' => ['nullable', 'integer', 'min:1', 'max:13'],
            'balanza_decimales_valor' => ['nullable', 'integer', 'between:0,5'],
            'balanza_tipo_valor' => ['nullable', Rule::in([Empresa::BALANZA_VALOR_PRECIO, Empresa::BALANZA_VALOR_PESO])],
            'ajuste_efectivo_porcentaje' => ['required', 'numeric', 'between:-100,100'],
            'ajuste_tarjeta_porcentaje' => ['required', 'numeric', 'between:-100,100'],
            'ajuste_transferencia_porcentaje' => ['required', 'numeric', 'between:-100,100'],
            'ajuste_mercadopago_porcentaje' => ['required', 'numeric', 'between:-100,100'],
            'descuento_precio_empleado_porcentaje' => ['nullable', 'numeric', 'between:0,100'],
            // Nullable: el selector solo se muestra para empresas Responsable
            // Inscripto (Monotributo/Factura C no discrimina IVA) — si no
            // viene (empresa Monotributista), se conserva el valor actual.
            'alicuota_iva_defecto' => ['nullable', Rule::in(array_keys(AlicuotaIva::OPCIONES))],
        ]);

        $balanzaActiva = $request->boolean('balanza_activa');

        if ($balanzaActiva) {
            $faltantes = collect([
                'balanza_prefijo', 'balanza_pos_codigo', 'balanza_largo_codigo', 'balanza_pos_valor', 'balanza_largo_valor', 'balanza_tipo_valor',
            ])->filter(fn ($campo) => blank($datos[$campo] ?? null));

            if ($faltantes->isNotEmpty()) {
                return back()->withErrors(['balanza_activa' => 'Para activar el lector de balanza hay que completar todos sus campos.'])->withInput();
            }

            if (($datos['balanza_pos_codigo'] + $datos['balanza_largo_codigo']) > 13 || ($datos['balanza_pos_valor'] + $datos['balanza_largo_valor']) > 13) {
                return back()->withErrors(['balanza_activa' => 'La posición + el largo de cada campo no puede pasarse de los 13 dígitos del código.'])->withInput();
            }
        }

        $empresa->update([
            ...$datos,
            'permite_multiples_carritos' => $request->boolean('permite_multiples_carritos'),
            'permite_cambiar_precio_venta' => $request->boolean('permite_cambiar_precio_venta'),
            'controla_stock' => $request->boolean('controla_stock'),
            'permite_cajero_modificar_ventas' => $request->boolean('permite_cajero_modificar_ventas'),
            'permite_cajero_notas_credito' => $request->boolean('permite_cajero_notas_credito'),
            'factura_habilitada' => $request->boolean('factura_habilitada'),
            'permite_fiado' => $request->boolean('permite_fiado'),
            'permite_pago_qr' => $request->boolean('permite_pago_qr'),
            'alicuota_iva_defecto' => $datos['alicuota_iva_defecto'] ?? $empresa->alicuota_iva_defecto,
            'permite_cajero_elegir_alicuota' => $request->boolean('permite_cajero_elegir_alicuota'),
            'balanza_activa' => $balanzaActiva,
            'balanza_decimales_valor' => $datos['balanza_decimales_valor'] ?? 2,
        ]);

        return redirect()->route('configuracion.edit')->with('status', 'Configuración guardada.');
    }

    /**
     * Probador en vivo del lector de balanza (ver LectorCodigoBalanza) —
     * pega un código real impreso por la balanza y muestra qué
     * interpretaría el sistema con los valores que hay tipeados en el
     * formulario en ESE momento (no necesariamente los ya guardados), para
     * poder calibrar las posiciones sin tener que guardar-probar-corregir
     * una y otra vez.
     */
    public function probarCodigoBalanza(Request $request, LectorCodigoBalanza $lector): JsonResponse
    {
        $datos = $request->validate([
            'codigo' => ['required', 'string'],
            'balanza_prefijo' => ['required', 'string'],
            'balanza_pos_codigo' => ['required', 'integer', 'min:0'],
            'balanza_largo_codigo' => ['required', 'integer', 'min:1'],
            'balanza_pos_valor' => ['required', 'integer', 'min:0'],
            'balanza_largo_valor' => ['required', 'integer', 'min:1'],
            'balanza_decimales_valor' => ['required', 'integer', 'min:0'],
            'balanza_tipo_valor' => ['required', Rule::in([Empresa::BALANZA_VALOR_PRECIO, Empresa::BALANZA_VALOR_PESO])],
        ]);

        // Empresa "de mentira" (nunca se guarda) solo para reusar el mismo
        // parser con los valores que el usuario está probando en el form.
        $empresaDePrueba = new Empresa([
            'balanza_activa' => true,
            'balanza_prefijo' => $datos['balanza_prefijo'],
            'balanza_pos_codigo' => $datos['balanza_pos_codigo'],
            'balanza_largo_codigo' => $datos['balanza_largo_codigo'],
            'balanza_pos_valor' => $datos['balanza_pos_valor'],
            'balanza_largo_valor' => $datos['balanza_largo_valor'],
            'balanza_decimales_valor' => $datos['balanza_decimales_valor'],
            'balanza_tipo_valor' => $datos['balanza_tipo_valor'],
        ]);

        $resultado = $lector->parsear($empresaDePrueba, $datos['codigo']);

        if (! $resultado) {
            return response()->json(['ok' => false]);
        }

        $producto = Producto::where('empresa_id', $request->user()->empresa_id)
            ->where('codigo', $resultado['codigo_producto'])
            ->first(['nombre', 'unidad']);

        return response()->json([
            'ok' => true,
            'codigo_producto' => $resultado['codigo_producto'],
            'valor' => $resultado['valor'],
            'tipo' => $resultado['tipo'],
            'producto_encontrado' => $producto?->nombre,
            'producto_es_por_peso' => $producto?->esPorPeso() ?? false,
        ]);
    }

    public function actualizarDatos(Request $request, OnboardingFacturacionService $onboarding): RedirectResponse
    {
        $empresa = $request->user()->empresa;

        $datos = $request->validate([
            'razon_social' => ['required', 'string', 'max:255'],
            'cuit' => ['nullable', 'string', 'max:20', Rule::unique('empresas', 'cuit')->ignore($empresa->id)],
            'email_contacto' => ['required', 'email', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:50'],
            'direccion' => ['nullable', 'string', 'max:255'],
        ]);

        // No se puede vaciar el CUIT si la empresa ya tiene una condición
        // fiscal configurada (facturando o a punto de facturar) — quedaría
        // en un estado inconsistente. Primero hay que volver "Condición
        // fiscal" a "Sin configurar". Va aparte de la regla `nullable` de
        // arriba a propósito: `nullable` salta el resto de las reglas del
        // campo justo cuando está vacío, que es el único caso que este
        // chequeo necesita evaluar — con la regla como closure nunca llegaba
        // a ejecutarse.
        if (! $datos['cuit'] && $empresa->puedeFacturar()) {
            return back()
                ->withErrors(['cuit' => 'No podés dejar el CUIT vacío mientras la empresa tenga una condición fiscal configurada. Cambiala a "Sin configurar" primero, en la sección de abajo.'])
                ->withInput();
        }

        // razon_social/cuit/email_contacto son los únicos que la API de facturación
        // conoce (se mandaron en el alta) — si cambiaron y ya hay un registro del
        // otro lado, hay que corregirlo ahí primero. telefono/direccion son solo
        // locales, nunca se mandaron, se guardan siempre sin pasar por la API.
        $camposFacturacion = collect($datos)
            ->only(['razon_social', 'cuit', 'email_contacto'])
            ->filter(fn ($valor, $campo) => $valor !== $empresa->{$campo})
            ->all();

        $credencial = $empresa->credencialFacturacion;

        if ($camposFacturacion !== [] && $credencial?->empresa_externa_id) {
            try {
                $onboarding->corregirDatos($credencial, $camposFacturacion);
            } catch (CertificadoYaValidadoException $e) {
                return back()->withErrors(['datos_facturacion' => $e->getMessage()])->withInput();
            } catch (CuitYaRegistradoException $e) {
                return back()->withErrors(['cuit' => $e->getMessage()])->withInput();
            } catch (\Throwable $e) {
                report($e);

                return back()->withErrors([
                    'datos_facturacion' => 'No se pudo sincronizar la corrección con la API de facturación. Probá de nuevo en unos minutos.',
                ])->withInput();
            }
        }

        $empresa->update($datos);

        return redirect()->route('configuracion.edit')->with('status', 'Datos de la empresa guardados.');
    }

    /**
     * Se valida solo jpeg/png/webp a propósito — nunca svg: un SVG puede
     * traer <script> adentro y Laravel no lo sanitiza al servirlo, así que
     * dejarlo entrar sería aceptar HTML/JS subido por cualquier admin de
     * empresa. 2MB alcanza de sobra para un logo chico en el sidebar.
     */
    public function actualizarLogo(Request $request): RedirectResponse
    {
        $request->validate([
            'logo' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
        ]);

        $empresa = $request->user()->empresa;

        if ($empresa->logo_path) {
            Storage::disk('public')->delete($empresa->logo_path);
        }

        $path = $request->file('logo')->store("logos/{$empresa->id}", 'public');

        $empresa->update(['logo_path' => $path]);

        return redirect()->route('configuracion.edit')->with('status', 'Logo actualizado.');
    }

    public function eliminarLogo(Request $request): RedirectResponse
    {
        $empresa = $request->user()->empresa;

        if ($empresa->logo_path) {
            Storage::disk('public')->delete($empresa->logo_path);
            $empresa->update(['logo_path' => null]);
        }

        return redirect()->route('configuracion.edit')->with('status', 'Logo eliminado.');
    }
}
