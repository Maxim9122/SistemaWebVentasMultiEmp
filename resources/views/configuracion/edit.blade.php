@extends('layouts.app')

@section('titulo', 'Configuración')

@section('contenido')
    <div class="max-w-2xl bg-white rounded-lg shadow p-6 mb-4">
        <p class="font-medium text-slate-900 mb-3">Datos de la empresa</p>

        @if ($errors->any() && ($errors->has('razon_social') || $errors->has('cuit') || $errors->has('email_contacto') || $errors->has('datos_facturacion')))
            <div class="mb-4 rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <ul class="list-disc list-inside space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('configuracion.datos.update') }}" id="form_datos_empresa" class="space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label for="razon_social" class="block text-sm font-medium mb-1">Razón social</label>
                <input id="razon_social" name="razon_social" type="text" value="{{ old('razon_social', $empresa->razon_social) }}" required
                    class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label for="cuit" class="block text-sm font-medium mb-1">CUIT <span class="text-slate-400 font-normal">(opcional)</span></label>
                    <input id="cuit" name="cuit" type="text" value="{{ old('cuit', $empresa->cuit) }}"
                        class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                    @if ($empresa->credencialFacturacion?->estaActiva())
                        <p class="text-xs text-amber-600 mt-1">Esta empresa ya tiene un certificado AFIP validado — si cambiás razón social/CUIT/email, la API de facturación va a rechazarlo.</p>
                    @elseif ($empresa->credencialFacturacion)
                        <p class="text-xs text-amber-600 mt-1">Si cambiás razón social/CUIT/email, se corrige automáticamente en la API de facturación (todavía no se completó el onboarding).</p>
                    @else
                        <p class="text-xs text-slate-400 mt-1">Solo hace falta si vas a facturar — es obligatorio recién al configurar la condición fiscal, más abajo.</p>
                    @endif
                </div>
                <div>
                    <label for="email_contacto" class="block text-sm font-medium mb-1">Email de contacto</label>
                    <input id="email_contacto" name="email_contacto" type="email" value="{{ old('email_contacto', $empresa->email_contacto) }}" required
                        class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label for="telefono" class="block text-sm font-medium mb-1">Teléfono</label>
                    <input id="telefono" name="telefono" type="text" value="{{ old('telefono', $empresa->telefono) }}"
                        class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                </div>
                <div>
                    <label for="direccion" class="block text-sm font-medium mb-1">Dirección</label>
                    <input id="direccion" name="direccion" type="text" value="{{ old('direccion', $empresa->direccion) }}"
                        class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                </div>
            </div>

            <button type="button" id="btn_guardar_datos_empresa" class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                Guardar datos
            </button>
        </form>
    </div>

    @include('partials.modal-confirmacion', [
        'id' => 'modal_datos_empresa',
        'titulo' => 'Confirmar cambio de datos',
        'mensaje' => 'Revisá los datos antes de confirmar.',
        'textoConfirmar' => 'Guardar datos',
    ])

    <div class="max-w-2xl bg-white rounded-lg shadow p-6 mb-4">
        <p class="font-medium text-slate-900 mb-1">Logo de la empresa</p>
        <p class="text-sm text-slate-500 mb-3">Se muestra en el panel, abajo del nombre del sistema. Ideal: imagen cuadrada.</p>

        @if ($errors->has('logo'))
            <div class="mb-4 rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                {{ $errors->first('logo') }}
            </div>
        @endif

        <div class="flex flex-wrap items-center gap-4">
            @if ($empresa->logoUrl())
                <img src="{{ $empresa->logoUrl() }}" alt="Logo de {{ $empresa->razon_social }}" class="w-16 h-16 object-cover rounded-2xl border border-slate-200">
            @else
                <div class="w-16 h-16 rounded-2xl border border-dashed border-slate-300 flex items-center justify-center text-xs text-slate-400 text-center px-1">
                    Sin logo
                </div>
            @endif

            <form method="POST" action="{{ route('configuracion.logo.update') }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                @csrf
                @method('PUT')
                <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" required
                    class="text-sm text-slate-600 file:mr-3 file:rounded file:border-0 file:bg-slate-900 file:text-white file:px-3 file:py-1.5 file:text-sm file:font-medium hover:file:bg-slate-800">
                <button type="submit" class="rounded bg-slate-900 text-white px-3 py-1.5 text-sm font-medium hover:bg-slate-800">
                    {{ $empresa->logoUrl() ? 'Cambiar' : 'Subir' }}
                </button>
            </form>

            @if ($empresa->logoUrl())
                <form method="POST" action="{{ route('configuracion.logo.destroy') }}" onsubmit="return confirm('¿Quitar el logo de la empresa?');">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-sm text-slate-500 hover:text-red-600 hover:underline">Quitar</button>
                </form>
            @endif
        </div>
    </div>

    <div class="max-w-2xl bg-white rounded-lg shadow p-6">
        <form method="POST" action="{{ route('configuracion.update') }}" class="space-y-5">
            @csrf
            @method('PUT')

            <div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="permite_multiples_carritos" value="1"
                        @checked(old('permite_multiples_carritos', $empresa->permite_multiples_carritos)) class="rounded border border-slate-300 mt-0.5">
                    <span>
                        <span class="font-medium text-slate-900">Permitir varios carritos a la vez</span><br>
                        <span class="text-slate-500">Un vendedor o cajero vendedor puede atender más de un cliente en paralelo, sin perder lo que ya cargó en el carrito de otro.</span>
                    </span>
                </label>
            </div>

            <div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="permite_cambiar_precio_venta" value="1"
                        @checked(old('permite_cambiar_precio_venta', $empresa->permite_cambiar_precio_venta)) class="rounded border border-slate-300 mt-0.5">
                    <span>
                        <span class="font-medium text-slate-900">Permitir cambiar el precio al vender</span><br>
                        <span class="text-slate-500">Habilita la función en general. Además tenés que marcar, persona por persona, quién tiene el permiso en la sección Staff.</span>
                    </span>
                </label>
            </div>

            <div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="controla_stock" value="1"
                        @checked(old('controla_stock', $empresa->controla_stock)) class="rounded border border-slate-300 mt-0.5">
                    <span>
                        <span class="font-medium text-slate-900">Controlar stock</span><br>
                        <span class="text-slate-500">Si lo desmarcás, el sistema asume que siempre hay disponibilidad de todos los productos: no valida ni descuenta stock al cobrar, y el campo Stock se oculta en Productos. Útil si tu Excel de precios no trae cantidades.</span>
                    </span>
                </label>
            </div>

            <div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="permite_cajero_modificar_ventas" value="1"
                        @checked(old('permite_cajero_modificar_ventas', $empresa->permite_cajero_modificar_ventas)) class="rounded border border-slate-300 mt-0.5">
                    <span>
                        <span class="font-medium text-slate-900">Permitir que cajeros modifiquen ventas ya cobradas</span><br>
                        <span class="text-slate-500">El admin siempre puede editar una venta. Si activás esto, cajero y cajero vendedor también pueden — queda registrado qué usuario hizo cada modificación.</span>
                    </span>
                </label>
            </div>

            <div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="permite_cajero_notas_credito" value="1"
                        @checked(old('permite_cajero_notas_credito', $empresa->permite_cajero_notas_credito)) class="rounded border border-slate-300 mt-0.5">
                    <span>
                        <span class="font-medium text-slate-900">Permitir que cajeros anulen facturas (notas de crédito)</span><br>
                        <span class="text-slate-500">El admin siempre puede anular una factura ya aprobada. Activado por defecto — desmarcá si querés que solo el admin pueda hacerlo.</span>
                    </span>
                </label>
            </div>

            <div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="permite_fiado" value="1"
                        @checked(old('permite_fiado', $empresa->permite_fiado)) class="rounded border border-slate-300 mt-0.5">
                    <span>
                        <span class="font-medium text-slate-900">Permitir venta a crédito (fiado)</span><br>
                        <span class="text-slate-500">Si lo activás, al cobrar aparece "Fiado" como medio de pago (total o parcial) — exige elegir o cargar un cliente, que va a quedar debiendo esa plata. Se administra desde la sección Créditos.</span>
                    </span>
                </label>
            </div>

            <div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="permite_pago_qr" value="1"
                        @checked(old('permite_pago_qr', $empresa->permite_pago_qr)) class="rounded border border-slate-300 mt-0.5">
                    <span>
                        <span class="font-medium text-slate-900">Permitir cobro con QR (Mercado Pago)</span><br>
                        <span class="text-slate-500">Para que aparezca como medio de pago primero hay que conectar la cuenta de Mercado Pago y configurar la caja, más abajo.</span>
                    </span>
                </label>
            </div>

            <div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="factura_habilitada" value="1"
                        @checked(old('factura_habilitada', $empresa->factura_habilitada)) class="rounded border border-slate-300 mt-0.5">
                    <span>
                        <span class="font-medium text-slate-900">Habilitar facturación</span><br>
                        <span class="text-slate-500">Activado por defecto. Si lo desmarcás, en Caja/Carrito solo se puede elegir Remito — no borra tu condición fiscal ni el certificado AFIP ya configurado, útil para pausar la facturación temporalmente.</span>
                    </span>
                </label>
            </div>

            @if ($empresa->esResponsableInscripto())
                <div>
                    <label for="alicuota_iva_defecto" class="block text-sm font-medium text-slate-900 mb-1">Alícuota de IVA por defecto</label>
                    <select name="alicuota_iva_defecto" id="alicuota_iva_defecto" class="rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        @php $alicuotaActual = \App\Services\Facturacion\AlicuotaIva::valor((float) old('alicuota_iva_defecto', $empresa->alicuota_iva_defecto)); @endphp
                        @foreach (\App\Services\Facturacion\AlicuotaIva::OPCIONES as $valor => $etiqueta)
                            <option value="{{ $valor }}" @selected($alicuotaActual === $valor)>{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                    <p class="text-sm text-slate-500 mt-1">Se usa en toda Factura A/B nueva, salvo que se elija otra al cobrar. Factura C (Monotributo) no discrimina IVA, no le aplica.</p>
                </div>

                <div>
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="permite_cajero_elegir_alicuota" value="1"
                            @checked(old('permite_cajero_elegir_alicuota', $empresa->permite_cajero_elegir_alicuota)) class="rounded border border-slate-300 mt-0.5">
                        <span>
                            <span class="font-medium text-slate-900">Permitir que el cajero cambie la alícuota de IVA al cobrar</span><br>
                            <span class="text-slate-500">El admin siempre puede elegirla al cobrar, sin importar esto. Si lo activás, cajero y cajero vendedor también van a poder elegir 21% o 10,5% en esa venta puntual — si no, siempre se usa el valor por defecto de arriba.</span>
                        </span>
                    </label>
                </div>
            @endif

            <div>
                <p class="font-medium text-slate-900 mb-2">Al cobrar una venta (remito o factura)</p>
                @php $comportamiento = old('comportamiento_impresion', $empresa->comportamiento_impresion); @endphp
                <div class="space-y-2.5">
                    <label class="flex items-start gap-2 text-sm cursor-pointer">
                        <input type="radio" name="comportamiento_impresion" value="{{ \App\Models\Empresa::IMPRESION_PREGUNTAR }}"
                            @checked($comportamiento === \App\Models\Empresa::IMPRESION_PREGUNTAR) class="mt-0.5">
                        <span>
                            <span class="font-medium text-slate-900">Preguntar</span><br>
                            <span class="text-slate-500">Por defecto. Aparece un cartel para confirmar si imprimir — al tocar "Imprimir" ahí, va directo al diálogo de impresión, sin pasos de más.</span>
                        </span>
                    </label>
                    <label class="flex items-start gap-2 text-sm cursor-pointer">
                        <input type="radio" name="comportamiento_impresion" value="{{ \App\Models\Empresa::IMPRESION_AUTOMATICO }}"
                            @checked($comportamiento === \App\Models\Empresa::IMPRESION_AUTOMATICO) class="mt-0.5">
                        <span>
                            <span class="font-medium text-slate-900">Imprimir directo, sin preguntar (experimental)</span><br>
                            <span class="text-slate-500">
                                No aparece ningún cartel — al confirmar la venta, manda derecho al diálogo de impresión
                                del navegador. Para que imprima de verdad sin ningún cartel del navegador tampoco, hace
                                falta además abrir el sistema desde un acceso directo de Chrome con el modificador
                                <code>--kiosk-printing</code> agregado (eso es configuración de Windows, no de acá) —
                                sin eso, el navegador igual muestra su propio diálogo de impresión, nomás que
                                automático en vez de con un clic.
                            </span>
                        </span>
                    </label>
                    <label class="flex items-start gap-2 text-sm cursor-pointer">
                        <input type="radio" name="comportamiento_impresion" value="{{ \App\Models\Empresa::IMPRESION_SIN_TICKET }}"
                            @checked($comportamiento === \App\Models\Empresa::IMPRESION_SIN_TICKET) class="mt-0.5">
                        <span>
                            <span class="font-medium text-slate-900">No usar ticket</span><br>
                            <span class="text-slate-500">No aparece ningún cartel ni se ofrece imprimir — para empresas que no imprimen ni descargan comprobantes.</span>
                        </span>
                    </label>
                </div>
            </div>

            <div class="border-t pt-5">
                @php $balanzaActiva = old('balanza_activa', $empresa->balanza_activa); @endphp
                <label class="flex items-start gap-2 text-sm cursor-pointer mb-3">
                    <input type="checkbox" id="balanza_activa" name="balanza_activa" value="1"
                        @checked($balanzaActiva) class="mt-0.5">
                    <span>
                        <span class="font-medium text-slate-900">Lector de código de balanza</span><br>
                        <span class="text-slate-500">
                            Si tu balanza imprime un código de barras con el precio o el peso ya calculado adentro
                            (cambia en cada pesada, no es un código fijo de producto), configurá acá cómo leerlo —
                            así al escanearlo en Carritos o Presupuestos se agrega solo, sin buscar nada a mano.
                            Esto es aparte de la opción "por peso" que ya tenés: esa sigue andando igual para cuando
                            escaneás un producto normal y tipeás el precio vos mismo.
                        </span>
                    </span>
                </label>

                <div id="campos_balanza" class="{{ $balanzaActiva ? '' : 'hidden' }} space-y-3 pl-6">
                    <p class="text-xs text-slate-500 bg-slate-50 border border-slate-200 rounded p-2.5">
                        Ejemplo: si tu balanza imprime <code class="font-mono">2012345067890</code> y eso significa
                        "código de producto 12345, precio $67,89" — entonces el prefijo es <code class="font-mono">20</code>,
                        el código de producto empieza en la posición 2 y tiene 5 dígitos, y el precio empieza en la
                        posición 7, tiene 5 dígitos y 2 decimales. Las posiciones se cuentan desde 0 (el primer dígito es la posición 0).
                    </p>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label for="balanza_prefijo" class="block text-sm font-medium mb-1">Prefijo</label>
                            <input id="balanza_prefijo" name="balanza_prefijo" type="text" maxlength="4" inputmode="numeric" placeholder="20"
                                value="{{ old('balanza_prefijo', $empresa->balanza_prefijo) }}"
                                class="campo-balanza w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        </div>
                        <div>
                            <label for="balanza_tipo_valor" class="block text-sm font-medium mb-1">El valor embebido es</label>
                            <select id="balanza_tipo_valor" name="balanza_tipo_valor"
                                class="campo-balanza w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                                <option value="precio" @selected(old('balanza_tipo_valor', $empresa->balanza_tipo_valor) === 'precio')>Precio ya calculado</option>
                                <option value="peso" @selected(old('balanza_tipo_valor', $empresa->balanza_tipo_valor) === 'peso')>Peso (en kg, se multiplica por el precio por kg del producto)</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label for="balanza_pos_codigo" class="block text-sm font-medium mb-1">Código de producto — posición</label>
                            <input id="balanza_pos_codigo" name="balanza_pos_codigo" type="number" min="0" max="12"
                                value="{{ old('balanza_pos_codigo', $empresa->balanza_pos_codigo) }}"
                                class="campo-balanza w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        </div>
                        <div>
                            <label for="balanza_largo_codigo" class="block text-sm font-medium mb-1">Código de producto — largo</label>
                            <input id="balanza_largo_codigo" name="balanza_largo_codigo" type="number" min="1" max="13"
                                value="{{ old('balanza_largo_codigo', $empresa->balanza_largo_codigo) }}"
                                class="campo-balanza w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-4">
                        <div>
                            <label for="balanza_pos_valor" class="block text-sm font-medium mb-1">Precio/peso — posición</label>
                            <input id="balanza_pos_valor" name="balanza_pos_valor" type="number" min="0" max="12"
                                value="{{ old('balanza_pos_valor', $empresa->balanza_pos_valor) }}"
                                class="campo-balanza w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        </div>
                        <div>
                            <label for="balanza_largo_valor" class="block text-sm font-medium mb-1">Precio/peso — largo</label>
                            <input id="balanza_largo_valor" name="balanza_largo_valor" type="number" min="1" max="13"
                                value="{{ old('balanza_largo_valor', $empresa->balanza_largo_valor) }}"
                                class="campo-balanza w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        </div>
                        <div>
                            <label for="balanza_decimales_valor" class="block text-sm font-medium mb-1">Decimales</label>
                            <input id="balanza_decimales_valor" name="balanza_decimales_valor" type="number" min="0" max="5"
                                value="{{ old('balanza_decimales_valor', $empresa->balanza_decimales_valor ?? 2) }}"
                                class="campo-balanza w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        </div>
                    </div>

                    <div class="bg-slate-50 border border-slate-200 rounded p-3">
                        <p class="text-sm font-medium mb-2">Probar con un código real</p>
                        <div class="flex gap-2 mb-2">
                            <input type="text" id="balanza_codigo_prueba" inputmode="numeric" maxlength="13" placeholder="Pegá acá un código de 13 dígitos"
                                class="flex-1 rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                            <button type="button" id="btn_probar_balanza" class="rounded px-3 py-2 text-sm font-medium text-slate-600 border border-slate-300 hover:border-slate-400">
                                Probar
                            </button>
                        </div>
                        <p id="resultado_prueba_balanza" class="text-sm"></p>
                    </div>
                </div>
            </div>

            <div class="border-t pt-5">
                <p class="font-medium text-slate-900 mb-1">Descuento / recargo por medio de pago</p>
                <p class="text-slate-500 text-sm mb-3">Un número negativo es descuento, positivo es recargo. Dejá 0 si ese medio no ajusta el precio.</p>
                <div class="grid grid-cols-4 gap-4">
                    <div>
                        <label for="ajuste_efectivo_porcentaje" class="block text-sm font-medium mb-1">Efectivo %</label>
                        <input id="ajuste_efectivo_porcentaje" name="ajuste_efectivo_porcentaje" type="number" step="0.01"
                            value="{{ old('ajuste_efectivo_porcentaje', $empresa->ajuste_efectivo_porcentaje) }}"
                            class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                    </div>
                    <div>
                        <label for="ajuste_tarjeta_porcentaje" class="block text-sm font-medium mb-1">Tarjeta %</label>
                        <input id="ajuste_tarjeta_porcentaje" name="ajuste_tarjeta_porcentaje" type="number" step="0.01"
                            value="{{ old('ajuste_tarjeta_porcentaje', $empresa->ajuste_tarjeta_porcentaje) }}"
                            class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                    </div>
                    <div>
                        <label for="ajuste_transferencia_porcentaje" class="block text-sm font-medium mb-1">Transferencia %</label>
                        <input id="ajuste_transferencia_porcentaje" name="ajuste_transferencia_porcentaje" type="number" step="0.01"
                            value="{{ old('ajuste_transferencia_porcentaje', $empresa->ajuste_transferencia_porcentaje) }}"
                            class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                    </div>
                    <div>
                        <label for="ajuste_mercadopago_porcentaje" class="block text-sm font-medium mb-1">Mercado Pago %</label>
                        <input id="ajuste_mercadopago_porcentaje" name="ajuste_mercadopago_porcentaje" type="number" step="0.01"
                            value="{{ old('ajuste_mercadopago_porcentaje', $empresa->ajuste_mercadopago_porcentaje) }}"
                            class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                    </div>
                </div>
            </div>

            <div class="border-t pt-5">
                <p class="font-medium text-slate-900 mb-1">Precio empleado</p>
                <p class="text-slate-500 text-sm mb-3">
                    Descuento aplicado al precio de catálogo cuando un cajero/cajero_vendedor carga un consumo interno
                    (egreso con producto). Dejalo vacío para usar el precio normal, sin descuento.
                </p>
                <div class="max-w-xs">
                    <label for="descuento_precio_empleado_porcentaje" class="block text-sm font-medium mb-1">Descuento %</label>
                    <input id="descuento_precio_empleado_porcentaje" name="descuento_precio_empleado_porcentaje" type="number" step="0.01" min="0" max="100"
                        value="{{ old('descuento_precio_empleado_porcentaje', $empresa->descuento_precio_empleado_porcentaje) }}"
                        placeholder="Sin descuento"
                        class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                </div>
            </div>

            <div class="border-t pt-5">
                <label for="condicion_fiscal" class="block font-medium text-slate-900 mb-1">Condición fiscal de la empresa</label>
                <p class="text-slate-500 text-sm mb-3">Necesaria para poder facturar (define si emitís factura A/B o C). Mientras no la configures, en Caja solo se puede hacer Remito.</p>
                @if (! $empresa->cuit)
                    <p class="text-xs text-amber-600 mb-2">Para elegir una condición fiscal primero necesitás cargar el CUIT de la empresa, arriba en "Datos de la empresa".</p>
                @endif
                @error('condicion_fiscal')
                    <p class="text-xs text-red-600 mb-2">{{ $message }}</p>
                @enderror
                <select id="condicion_fiscal" name="condicion_fiscal" class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                    <option value="">Sin configurar</option>
                    <option value="responsable_inscripto" @selected(old('condicion_fiscal', $empresa->condicion_fiscal) === 'responsable_inscripto')>Responsable Inscripto</option>
                    <option value="monotributista" @selected(old('condicion_fiscal', $empresa->condicion_fiscal) === 'monotributista')>Monotributista</option>
                </select>
            </div>

            @php
                $condicionFiscalActual = old('condicion_fiscal', $empresa->condicion_fiscal);
                $comprobantePredeterminadoActual = old('comprobante_predeterminado', $empresa->comprobante_predeterminado);
            @endphp
            <div class="border-t pt-5">
                <label for="comprobante_predeterminado" class="block font-medium text-slate-900 mb-1">Comprobante preseleccionado al cobrar</label>
                <p class="text-slate-500 text-sm mb-3">El cajero siempre puede cambiarlo manualmente al cobrar — esto solo define qué viene marcado por defecto.</p>
                <select id="comprobante_predeterminado" name="comprobante_predeterminado" class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                    <option value="remito" @selected($comprobantePredeterminadoActual === 'remito')>Remito</option>
                    @if ($condicionFiscalActual === 'responsable_inscripto')
                        <option value="B" @selected($comprobantePredeterminadoActual === 'B')>Factura B</option>
                    @elseif ($condicionFiscalActual === 'monotributista')
                        <option value="C" @selected($comprobantePredeterminadoActual === 'C')>Factura C</option>
                    @endif
                </select>
            </div>

            <div class="border-t pt-5">
                <label for="formato_comprobante" class="block font-medium text-slate-900 mb-1">Formato de impresión de comprobantes</label>
                <p class="text-slate-500 text-sm mb-3">
                    Aplica a todo lo que se descarga o imprime: ventas (remito o factura), presupuestos y comprobantes fiados.
                    <strong>Ticket</strong> es angosto, para impresora térmica de 80mm. <strong>A4</strong> es hoja entera, para impresora común.
                </p>
                <select id="formato_comprobante" name="formato_comprobante" class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                    <option value="ticket" @selected(old('formato_comprobante', $empresa->formato_comprobante) === 'ticket')>Ticket (80mm)</option>
                    <option value="a4" @selected(old('formato_comprobante', $empresa->formato_comprobante) === 'a4')>A4 (hoja entera)</option>
                </select>
            </div>

            <button type="submit" class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                Guardar
            </button>
        </form>

        @if ($empresa->puedeFacturar())
            <div class="border-t mt-5 pt-5">
                <p class="font-medium text-slate-900 mb-1">Facturación electrónica (AFIP/ARCA)</p>

                @if ($empresa->credencialFacturacion?->estaActiva())
                    <p class="text-sm text-emerald-700 mb-3">
                        Configurada — ambiente {{ $empresa->credencialFacturacion->ambiente }},
                        punto de venta {{ $empresa->credencialFacturacion->punto_venta }}.
                    </p>
                    <p class="text-xs text-amber-600 mb-3">
                        ¿Cambió el dueño, venció el certificado, o se comprometió la clave? Podés renovarlo acá abajo — cuando se complete
                        el certificado nuevo, la API Key actual se revoca automáticamente del otro lado (hasta ese momento sigue
                        funcionando sin cortes).
                    </p>
                @elseif ($empresa->credencialFacturacion?->estado === \App\Models\CredencialFacturacion::ESTADO_PENDIENTE_ONBOARDING)
                    <p id="facturacion_pendiente_aviso" class="text-sm text-amber-700 mb-3">
                        Se inició la configuración pero todavía no se completó. Si el link venció, volvé a iniciar el proceso.
                        Si ya subiste el certificado, esto se va a actualizar solo en unos segundos.
                    </p>
                    <script>
                        (function () {
                            // Mientras la credencial está "pendiente_onboarding", el webhook
                            // que la activa llega en segundo plano (desde la pestaña del
                            // onboarding, que ya se cerró o está aparte) — se consulta cada
                            // pocos segundos y, apenas pasa a activa, se recarga la página
                            // sola en vez de depender de que el usuario la actualice a mano.
                            var intentos = 0;
                            var maximoIntentos = 40; // ~3 minutos a 5s cada uno, después se deja de insistir

                            var intervalo = setInterval(function () {
                                intentos++;

                                if (intentos > maximoIntentos) {
                                    clearInterval(intervalo);
                                    return;
                                }

                                fetch("{{ route('configuracion.facturacion.estado') }}", { headers: { 'Accept': 'application/json' } })
                                    .then(function (respuesta) { return respuesta.ok ? respuesta.json() : null; })
                                    .then(function (datos) {
                                        if (datos && datos.activa) {
                                            clearInterval(intervalo);
                                            window.location.reload();
                                        }
                                    })
                                    .catch(function () {});
                            }, 5000);
                        })();
                    </script>
                @else
                    <p class="text-slate-500 text-sm mb-3">
                        Conectá tu certificado AFIP para poder emitir comprobantes con CAE automáticamente al cobrar.
                    </p>
                @endif

                <form method="POST" action="{{ route('configuracion.facturacion.iniciar') }}" target="_blank" class="flex items-end gap-3">
                    @csrf
                    <div>
                        <label for="ambiente" class="block text-sm font-medium mb-1">Ambiente</label>
                        <select id="ambiente" name="ambiente" class="rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                            <option value="homologacion" @selected(old('ambiente', $empresa->credencialFacturacion?->ambiente) === 'homologacion')>Homologación (pruebas)</option>
                            <option value="produccion" @selected(old('ambiente', $empresa->credencialFacturacion?->ambiente) === 'produccion')>Producción</option>
                        </select>
                    </div>
                    <button type="submit" class="rounded {{ $empresa->credencialFacturacion?->estaActiva() ? 'bg-amber-600 hover:bg-amber-700' : 'bg-slate-900 hover:bg-slate-800' }} text-white px-4 py-2 text-sm font-medium">
                        @if ($empresa->credencialFacturacion?->estaActiva())
                            Renovar certificado
                        @elseif ($empresa->credencialFacturacion)
                            Reintentar configuración
                        @else
                            Configurar facturación electrónica
                        @endif
                    </button>
                </form>
                <p class="text-xs text-slate-400 mt-2">
                    Se abre en una pestaña nueva — cuando termines de cargar el certificado ahí, podés cerrarla y volver a esta pestaña
                    (actualizá la página para ver el estado actualizado).
                </p>

                @error('facturacion')
                    <p class="text-sm text-red-600 mt-2">{{ $message }}</p>
                @enderror
            </div>
        @endif

        <div class="border-t mt-5 pt-5">
            <p class="font-medium text-slate-900 mb-1">Cobro con QR (Mercado Pago)</p>

            @if ($empresa->credencialMercadoPago?->tienePosConfigurado())
                <p class="text-sm text-emerald-700 mb-3">Conectado y configurado — este es el QR fijo para imprimir en el mostrador:</p>
                <img src="{{ $empresa->credencialMercadoPago->mp_qr_image_url }}" alt="QR de cobro de Mercado Pago" class="w-48 h-48 border rounded mb-3">
                <div class="flex items-center gap-4 mb-1">
                    <a href="{{ route('configuracion.mercadopago.qr-descargar') }}" class="inline-block rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                        Descargar QR
                    </a>
                    <a href="{{ route('configuracion.mercadopago.conectar') }}" class="text-sm text-slate-600 hover:underline">
                        Cambiar cuenta de Mercado Pago
                    </a>
                </div>
                <p class="text-xs text-slate-400 mt-2">
                    Cambiar de cuenta pide tu contraseña de nuevo y va a pedirte configurar la caja otra vez (el QR actual deja de funcionar apenas conectes la cuenta nueva).
                </p>
            @elseif ($empresa->credencialMercadoPago?->estaActiva())
                <p class="text-sm text-amber-700 mb-3">Cuenta conectada — falta configurar la caja para generar el QR. Cargá la dirección del local (Mercado Pago la necesita para los cálculos impositivos):</p>
                <form method="POST" action="{{ route('configuracion.mercadopago.configurar-pos') }}" class="space-y-3 max-w-md">
                    @csrf
                    <div class="grid grid-cols-2 gap-3">
                        <div class="col-span-2">
                            <label class="block text-xs text-slate-500 mb-1">Calle</label>
                            <input type="text" name="calle" value="{{ old('calle') }}" required class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        </div>
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Número</label>
                            <input type="text" name="numero" value="{{ old('numero') }}" required class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        </div>
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Ciudad</label>
                            <input type="text" name="ciudad" value="{{ old('ciudad') }}" required class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        </div>
                        <div class="col-span-2">
                            <label class="block text-xs text-slate-500 mb-1">Provincia</label>
                            <input type="text" name="provincia" value="{{ old('provincia') }}" required class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        </div>
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Latitud</label>
                            <input type="text" name="latitud" value="{{ old('latitud') }}" required placeholder="-34.6037" class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        </div>
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Longitud</label>
                            <input type="text" name="longitud" value="{{ old('longitud') }}" required placeholder="-58.3816" class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        </div>
                    </div>
                    <p class="text-xs text-slate-400">
                        Para la latitud/longitud: buscá la dirección en Google Maps, clic derecho sobre el punto exacto y copiá las dos primeras cifras que aparecen.
                        La ciudad y la provincia tienen que coincidir exacto con el nombre oficial que usa Mercado Pago (ej. "La Plata", "Buenos Aires") —
                        si lo escribís distinto, Mercado Pago lo rechaza y te va a avisar acá abajo.
                    </p>
                    <button type="submit" class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                        Configurar caja y generar QR
                    </button>
                </form>
            @else
                <p class="text-slate-500 text-sm mb-3">
                    Conectá tu cuenta de Mercado Pago para cobrar con un QR fijo (se imprime una sola vez, no cambia por venta) —
                    tiene menor comisión que el QR dinámico de Checkout.
                </p>
                <a href="{{ route('configuracion.mercadopago.conectar') }}" class="inline-block rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                    Conectar con Mercado Pago
                </a>
            @endif

            @error('mercadopago')
                <p class="text-sm text-red-600 mt-2">{{ $message }}</p>
            @enderror
        </div>
    </div>

    <script>
        (function () {
            const modal = document.getElementById('modal_datos_empresa');
            const mensaje = document.getElementById('modal_datos_empresa_mensaje');
            const cancelar = document.getElementById('modal_datos_empresa_cancelar');
            const confirmar = document.getElementById('modal_datos_empresa_confirmar');
            const form = document.getElementById('form_datos_empresa');

            const cuitOriginal = @json($empresa->cuit ?? '');
            const razonSocialOriginal = @json($empresa->razon_social);
            const emailOriginal = @json($empresa->email_contacto);

            document.getElementById('btn_guardar_datos_empresa').addEventListener('click', function () {
                const cuitNuevo = document.getElementById('cuit').value;
                const razonSocialNueva = document.getElementById('razon_social').value;
                const emailNuevo = document.getElementById('email_contacto').value;

                const cambioSensible = cuitNuevo !== cuitOriginal || razonSocialNueva !== razonSocialOriginal || emailNuevo !== emailOriginal;

                mensaje.textContent = cambioSensible
                    ? '¿Guardar los datos de la empresa? Como cambiás razón social, CUIT o email, esto también intenta corregirlo en la API de facturación si ya iniciaste el onboarding.'
                    : '¿Guardar los datos de la empresa?';

                modal.classList.remove('hidden');
                modal.classList.add('flex');
            });

            cancelar.addEventListener('click', function () {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            });

            confirmar.addEventListener('click', function () {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
                form.submit();
            });
        })();
    </script>

    <script>
        (function () {
            const checkbox = document.getElementById('balanza_activa');
            const campos = document.getElementById('campos_balanza');

            if (!checkbox) return;

            checkbox.addEventListener('change', function () {
                campos.classList.toggle('hidden', !checkbox.checked);
            });

            const inputPrueba = document.getElementById('balanza_codigo_prueba');
            const btnProbar = document.getElementById('btn_probar_balanza');
            const resultado = document.getElementById('resultado_prueba_balanza');
            const urlProbar = {{ Js::from(route('configuracion.balanza.probar')) }};
            const token = document.querySelector('input[name="_token"]').value;

            function formatearMoneda(monto) {
                return '$' + Number(monto).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            btnProbar.addEventListener('click', function () {
                const codigo = inputPrueba.value.trim();

                if (!/^\d{13}$/.test(codigo)) {
                    resultado.textContent = 'Pegá un código de 13 dígitos (solo números) para probar.';
                    resultado.className = 'text-sm text-amber-600';
                    return;
                }

                const cuerpo = { codigo: codigo };
                document.querySelectorAll('.campo-balanza').forEach(function (campo) {
                    cuerpo[campo.id] = campo.value;
                });

                resultado.textContent = 'Probando...';
                resultado.className = 'text-sm text-slate-500';

                fetch(urlProbar, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': token,
                    },
                    body: JSON.stringify(cuerpo),
                })
                    .then(function (respuesta) { return respuesta.json(); })
                    .then(function (datos) {
                        if (!datos.ok) {
                            resultado.textContent = 'Ese código no coincide con el prefijo o las posiciones configuradas — revisá los valores de arriba.';
                            resultado.className = 'text-sm text-red-600';
                            return;
                        }

                        const tipoTexto = datos.tipo === 'peso'
                            ? formatearMoneda(datos.valor) + ' kg'
                            : formatearMoneda(datos.valor);

                        let texto = 'Código de producto leído: "' + datos.codigo_producto + '" — '
                            + (datos.tipo === 'peso' ? 'peso: ' : 'precio: ') + tipoTexto + '. ';

                        if (datos.producto_encontrado) {
                            texto += datos.producto_es_por_peso
                                ? ('✓ Coincide con "' + datos.producto_encontrado + '" (ya está marcado "por peso", va a funcionar).')
                                : ('⚠ Coincide con "' + datos.producto_encontrado + '", pero ese producto no está marcado como "por peso" (unidad = kg) — cambiale la unidad para que esto funcione.');
                        } else {
                            texto += '⚠ Ningún producto tiene ese código cargado — hay que crear o editar el producto pesable con código "' + datos.codigo_producto + '".';
                        }

                        resultado.textContent = texto;
                        resultado.className = 'text-sm ' + (datos.producto_encontrado && datos.producto_es_por_peso ? 'text-emerald-700' : 'text-amber-700');
                    })
                    .catch(function () {
                        resultado.textContent = 'No se pudo probar — revisá tu conexión e intentá de nuevo.';
                        resultado.className = 'text-sm text-red-600';
                    });
            });
        })();
    </script>
@endsection
