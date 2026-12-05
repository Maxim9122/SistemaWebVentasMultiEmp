@php
    $soloMedioPago = $soloMedioPago ?? false;
    $puedeCambiarAlicuota = $puedeCambiarAlicuota ?? false;
    $fiadoHabilitado = $empresa->permite_fiado && ! $soloMedioPago;
    $mpHabilitado = $empresa->pagoQrHabilitado() && ! $soloMedioPago;
    $clientesParaBuscador = $clientes->map(fn ($c) => ['id' => $c->id, 'nombre' => $c->nombre, 'cuit' => $c->cuit, 'condicion_iva' => $c->condicion_iva])->values();
    $ajustes = [
        'efectivo' => (float) $empresa->ajuste_efectivo_porcentaje,
        'tarjeta' => (float) $empresa->ajuste_tarjeta_porcentaje,
        'transferencia' => (float) $empresa->ajuste_transferencia_porcentaje,
        'mercadopago' => (float) $empresa->ajuste_mercadopago_porcentaje,
    ];
    // Tailwind necesita ver la clase completa escrita en algún lado del
    // código para generarla (no alcanza con armar "grid-cols-" . $n a mano),
    // por eso el match explícito en vez de interpolar el número.
    $claseGridDividido = match (3 + ($fiadoHabilitado ? 1 : 0) + ($mpHabilitado ? 1 : 0)) {
        3 => 'grid-cols-3',
        4 => 'grid-cols-4',
        5 => 'grid-cols-5',
        default => 'grid-cols-3',
    };
    $idUnico = uniqid('cobro_');
    $comprobantePredeterminado = $empresa->comprobantePredeterminadoEfectivo();
@endphp

<div class="mb-4">
    <div class="flex items-center justify-between mb-2">
        <label class="block text-sm font-medium">Medio de pago</label>
        <button type="button" id="{{ $idUnico }}_toggle_dividir" class="text-sm text-slate-600 hover:underline">Dividir en varios medios</button>
    </div>

    <div id="{{ $idUnico }}_pago_simple">
        <select id="{{ $idUnico }}_medio_pago_simple" class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
            <option value="efectivo" selected>Efectivo</option>
            <option value="tarjeta">Tarjeta</option>
            <option value="transferencia">Transferencia</option>
            @if ($mpHabilitado)
                <option value="mercadopago">Mercado Pago (QR)</option>
            @endif
            @if ($fiadoHabilitado)
                <option value="fiado">Fiado (a crédito)</option>
            @endif
        </select>
    </div>

    <div id="{{ $idUnico }}_pago_dividido" class="hidden space-y-2">
        <div class="grid {{ $claseGridDividido }} gap-3">
            <div>
                <label class="block text-xs text-slate-500 mb-1">Efectivo</label>
                <input type="number" id="{{ $idUnico }}_input_efectivo" step="0.01" min="0" placeholder="0.00"
                    class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
            </div>
            <div>
                <label class="block text-xs text-slate-500 mb-1">Tarjeta</label>
                <input type="number" id="{{ $idUnico }}_input_tarjeta" step="0.01" min="0" placeholder="0.00"
                    class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
            </div>
            <div>
                <label class="block text-xs text-slate-500 mb-1">Transferencia</label>
                <input type="number" id="{{ $idUnico }}_input_transferencia" step="0.01" min="0" placeholder="0.00"
                    class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
            </div>
            @if ($mpHabilitado)
                <div>
                    <label class="block text-xs text-slate-500 mb-1">Mercado Pago</label>
                    <input type="number" id="{{ $idUnico }}_input_mercadopago" step="0.01" min="0" placeholder="0.00"
                        class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                </div>
            @endif
            @if ($fiadoHabilitado)
                <div>
                    <label class="block text-xs text-slate-500 mb-1">Fiado</label>
                    <input type="number" id="{{ $idUnico }}_input_fiado" step="0.01" min="0" placeholder="0.00"
                        class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                </div>
            @endif
        </div>
        <p id="{{ $idUnico }}_texto_restante" class="text-sm font-medium"></p>
    </div>

    <input type="hidden" name="monto_efectivo" id="{{ $idUnico }}_monto_efectivo">
    <input type="hidden" name="monto_tarjeta" id="{{ $idUnico }}_monto_tarjeta">
    <input type="hidden" name="monto_transferencia" id="{{ $idUnico }}_monto_transferencia">
    <input type="hidden" name="monto_mercadopago" id="{{ $idUnico }}_monto_mercadopago">
    <input type="hidden" name="monto_fiado" id="{{ $idUnico }}_monto_fiado">

    <div id="{{ $idUnico }}_desglose" class="mt-2 text-sm text-slate-600"></div>
</div>

{{-- Solo se abre cuando el medio elegido es efectivo (modo simple, no
dividido) — ahí sí tiene sentido preguntar con cuánto paga el cliente y
calcular el vuelto. Nombre fijo (sin $idUnico) a propósito: este parcial
se incluye una sola vez por página, y así coincide con el patrón que ya
usan el resto de los modales (modal_abrir_caja, modal_cobro_qr), incluida
la protección para que otros atajos de teclado no interfieran mientras
este está abierto. --}}
<div id="modal_pago_efectivo" class="hidden fixed inset-0 z-50 items-center justify-center bg-black/50 p-4">
    <div class="bg-white rounded-lg shadow-xl max-w-sm w-full p-6">
        <h2 class="text-lg font-semibold mb-1">Pago en efectivo</h2>
        <p class="text-sm text-slate-500 mb-4">Total a cobrar: <span id="modal_pago_efectivo_total" class="font-medium text-slate-900"></span></p>

        <label for="modal_pago_efectivo_recibido" class="block text-sm font-medium mb-1">¿Con cuánto paga el cliente?</label>
        <input type="number" id="modal_pago_efectivo_recibido" step="0.01" min="0" inputmode="decimal"
            class="w-full rounded border border-slate-300 text-lg focus:border-slate-500 focus:ring-slate-500">

        <div class="mt-3 pt-3 border-t">
            <p class="text-sm text-slate-500">Vuelto</p>
            <p id="modal_pago_efectivo_vuelto" class="text-2xl font-semibold"></p>
        </div>

        <div class="flex gap-2 justify-end mt-5">
            <button type="button" id="modal_pago_efectivo_cancelar" class="rounded px-4 py-2 text-sm font-medium text-slate-600 hover:underline">
                Cancelar
            </button>
            <button type="button" id="modal_pago_efectivo_confirmar" class="rounded bg-slate-900 hover:bg-slate-800 text-white px-4 py-2 text-sm font-medium">
                Confirmar compra
            </button>
        </div>
        <p class="text-xs text-slate-400 mt-2">Ctrl + Enter también confirma.</p>
    </div>
</div>

@unless ($soloMedioPago)
    <div class="mb-4">
        <label for="{{ $idUnico }}_tipo_comprobante" class="block text-sm font-medium mb-1">Comprobante</label>
        <select id="{{ $idUnico }}_tipo_comprobante" name="tipo_comprobante" class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
            <option value="remito" @selected($comprobantePredeterminado === 'remito')>Remito</option>
            @if ($empresa->facturacionHabilitada())
                <option value="factura" @selected($comprobantePredeterminado !== 'remito')>Factura</option>
            @endif
        </select>
        @unless ($empresa->facturacionHabilitada())
            @if (! $empresa->puedeFacturar())
                <p class="text-xs text-amber-600 mt-1">Configurá la condición fiscal de tu empresa en Configuración para poder facturar.</p>
            @else
                <p class="text-xs text-amber-600 mt-1">La facturación está desactivada temporalmente. Un admin puede reactivarla en Configuración.</p>
            @endif
        @endunless
    </div>

    {{-- Antes solo se renderizaba este bloque si la empresa facturaba o tenía
    fiado habilitado — un Remito sin fiado se quedaba sin ninguna forma de
    elegir o cargar cliente, siempre "Consumidor Final". Ahora se renderiza
    siempre; actualizarVisibilidadCliente() solo ajusta el texto, nunca lo
    oculta. --}}
    <div id="{{ $idUnico }}_bloque_cliente" class="space-y-3 border border-slate-200 rounded p-3 bg-slate-50 mb-4">
            <div class="relative">
                <label for="{{ $idUnico }}_buscador_cliente" class="block text-sm font-medium mb-1">Cliente</label>
                <p id="{{ $idUnico }}_nota_cliente" class="text-xs text-slate-400 mb-1">
                    Opcional: elegí un cliente existente o cargá uno nuevo con solo el nombre.
                </p>
                <input type="text" id="{{ $idUnico }}_buscador_cliente" autocomplete="off" placeholder="Buscar por nombre o CUIT..."
                    class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                <input type="hidden" name="cliente_id" id="{{ $idUnico }}_cliente_id">
                <ul id="{{ $idUnico }}_resultados_cliente" class="hidden absolute z-10 mt-1 w-full max-h-48 overflow-auto rounded border border-slate-200 bg-white shadow-lg"></ul>
                <button type="button" id="{{ $idUnico }}_toggle_nuevo_cliente" class="text-sm text-slate-600 hover:underline mt-1">+ Nuevo cliente</button>
            </div>

            <div id="{{ $idUnico }}_form_nuevo_cliente" class="hidden grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs text-slate-500 mb-1">Nombre</label>
                    <input type="text" name="cliente_nombre" id="{{ $idUnico }}_cliente_nombre" class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                </div>
                <div>
                    <label class="block text-xs text-slate-500 mb-1">CUIT</label>
                    <input type="text" name="cliente_cuit" id="{{ $idUnico }}_cliente_cuit" class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                </div>
                <div>
                    <label class="block text-xs text-slate-500 mb-1">Teléfono</label>
                    <input type="text" name="cliente_telefono" id="{{ $idUnico }}_cliente_telefono" class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                </div>
            </div>

            @if ($empresa->facturacionHabilitada())
                <div id="{{ $idUnico }}_bloque_tipo_factura" class="hidden">
                    <label class="block text-sm font-medium mb-1">Tipo de factura</label>
                    @if ($empresa->esResponsableInscripto())
                        <div class="flex gap-4 text-sm">
                            <label class="flex items-center gap-1">
                                <input type="radio" name="tipo_factura" value="A" @checked($comprobantePredeterminado === 'A')> Factura A
                            </label>
                            <label class="flex items-center gap-1">
                                <input type="radio" name="tipo_factura" value="B" @checked($comprobantePredeterminado !== 'A')> Factura B
                            </label>
                        </div>
                        @if ($puedeCambiarAlicuota)
                            <div class="mt-2">
                                <label for="{{ $idUnico }}_alicuota_iva" class="block text-xs text-slate-500 mb-1">Alícuota de IVA</label>
                                <select id="{{ $idUnico }}_alicuota_iva" name="alicuota_iva" class="rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                                    @foreach (\App\Services\Facturacion\AlicuotaIva::OPCIONES as $valor => $etiqueta)
                                        <option value="{{ $valor }}" @selected(\App\Services\Facturacion\AlicuotaIva::valor((float) $empresa->alicuota_iva_defecto) === $valor)>{{ $etiqueta }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @else
                            <input type="hidden" name="alicuota_iva" value="{{ \App\Services\Facturacion\AlicuotaIva::valor((float) $empresa->alicuota_iva_defecto) }}">
                        @endif
                    @else
                        <p class="text-sm text-slate-600">Factura C</p>
                        <input type="hidden" name="tipo_factura" value="C">
                    @endif
                </div>
            @endif

            @if ($empresa->facturacionHabilitada())
                {{-- Solo se muestra cuando el cliente elegido (o el que se está
                cargando nuevo) todavía no tiene esta condición guardada — ver
                actualizarVisibilidadCondicionIva() más abajo. Si se completa
                acá, ProcesadorDeCobro::cobrar() la graba en el cliente para
                que la próxima venta no la vuelva a pedir. --}}
                <div id="{{ $idUnico }}_bloque_condicion_iva" class="hidden">
                    <label for="{{ $idUnico }}_cliente_condicion_iva" class="block text-sm font-medium mb-1">
                        Condición del cliente frente al IVA
                    </label>
                    <select name="cliente_condicion_iva" id="{{ $idUnico }}_cliente_condicion_iva"
                        class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        <option value="">Sin especificar</option>
                        @foreach (\App\Services\Facturacion\CondicionIva::OPCIONES as $clave => $etiqueta)
                            <option value="{{ $clave }}" @selected($clave === 'consumidor_final')>{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-slate-400 mt-1">Este cliente todavía no la tiene cargada — queda guardada para la próxima vez.</p>
                </div>
            @endif
    </div>
@endunless

<script>
    (function () {
        const prefijo = {{ Js::from($idUnico) }};
        const total = {{ (float) $pedido->total }};
        const ajustes = @json($ajustes);
        const clientes = @json($clientesParaBuscador);
        const fiadoHabilitado = @json($fiadoHabilitado);
        const mpHabilitado = @json($mpHabilitado);

        const $ = (sufijo) => document.getElementById(prefijo + sufijo);

        function formatearMoneda(monto) {
            return '$' + monto.toLocaleString('es-AR', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        }

        function calcularAjustado(monto, medio) {
            if (medio === 'fiado') return monto;
            return monto * (1 + (ajustes[medio] || 0) / 100);
        }

        // --- medios de pago ---
        const toggleDividir = $('_toggle_dividir');
        const pagoSimple = $('_pago_simple');
        const pagoDividido = $('_pago_dividido');
        const selectSimple = $('_medio_pago_simple');
        const inputEfectivo = $('_input_efectivo');
        const inputTarjeta = $('_input_tarjeta');
        const inputTransferencia = $('_input_transferencia');
        const inputMercadopago = $('_input_mercadopago');
        const inputFiado = $('_input_fiado');
        const hiddenEfectivo = $('_monto_efectivo');
        const hiddenTarjeta = $('_monto_tarjeta');
        const hiddenTransferencia = $('_monto_transferencia');
        const hiddenMercadopago = $('_monto_mercadopago');
        const hiddenFiado = $('_monto_fiado');
        const textoRestante = $('_texto_restante');
        const desglose = $('_desglose');
        const formCobro = selectSimple.closest('form');

        // Clave de localStorage para recordar la selección de este carrito
        // puntual (medio de pago, factura, cliente) mientras se arma la
        // venta — ver guardarBorrador()/aplicarBorrador() más abajo.
        const storageKeyBorrador = 'borrador_cobro_' + {{ (int) $pedido->id }};

        let modoDividido = false;

        function actualizarSimple() {
            const medio = selectSimple.value;
            hiddenEfectivo.value = medio === 'efectivo' ? total.toFixed(2) : '';
            hiddenTarjeta.value = medio === 'tarjeta' ? total.toFixed(2) : '';
            hiddenTransferencia.value = medio === 'transferencia' ? total.toFixed(2) : '';
            hiddenMercadopago.value = medio === 'mercadopago' ? total.toFixed(2) : '';
            hiddenFiado.value = medio === 'fiado' ? total.toFixed(2) : '';

            const ajustado = calcularAjustado(total, medio);
            const pct = ajustes[medio];
            const detalle = pct ? ' (' + (pct > 0 ? '+' : '') + pct + '%)' : '';
            desglose.textContent = medio === 'fiado'
                ? 'Queda fiado: ' + formatearMoneda(total) + ' — no se cobra ahora'
                : 'Total a cobrar: ' + formatearMoneda(ajustado) + detalle;

            actualizarVisibilidadCliente();
            guardarBorrador();
        }

        function actualizarDividido() {
            const efectivo = parseFloat(inputEfectivo.value) || 0;
            const tarjeta = parseFloat(inputTarjeta.value) || 0;
            const transferencia = parseFloat(inputTransferencia.value) || 0;
            const mercadopago = inputMercadopago ? (parseFloat(inputMercadopago.value) || 0) : 0;
            const fiado = inputFiado ? (parseFloat(inputFiado.value) || 0) : 0;
            const suma = efectivo + tarjeta + transferencia + mercadopago + fiado;
            const restante = Math.round((total - suma) * 100) / 100;

            hiddenEfectivo.value = efectivo > 0 ? efectivo.toFixed(2) : '';
            hiddenTarjeta.value = tarjeta > 0 ? tarjeta.toFixed(2) : '';
            hiddenTransferencia.value = transferencia > 0 ? transferencia.toFixed(2) : '';
            hiddenMercadopago.value = mercadopago > 0 ? mercadopago.toFixed(2) : '';
            hiddenFiado.value = fiado > 0 ? fiado.toFixed(2) : '';

            if (restante > 0) {
                textoRestante.textContent = 'Restante: ' + formatearMoneda(restante);
                textoRestante.className = 'text-sm font-medium text-slate-600';
            } else if (restante < 0) {
                textoRestante.textContent = 'Te pasaste por ' + formatearMoneda(Math.abs(restante));
                textoRestante.className = 'text-sm font-medium text-red-600';
            } else {
                textoRestante.textContent = 'Total cubierto';
                textoRestante.className = 'text-sm font-medium text-emerald-600';
            }

            const partes = [];
            let totalAjustado = 0;

            [['efectivo', efectivo], ['tarjeta', tarjeta], ['transferencia', transferencia], ['mercadopago', mercadopago]].forEach(function (par) {
                const medio = par[0];
                const monto = par[1];

                if (monto <= 0) {
                    return;
                }

                const ajustado = calcularAjustado(monto, medio);
                totalAjustado += ajustado;
                const pct = ajustes[medio];
                const detalle = pct ? ' (' + (pct > 0 ? '+' : '') + pct + '%)' : '';
                const etiqueta = medio.charAt(0).toUpperCase() + medio.slice(1);
                partes.push(etiqueta + ': ' + formatearMoneda(ajustado) + detalle);
            });

            if (fiado > 0) {
                partes.push('Fiado: ' + formatearMoneda(fiado) + ' (no se cobra ahora)');
            }

            desglose.innerHTML = partes.length
                ? partes.join('<br>') + '<br><strong>Total a cobrar ahora: ' + formatearMoneda(totalAjustado) + '</strong>'
                : '';

            actualizarVisibilidadCliente();
            guardarBorrador();
        }

        // --- modal "con cuánto paga" (solo efectivo, medio simple) ---
        const modalPagoEfectivo = document.getElementById('modal_pago_efectivo');
        const inputRecibidoEfectivo = document.getElementById('modal_pago_efectivo_recibido');
        const textoTotalEfectivo = document.getElementById('modal_pago_efectivo_total');
        const textoVueltoEfectivo = document.getElementById('modal_pago_efectivo_vuelto');
        const btnConfirmarEfectivo = document.getElementById('modal_pago_efectivo_confirmar');
        const btnCancelarEfectivo = document.getElementById('modal_pago_efectivo_cancelar');

        function aplicaModalPagoEfectivo() {
            return !!modalPagoEfectivo && !modoDividido && selectSimple.value === 'efectivo';
        }

        function modalPagoEfectivoVisible() {
            return !!modalPagoEfectivo && !modalPagoEfectivo.classList.contains('hidden');
        }

        function actualizarVueltoEfectivo() {
            const totalAjustado = calcularAjustado(total, 'efectivo');
            const recibido = parseFloat(inputRecibidoEfectivo.value) || 0;
            const vuelto = Math.round((recibido - totalAjustado) * 100) / 100;
            const alcanza = recibido >= totalAjustado;

            textoVueltoEfectivo.textContent = formatearMoneda(alcanza ? vuelto : 0);
            textoVueltoEfectivo.className = 'text-2xl font-semibold ' + (alcanza ? 'text-emerald-600' : 'text-red-600');

            if (btnConfirmarEfectivo) {
                btnConfirmarEfectivo.disabled = !alcanza;
            }
        }

        function abrirModalPagoEfectivo() {
            if (!modalPagoEfectivo) return;

            textoTotalEfectivo.textContent = formatearMoneda(calcularAjustado(total, 'efectivo'));
            inputRecibidoEfectivo.value = '';
            actualizarVueltoEfectivo();

            modalPagoEfectivo.classList.remove('hidden');
            modalPagoEfectivo.classList.add('flex');
            inputRecibidoEfectivo.focus();
        }

        function cerrarModalPagoEfectivo() {
            if (!modalPagoEfectivo) return;
            modalPagoEfectivo.classList.add('hidden');
            modalPagoEfectivo.classList.remove('flex');
        }

        // Dispara la confirmación REAL del formulario — a propósito llama a
        // requestSubmit() directo en vez de simular un click en el botón de
        // "Confirmar Compra": así nunca vuelve a pasar por el listener de
        // ese botón (más abajo), que es el que decide si corresponde abrir
        // este modal. El resto de los chequeos ya existentes (cambios sin
        // guardar, cobro QR) siguen corriendo igual, porque sí escuchan el
        // evento "submit" del form, que esto sí dispara de verdad.
        function confirmarPagoEfectivo() {
            const totalAjustado = calcularAjustado(total, 'efectivo');
            const recibido = parseFloat(inputRecibidoEfectivo.value) || 0;

            if (recibido < totalAjustado) {
                inputRecibidoEfectivo.focus();
                return;
            }

            cerrarModalPagoEfectivo();
            formCobro.requestSubmit();
        }

        if (inputRecibidoEfectivo) {
            inputRecibidoEfectivo.addEventListener('input', actualizarVueltoEfectivo);

            // Este input vive técnicamente adentro del <form> (aunque se
            // vea como una ventana aparte) — sin esto, un Enter suelto
            // (sin Ctrl) dispararía el envío nativo del formulario antes
            // de validar nada. El caso con Ctrl ya lo resuelve el atajo
            // global de más abajo, por eso acá solo se atiende el Enter
            // suelto (si se manejaran los dos acá, Ctrl+Enter terminaría
            // llamando a confirmarPagoEfectivo() dos veces).
            inputRecibidoEfectivo.addEventListener('keydown', function (evento) {
                if (evento.key === 'Enter' && !evento.ctrlKey) {
                    evento.preventDefault();
                    confirmarPagoEfectivo();
                }
            });
        }

        if (btnCancelarEfectivo) {
            btnCancelarEfectivo.addEventListener('click', cerrarModalPagoEfectivo);
        }

        if (btnConfirmarEfectivo) {
            btnConfirmarEfectivo.addEventListener('click', confirmarPagoEfectivo);
        }

        // Intercepta el click en "Confirmar Compra"/"Confirmar cobro" (el
        // botón real de submit, que cada pantalla nombra distinto) — si
        // corresponde, abre el modal en vez de dejar que el form se mande
        // solo. requestSubmit() desde el modal NO dispara este listener de
        // nuevo (no es un click en el botón), así que no hace falta ninguna
        // bandera para "esta vez sí dejar pasar".
        //
        // El botón vive AFUERA de este partial (lo pone la vista que lo
        // incluye, más abajo en el HTML) — buscarlo ya mismo, en medio de
        // este script, no lo encuentra todavía porque el navegador recién
        // va por acá al parsear la página. Se busca recién en
        // DOMContentLoaded, cuando el documento entero (botón incluido) ya
        // está armado.
        document.addEventListener('DOMContentLoaded', function () {
            const btnSubmitCobro = formCobro ? formCobro.querySelector('button[type="submit"]') : null;

            if (btnSubmitCobro) {
                btnSubmitCobro.addEventListener('click', function (evento) {
                    if (aplicaModalPagoEfectivo()) {
                        evento.preventDefault();
                        abrirModalPagoEfectivo();
                    }
                });
            }
        });

        toggleDividir.addEventListener('click', function () {
            modoDividido = !modoDividido;
            pagoSimple.classList.toggle('hidden', modoDividido);
            pagoDividido.classList.toggle('hidden', !modoDividido);
            toggleDividir.textContent = modoDividido ? 'Pagar con un solo medio' : 'Dividir en varios medios';

            if (modoDividido) {
                inputEfectivo.value = '';
                inputTarjeta.value = '';
                inputTransferencia.value = '';
                if (inputMercadopago) inputMercadopago.value = '';
                if (inputFiado) inputFiado.value = '';
                actualizarDividido();
            } else {
                actualizarSimple();
            }
        });

        selectSimple.addEventListener('change', actualizarSimple);
        [inputEfectivo, inputTarjeta, inputTransferencia].forEach(function (input) {
            input.addEventListener('input', actualizarDividido);
        });
        if (inputMercadopago) {
            inputMercadopago.addEventListener('input', actualizarDividido);
        }
        if (inputFiado) {
            inputFiado.addEventListener('input', actualizarDividido);
        }

        // --- comprobante / cliente / factura ---
        const selectComprobante = $('_tipo_comprobante');
        const bloqueCliente = $('_bloque_cliente');
        const bloqueTipoFactura = $('_bloque_tipo_factura');
        const bloqueCondicionIva = $('_bloque_condicion_iva');
        const notaCliente = $('_nota_cliente');

        function actualizarVisibilidadCliente() {
            if (!bloqueCliente) return;

            const esFactura = selectComprobante && selectComprobante.value === 'factura';
            const montoFiadoActual = parseFloat(hiddenFiado.value) || 0;

            if (bloqueTipoFactura) {
                bloqueTipoFactura.classList.toggle('hidden', !esFactura);
            }

            if (notaCliente) {
                if (esFactura && montoFiadoActual > 0) {
                    notaCliente.textContent = 'Obligatorio (vas a facturar y fiar a la vez). Para Factura A siempre hace falta CUIT.';
                } else if (montoFiadoActual > 0) {
                    notaCliente.textContent = 'Obligatorio: elegí o cargá el cliente que va a quedar debiendo esta plata (con solo el nombre alcanza, salvo que sea Factura A).';
                } else if (esFactura) {
                    notaCliente.textContent = 'Obligatorio para Factura A (con CUIT). Para B/C, dejalo vacío para facturar a Consumidor Final.';
                } else {
                    notaCliente.textContent = 'Opcional: elegí un cliente existente o cargá uno nuevo con solo el nombre.';
                }
            }

            actualizarVisibilidadCondicionIva();
        }

        // Se consultan los elementos con $() en cada llamada (en vez de
        // guardarlos en una const acá arriba) porque esta función se dispara
        // desde actualizarVisibilidadCliente() ya en el primer render
        // (actualizarSimple() más abajo), antes de que existan las consts de
        // la sección "buscador de cliente" más adelante en este mismo script.
        function actualizarVisibilidadCondicionIva() {
            if (!bloqueCondicionIva) return;

            const esFactura = selectComprobante && selectComprobante.value === 'factura';
            const campoCliente = $('_cliente_id');
            const clienteIdActual = campoCliente ? campoCliente.value : '';
            const formNuevo = $('_form_nuevo_cliente');
            const nuevoClienteVisible = !!formNuevo && !formNuevo.classList.contains('hidden');

            let faltaCondicion = false;

            if (nuevoClienteVisible) {
                // Un cliente recién cargado nunca tiene esto guardado todavía.
                faltaCondicion = true;
            } else if (clienteIdActual) {
                const clienteSeleccionado = clientes.find(function (c) { return String(c.id) === String(clienteIdActual); });
                faltaCondicion = !!clienteSeleccionado && !clienteSeleccionado.condicion_iva;
            }

            const mostrar = esFactura && faltaCondicion;
            bloqueCondicionIva.classList.toggle('hidden', !mostrar);

            if (!mostrar) {
                // Al cargar la página esto corre una vez antes de que se
                // elija "Factura" o un cliente — si acá se reseteara a ''
                // (vacío), pisaría el "Consumidor Final" que ya viene
                // marcado por defecto en el HTML, y el desplegable quedaría
                // en "Sin especificar" la primera vez que se muestre de
                // verdad. Por eso el valor de reposo es el mismo default.
                const select = $('_cliente_condicion_iva');
                if (select) select.value = 'consumidor_final';
            }
        }

        // Se lee ANTES de actualizarSimple() porque esa llamada (como
        // cualquier otra que cambia el medio/comprobante) ya guarda su
        // propio estado por defecto — si se leyera después, pisaría el
        // borrador real con los valores iniciales antes de poder usarlo.
        const borradorLeido = leerBorrador();

        actualizarSimple();

        if (selectComprobante) {
            selectComprobante.addEventListener('change', actualizarVisibilidadCliente);
        }

        // --- buscador de cliente ---
        const inputCliente = $('_buscador_cliente');
        const hiddenCliente = $('_cliente_id');
        const listaClientes = $('_resultados_cliente');
        const toggleNuevoCliente = $('_toggle_nuevo_cliente');
        const formNuevoCliente = $('_form_nuevo_cliente');

        if (inputCliente) {
            let resultadosCliente = [];
            let indiceActivoCliente = -1;

            function renderizarClientes() {
                listaClientes.innerHTML = '';

                if (resultadosCliente.length === 0) {
                    listaClientes.classList.add('hidden');
                    return;
                }

                resultadosCliente.forEach(function (cliente, indice) {
                    const li = document.createElement('li');
                    li.textContent = cliente.nombre + (cliente.cuit ? ' (' + cliente.cuit + ')' : '');
                    li.className = 'px-3 py-2 text-sm cursor-pointer' + (indice === indiceActivoCliente ? ' bg-slate-100' : '');
                    li.addEventListener('mousedown', function (evento) {
                        evento.preventDefault();
                        seleccionarCliente(cliente);
                    });
                    listaClientes.appendChild(li);
                });

                listaClientes.classList.remove('hidden');
            }

            function seleccionarCliente(cliente) {
                hiddenCliente.value = cliente.id;
                inputCliente.value = cliente.nombre + (cliente.cuit ? ' (' + cliente.cuit + ')' : '');
                resultadosCliente = [];
                indiceActivoCliente = -1;
                renderizarClientes();
                actualizarVisibilidadCondicionIva();
                guardarBorrador();
            }

            inputCliente.addEventListener('input', function () {
                hiddenCliente.value = '';
                const texto = inputCliente.value.trim().toLowerCase();
                indiceActivoCliente = -1;

                resultadosCliente = texto === '' ? [] : clientes.filter(function (cliente) {
                    return cliente.nombre.toLowerCase().includes(texto) || (cliente.cuit && cliente.cuit.toLowerCase().includes(texto));
                }).slice(0, 8);

                renderizarClientes();
                actualizarVisibilidadCondicionIva();
            });

            inputCliente.addEventListener('keydown', function (evento) {
                if (evento.key === 'Enter') {
                    // Mismo criterio que el buscador de productos: resaltado
                    // con flechas, o único resultado posible, se selecciona.
                    // Ambiguo (0 o 2+ sin resaltar) no hace nada.
                    const elegido = indiceActivoCliente >= 0
                        ? resultadosCliente[indiceActivoCliente]
                        : (resultadosCliente.length === 1 ? resultadosCliente[0] : null);

                    evento.preventDefault();

                    if (elegido) {
                        seleccionarCliente(elegido);
                    }

                    return;
                }

                if (resultadosCliente.length === 0) {
                    return;
                }

                if (evento.key === 'ArrowDown') {
                    evento.preventDefault();
                    indiceActivoCliente = (indiceActivoCliente + 1) % resultadosCliente.length;
                    renderizarClientes();
                } else if (evento.key === 'ArrowUp') {
                    evento.preventDefault();
                    indiceActivoCliente = (indiceActivoCliente - 1 + resultadosCliente.length) % resultadosCliente.length;
                    renderizarClientes();
                }
            });

            inputCliente.addEventListener('blur', function () {
                setTimeout(function () {
                    resultadosCliente = [];
                    renderizarClientes();
                }, 100);
            });
        }

        if (toggleNuevoCliente) {
            toggleNuevoCliente.addEventListener('click', function () {
                const visible = !formNuevoCliente.classList.contains('hidden');
                formNuevoCliente.classList.toggle('hidden', visible);
                toggleNuevoCliente.textContent = visible ? '+ Nuevo cliente' : 'Buscar cliente existente';

                if (!visible) {
                    hiddenCliente.value = '';
                    inputCliente.value = '';
                }

                actualizarVisibilidadCondicionIva();
                guardarBorrador();
            });
        }

        // --- atajos de teclado: Ctrl+E/Ctrl+M eligen el medio, Ctrl+Enter confirma ---
        function elegirMedioSimple(medio) {
            if (modoDividido) {
                // Mismo efecto que tocar "Pagar con un solo medio".
                modoDividido = false;
                pagoSimple.classList.remove('hidden');
                pagoDividido.classList.add('hidden');
                toggleDividir.textContent = 'Dividir en varios medios';
            }

            selectSimple.value = medio;
            actualizarSimple();
        }

        // No alcanza con exigir que el foco esté DENTRO del form de cobro:
        // en Carritos, el buscador de productos vive en su propio form
        // aparte (form_agregar_producto), separado del de cobro, y los
        // atajos tienen que funcionar igual escribiendo ahí. Lo que
        // realmente hay que evitar es interferir con OTRO modal abierto en
        // la misma página (ej. "Abrir caja", que tiene su propia nota y su
        // propio submit) — eso sí se detecta mirando si el foco está
        // adentro de algún <div id="modal_..."> que esté visible.
        function dentroDeOtroModalAbierto(elemento) {
            const modal = elemento && elemento.closest ? elemento.closest('[id^="modal_"]') : null;
            return !!modal && !modal.classList.contains('hidden');
        }

        document.addEventListener('keydown', function (evento) {
            if (!evento.ctrlKey || evento.altKey || evento.shiftKey) {
                return;
            }

            const tecla = evento.key.toLowerCase();

            // Si el modal de "con cuánto paga" ya está abierto, Ctrl+Enter
            // confirma DESDE AHÍ — se chequea antes que nada (incluso antes
            // del guard de "otro modal" de abajo, que si no lo bloquearía,
            // porque este modal también se llama "modal_...").
            if (tecla === 'enter' && modalPagoEfectivoVisible()) {
                evento.preventDefault();
                confirmarPagoEfectivo();
                return;
            }

            if (dentroDeOtroModalAbierto(document.activeElement)) {
                return;
            }

            if (tecla === 'e') {
                evento.preventDefault();
                elegirMedioSimple('efectivo');
            } else if (tecla === 'm' && mpHabilitado) {
                // Si la empresa no tiene Mercado Pago habilitado, la opción
                // ni existe en el <select> — no hay nada que elegir.
                evento.preventDefault();
                elegirMedioSimple('mercadopago');
            } else if (tecla === 'enter') {
                evento.preventDefault();

                if (aplicaModalPagoEfectivo()) {
                    abrirModalPagoEfectivo();
                    return;
                }

                // requestSubmit() (no submit()) para que el listener de
                // modal-cobro-qr.blade.php, que escucha el evento "submit"
                // de este mismo form, lo siga interceptando igual que con
                // un click normal en "Confirmar cobro".
                selectSimple.closest('form')?.requestSubmit();
            }
        });

        // --- borrador: recordar la selección mientras se arma el carrito ---
        // Vive en localStorage (no en el servidor): es puramente un estado
        // de UI, no hace falta una columna nueva en la base para esto. Se
        // guarda por pedido.id, así que nunca se mezcla con otro carrito.
        // No hace falta borrarlo a mano cuando la venta se confirma: una vez
        // que el pedido deja de ser un carrito vigente (cobrado, programado
        // o cancelado), CarritoController ya redirige lejos de esta página
        // antes de que este script vuelva a cargar — el borrador queda
        // inerte, nunca se vuelve a leer. La única limpieza explícita que
        // hace falta es la de "Cancelar carrito" (ver carritos/show.blade.php,
        // que sí puede volver a mostrar esta misma pantalla antes) y la del
        // pago QR aprobado (ver el evento "cobro:confirmado" más abajo).
        function leerBorrador() {
            try {
                const guardado = localStorage.getItem(storageKeyBorrador);
                return guardado ? JSON.parse(guardado) : null;
            } catch (e) {
                return null;
            }
        }

        function guardarBorrador() {
            try {
                const tipoFacturaInput = formCobro ? formCobro.querySelector('input[name="tipo_factura"]:checked') : null;
                const selectCondicionIva = $('_cliente_condicion_iva');

                localStorage.setItem(storageKeyBorrador, JSON.stringify({
                    tipoComprobante: selectComprobante ? selectComprobante.value : null,
                    modoDividido: modoDividido,
                    medioSimple: selectSimple.value,
                    montos: {
                        efectivo: inputEfectivo.value,
                        tarjeta: inputTarjeta.value,
                        transferencia: inputTransferencia.value,
                        mercadopago: inputMercadopago ? inputMercadopago.value : '',
                        fiado: inputFiado ? inputFiado.value : '',
                    },
                    clienteId: hiddenCliente ? hiddenCliente.value : '',
                    clienteTexto: inputCliente ? inputCliente.value : '',
                    nuevoClienteVisible: formNuevoCliente ? !formNuevoCliente.classList.contains('hidden') : false,
                    clienteNombre: $('_cliente_nombre') ? $('_cliente_nombre').value : '',
                    clienteCuit: $('_cliente_cuit') ? $('_cliente_cuit').value : '',
                    clienteTelefono: $('_cliente_telefono') ? $('_cliente_telefono').value : '',
                    tipoFactura: tipoFacturaInput ? tipoFacturaInput.value : null,
                    condicionIva: selectCondicionIva ? selectCondicionIva.value : null,
                }));
            } catch (e) {
                // Almacenamiento bloqueado (modo privado, cuota llena, etc.)
                // — el formulario sigue funcionando igual, solo no recuerda
                // nada entre recargas.
            }
        }

        function aplicarBorrador(estado) {
            if (estado.tipoComprobante && selectComprobante) {
                selectComprobante.value = estado.tipoComprobante;
            }

            if (estado.modoDividido) {
                modoDividido = true;
                pagoSimple.classList.add('hidden');
                pagoDividido.classList.remove('hidden');
                toggleDividir.textContent = 'Pagar con un solo medio';

                if (estado.montos) {
                    inputEfectivo.value = estado.montos.efectivo || '';
                    inputTarjeta.value = estado.montos.tarjeta || '';
                    inputTransferencia.value = estado.montos.transferencia || '';
                    if (inputMercadopago) inputMercadopago.value = estado.montos.mercadopago || '';
                    if (inputFiado) inputFiado.value = estado.montos.fiado || '';
                }

                actualizarDividido();
            } else if (estado.medioSimple) {
                selectSimple.value = estado.medioSimple;
                actualizarSimple();
            }

            if (estado.nuevoClienteVisible && formNuevoCliente) {
                formNuevoCliente.classList.remove('hidden');
                if (toggleNuevoCliente) toggleNuevoCliente.textContent = 'Buscar cliente existente';

                const campoNombre = $('_cliente_nombre');
                const campoCuit = $('_cliente_cuit');
                const campoTelefono = $('_cliente_telefono');
                if (campoNombre) campoNombre.value = estado.clienteNombre || '';
                if (campoCuit) campoCuit.value = estado.clienteCuit || '';
                if (campoTelefono) campoTelefono.value = estado.clienteTelefono || '';
            } else if (estado.clienteId && hiddenCliente) {
                // Se vuelve a buscar en la lista actual (no se confía ciego en
                // lo guardado) por si el cliente se desactivó mientras tanto.
                const clienteGuardado = clientes.find(function (c) { return String(c.id) === String(estado.clienteId); });

                if (clienteGuardado) {
                    hiddenCliente.value = clienteGuardado.id;
                    inputCliente.value = estado.clienteTexto || clienteGuardado.nombre;
                }
            }

            if (estado.tipoFactura && formCobro) {
                const radio = formCobro.querySelector('input[name="tipo_factura"][value="' + estado.tipoFactura + '"]');
                if (radio) radio.checked = true;
            }

            actualizarVisibilidadCliente();

            if (estado.condicionIva) {
                const selectCondicionIva = $('_cliente_condicion_iva');
                if (selectCondicionIva && bloqueCondicionIva && !bloqueCondicionIva.classList.contains('hidden')) {
                    selectCondicionIva.value = estado.condicionIva;
                }
            }

            guardarBorrador();
        }

        if (borradorLeido) {
            aplicarBorrador(borradorLeido);
        }

        if (formCobro) {
            formCobro.addEventListener('input', guardarBorrador);
            formCobro.addEventListener('change', guardarBorrador);

            // Lo dispara modal-cobro-qr.blade.php justo antes de redirigir
            // por un pago ya aprobado — ahí sí hay que limpiar: a diferencia
            // de cobrar/programar normal, cancelar un cobro QR deja el
            // carrito intacto para reintentar, así que no alcanza con el
            // razonamiento de "la página ya no se vuelve a cargar".
            formCobro.addEventListener('cobro:confirmado', function () {
                try {
                    localStorage.removeItem(storageKeyBorrador);
                } catch (e) {}
            });
        }
    })();
</script>
