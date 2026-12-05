@extends('layouts.app')

@section('titulo', 'Carrito')

@section('contenido')
    <div class="mb-4 flex gap-2 flex-wrap items-center">
        <form method="POST" action="{{ route('carritos.renombrar', $pedido) }}" class="flex items-center gap-1 rounded bg-slate-900 pl-3 pr-1.5 py-1">
            @csrf
            @method('PUT')
            <input type="text" name="cliente_nombre" value="{{ $pedido->cliente_nombre }}" placeholder="Nombre del cliente" maxlength="255"
                class="bg-transparent text-white text-sm placeholder-slate-400 border-0 p-0 w-32 focus:ring-0 focus:outline-none">
            <button type="submit" title="Guardar nombre" class="text-slate-300 hover:text-white text-sm leading-none px-1">✓</button>
        </form>
        @foreach ($otrosCarritos as $otro)
            <a href="{{ route('carritos.show', $otro) }}" class="rounded px-3 py-1.5 text-sm bg-white border border-slate-200 text-slate-600 hover:border-slate-400">
                {{ $otro->cliente_nombre ?: 'Carrito #'.$otro->id }}
            </a>
        @endforeach
        @if (auth()->user()->empresa->permite_multiples_carritos)
            <form method="POST" action="{{ route('carritos.store') }}">
                @csrf
                <button type="submit" title="Agregar otro carrito"
                    class="w-8 h-8 flex items-center justify-center rounded text-base font-semibold bg-white border border-slate-200 text-slate-600 hover:border-slate-400">
                    +
                </button>
            </form>
        @endif

        {{-- Solo para quien puede cobrar (cajero_vendedor) y todavía no abrió
        su caja hoy — un vendedor puro no tiene caja que abrir. Para cerrar
        hay que ir a "Mi caja": ahí se ve el detalle de lo cobrado antes de
        declarar el cierre, no es un atajo de un solo paso como abrir. --}}
        @if (in_array(auth()->user()->role, ['admin', 'cajero_vendedor']) && ! auth()->user()->cajaAbierta())
            <button type="button" id="btn_abrir_caja_carritos"
                class="rounded px-3 py-1.5 text-sm bg-emerald-600 hover:bg-emerald-700 text-white">
                Abrir caja
            </button>
        @endif
    </div>

    <div class="bg-white rounded-lg shadow overflow-hidden mb-4">
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-slate-500 text-left">
                <tr>
                    <th class="px-4 py-2 font-medium">Producto</th>
                    <th class="px-4 py-2 font-medium">Cantidad{{ $puedeCambiarPrecio ? ' / Precio' : '' }}</th>
                    <th class="px-4 py-2 font-medium text-right">Subtotal</th>
                    <th class="px-4 py-2 font-medium"></th>
                </tr>
            </thead>
            <tbody class="divide-y">
                @forelse ($pedido->items as $item)
                    <tr>
                        <td class="px-4 py-2">
                            {{ $item->nombre_producto }}
                            @if ($item->producto?->esPorPeso())
                                <span class="block text-xs text-amber-600">
                                    Pesado{{ $item->peso_kg !== null ? ': '.number_format((float) $item->peso_kg, 3, ',', '.').' kg' : '' }}
                                    — ${{ number_format($item->precio_original, 2, ',', '.') }} el kg
                                </span>
                            @elseif ($item->tienePrecioEspecial())
                                <span class="block text-xs text-amber-600">
                                    Precio especial (catálogo: ${{ number_format($item->precio_original, 2, ',', '.') }})
                                </span>
                            @elseif ($item->tienePrecioPorCantidad())
                                @php $tramo = $item->producto?->precioParaCantidad($item->cantidad); @endphp
                                @if ($tramo && $tramo['cantidad_minima'])
                                    <span class="block text-xs text-sky-600">
                                        Precio por cantidad desde {{ $tramo['cantidad_minima'] }} unidades (catálogo: ${{ number_format($item->precio_original, 2, ',', '.') }})
                                    </span>
                                @endif
                            @endif
                        </td>
                        <td class="px-4 py-2">
                            <form method="POST" action="{{ route('carritos.items.update', [$pedido, $item]) }}" class="flex items-center gap-2">
                                @csrf
                                @method('PUT')
                                @if ($item->producto?->esPorPeso())
                                    <input type="hidden" name="cantidad" value="1">
                                    <input type="number" name="peso_kg" value="{{ $item->peso_kg }}" placeholder="Kilos"
                                        data-valor-guardado="{{ $item->peso_kg }}" step="0.001" min="0.001"
                                        class="item-peso w-20 rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                                    <input type="number" name="precio_unitario" value="{{ $item->precio_unitario }}"
                                        data-valor-guardado="{{ $item->precio_unitario }}" step="0.01" min="0.01" required
                                        class="item-precio w-28 rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                                @else
                                    <input type="number" name="cantidad" value="{{ $item->cantidad }}" data-valor-guardado="{{ $item->cantidad }}" min="1"
                                        class="item-cantidad w-16 rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                                    @if ($puedeCambiarPrecio)
                                        <input type="number" name="precio_unitario"
                                            value="{{ $item->precio_manual ? $item->precio_unitario : '' }}"
                                            data-valor-guardado="{{ $item->precio_manual ? $item->precio_unitario : '' }}"
                                            placeholder="Auto: ${{ number_format($item->precio_unitario, 2, ',', '.') }}" step="0.01" min="0"
                                            class="item-precio w-28 rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                                    @endif
                                @endif
                                <button type="submit" class="text-xs text-slate-500 hover:underline whitespace-nowrap">Actualizar</button>
                            </form>
                        </td>
                        <td class="px-4 py-2 text-right">${{ number_format($item->subtotal, 2, ',', '.') }}</td>
                        <td class="px-4 py-2 text-right">
                            <form method="POST" action="{{ route('carritos.items.destroy', [$pedido, $item]) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-sm text-red-600 hover:underline">Quitar</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-6 text-center text-slate-500">Todavía no agregaste productos.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow p-4 mb-4">
        <form id="form_agregar_producto" method="POST" action="{{ route('carritos.items.store', $pedido) }}" class="flex flex-wrap items-end gap-3"
            data-puede-cambiar-precio="{{ $puedeCambiarPrecio ? '1' : '0' }}">
            @csrf
            <div class="relative flex-1 min-w-[220px]">
                <label for="buscador_producto" class="block text-sm font-medium mb-1">Producto</label>
                <input type="text" id="buscador_producto" autocomplete="off" autofocus placeholder="Escribí para buscar..."
                    class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                <input type="hidden" name="producto_id" id="producto_id_seleccionado">
                <ul id="resultados_producto" class="hidden absolute z-10 mt-1 w-full max-h-60 overflow-auto rounded border border-slate-200 bg-white shadow-lg"></ul>
            </div>
            <div id="campo_cantidad">
                <label for="cantidad" class="block text-sm font-medium mb-1">Cantidad</label>
                <input id="cantidad" name="cantidad" type="number" min="1" value="1" required
                    class="w-20 rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
            </div>
            <div id="campo_precio_unitario" class="{{ $puedeCambiarPrecio ? '' : 'hidden' }}">
                <label id="label_precio_unitario" for="precio_unitario" class="block text-sm font-medium mb-1">Precio especial</label>
                <input id="precio_unitario" name="precio_unitario" type="number" step="0.01" min="0" placeholder="Catálogo"
                    class="w-28 rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                <p id="ayuda_precio_kg" class="hidden text-xs text-slate-500 mt-1"></p>
            </div>
            <div id="campo_peso_kg" class="hidden">
                <label for="peso_kg" class="block text-sm font-medium mb-1">Kilos</label>
                <input id="peso_kg" name="peso_kg" type="number" step="0.001" min="0.001" placeholder="Opcional"
                    class="w-20 rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
            </div>
            <button type="submit" class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                Agregar
            </button>
        </form>
    </div>

    @if ($vozVentaDisponible)
        <div class="bg-white rounded-lg shadow p-4 mb-4" id="panel_voz">
            <div class="flex items-center justify-between mb-2">
                <p class="font-medium">Cargar por voz</p>
                <button type="button" id="btn_voz_grabar" class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                    🎤 Grabar
                </button>
            </div>

            <div id="voz_transcripcion_wrap" class="hidden space-y-2">
                <label for="voz_transcripcion" class="block text-sm font-medium">Lo que se escuchó (editable antes de interpretar)</label>
                <textarea id="voz_transcripcion" rows="2" class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500"></textarea>
                <div class="flex gap-2">
                    <button type="button" id="btn_voz_interpretar" class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                        Interpretar
                    </button>
                    <button type="button" id="btn_voz_cancelar" class="text-sm text-slate-500 hover:underline">Cancelar</button>
                </div>
            </div>

            <p id="voz_error" class="hidden text-sm text-red-600 mt-2"></p>

            <div id="voz_revision" class="hidden mt-4 space-y-3">
                <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-left text-xs text-slate-500 border-b">
                        <tr>
                            <th class="py-1 pr-2 font-medium">Se dijo</th>
                            <th class="py-1 pr-2 font-medium">Producto</th>
                            <th class="py-1 pr-2 font-medium">Cantidad / Kilos</th>
                            <th class="py-1 pr-2 font-medium">Precio</th>
                            <th class="py-1"></th>
                        </tr>
                    </thead>
                    <tbody id="voz_filas" class="divide-y"></tbody>
                </table>
                </div>
                <button type="button" id="btn_voz_agregar" class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                    Agregar al carrito
                </button>
            </div>

            <form id="form_voz_lote" method="POST" action="{{ route('carritos.items.storeLote', $pedido) }}" class="hidden">
                @csrf
                <div id="voz_inputs_ocultos"></div>
            </form>
        </div>
    @endif

    <div class="bg-white rounded-lg shadow p-4 mb-4 flex items-center justify-end">
        <p class="text-lg font-semibold">Total: ${{ number_format($pedido->total, 2, ',', '.') }}</p>
    </div>

    <div class="bg-white rounded-lg shadow p-4 flex flex-wrap items-start justify-between gap-4">
        <form method="POST" action="{{ route('carritos.cerrar', $pedido) }}" id="form_cerrar_carrito" class="flex-1 min-w-[280px]">
            @csrf
            <div class="flex flex-wrap items-end gap-3 mb-4">
                <div>
                    <label for="destino" class="block text-sm font-medium mb-1">Cerrar carrito</label>
                    <select id="destino" name="destino" required
                        onchange="document.getElementById('fecha_programada_wrap').classList.toggle('hidden', this.value !== 'programado'); document.getElementById('cobro_wrap')?.classList.toggle('hidden', this.value !== 'inmediato')"
                        class="rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        @if (in_array(auth()->user()->role, ['admin', 'cajero_vendedor']))
                            <option value="inmediato">Cobrar ahora</option>
                        @else
                            <option value="inmediato">Para ahora (va a caja)</option>
                        @endif
                        <option value="programado">Para otro día</option>
                    </select>
                </div>
                <div id="fecha_programada_wrap" class="hidden">
                    <label for="fecha_programada" class="block text-sm font-medium mb-1">Fecha</label>
                    <input type="date" id="fecha_programada" name="fecha_programada"
                        class="rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                </div>
            </div>

            @if (in_array(auth()->user()->role, ['admin', 'cajero_vendedor']))
                <div id="cobro_wrap" class="max-w-xl mb-4">
                    @include('partials.formulario-cobro', ['pedido' => $pedido, 'empresa' => $empresa, 'clientes' => $clientes, 'puedeCambiarAlicuota' => auth()->user()->puedeCambiarAlicuotaIva()])
                </div>
            @endif

            <button type="submit" class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                Confirmar Compra
            </button>
        </form>

        <form method="POST" action="{{ route('carritos.cancelar', $pedido) }}" id="form_cancelar_carrito">
            @csrf
            <button type="submit" class="rounded px-4 py-2 text-sm font-medium text-red-600 hover:underline">
                Cancelar carrito
            </button>
        </form>
    </div>

    <script>
        (function () {
            const urlBuscarProducto = {{ Js::from(route('carritos.buscarProducto')) }};
            const urlBuscarCodigoBalanza = {{ Js::from(route('carritos.buscarCodigoBalanza')) }};

            const input = document.getElementById('buscador_producto');
            const hidden = document.getElementById('producto_id_seleccionado');
            const lista = document.getElementById('resultados_producto');
            const cantidadInput = document.getElementById('cantidad');
            const campoCantidad = document.getElementById('campo_cantidad');
            const campoPrecioUnitario = document.getElementById('campo_precio_unitario');
            const labelPrecioUnitario = document.getElementById('label_precio_unitario');
            const inputPrecioUnitario = document.getElementById('precio_unitario');
            const ayudaPrecioKg = document.getElementById('ayuda_precio_kg');
            const campoPesoKg = document.getElementById('campo_peso_kg');
            const inputPesoKg = document.getElementById('peso_kg');

            // Acá empieza siempre la próxima venta — reforzado a mano
            // además del atributo autofocus del HTML, porque después de
            // cobrar (redirect a carritos.index -> carritos.show de un
            // carrito nuevo) el foco no siempre termina quedando ahí solo.
            input.focus();
            const form = document.getElementById('form_agregar_producto');
            const puedeCambiarPrecio = form.dataset.puedeCambiarPrecio === '1';

            // Un producto "por peso" (unidad = kg) ya viene con el precio
            // final calculado por una balanza — no tiene sentido pedir
            // cantidad, se pide directamente ese precio total. El campo
            // precio_unitario pasa a estar siempre visible y obligatorio
            // para este caso puntual, sin importar el permiso de "cambiar
            // precio de venta" (no es una excepción al precio, es la única
            // forma de vender este producto).
            function aplicarModoProducto(producto) {
                const esPorPeso = !!(producto && producto.es_por_peso);

                campoCantidad.classList.toggle('hidden', esPorPeso);
                campoPrecioUnitario.classList.toggle('hidden', ! esPorPeso && ! puedeCambiarPrecio);
                campoPesoKg.classList.toggle('hidden', ! esPorPeso);

                if (esPorPeso) {
                    cantidadInput.value = 1;
                    labelPrecioUnitario.textContent = 'Precio';
                    inputPrecioUnitario.placeholder = 'Total ya pesado';
                    inputPrecioUnitario.required = true;
                    inputPrecioUnitario.value = '';
                    inputPesoKg.value = '';
                    ayudaPrecioKg.textContent = 'Precio por kg: $' + formatearPrecio(producto.precio);
                    ayudaPrecioKg.classList.remove('hidden');
                } else {
                    labelPrecioUnitario.textContent = 'Precio especial';
                    inputPrecioUnitario.placeholder = 'Catálogo';
                    inputPrecioUnitario.required = false;
                    ayudaPrecioKg.classList.add('hidden');
                }
            }

            let resultados = [];
            let indiceActivo = -1;
            let timerDebounce = null;
            let idPeticion = 0;

            function formatearPrecio(precio) {
                return precio.toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            // Búsqueda en el servidor en vez de filtrar un catálogo entero ya
            // cargado en la página — con empresas de varios miles de
            // productos, mandar todo el catálogo en cada carga de esta
            // pantalla pesaba varios cientos de KB. idPeticion descarta la
            // respuesta si para cuando llega ya se tipeó algo más nuevo.
            function buscarEnServidor(texto) {
                const miId = ++idPeticion;

                return fetch(urlBuscarProducto + '?q=' + encodeURIComponent(texto), {
                    headers: { 'Accept': 'application/json' },
                })
                    .then((respuesta) => respuesta.json())
                    .then((datos) => (miId === idPeticion ? datos : null))
                    .catch(() => null);
            }

            // Código "con peso o precio embebido" de balanza (ver
            // Configuración → Lector de balanza) — si la empresa no lo
            // configuró, o el texto no matchea el patrón, el servidor
            // devuelve encontrado:false y acá seguimos con la búsqueda de
            // siempre como si esto no existiera.
            function buscarCodigoBalanza(codigo) {
                return fetch(urlBuscarCodigoBalanza + '?codigo=' + encodeURIComponent(codigo), {
                    headers: { 'Accept': 'application/json' },
                })
                    .then((respuesta) => respuesta.json())
                    .catch(() => ({ encontrado: false }));
            }

            // A diferencia de seleccionar() (que solo marca el producto y
            // deja que el cajero confirme), acá no hay nada más que
            // decidir: el código ya trae el producto Y el precio exactos
            // calculados por la balanza, así que se agrega derecho al
            // carrito — mismo camino que un producto "por peso" cargado a
            // mano (cantidad=1, precio_unitario tal cual).
            function agregarPorBalanza(datos) {
                hidden.value = datos.producto_id;
                input.value = datos.nombre;
                cantidadInput.value = 1;
                inputPrecioUnitario.value = datos.precio;
                inputPesoKg.value = datos.peso_kg ?? '';
                resultados = [];
                indiceActivo = -1;
                renderizar();
                form.requestSubmit();
            }

            function renderizar() {
                lista.innerHTML = '';

                if (resultados.length === 0) {
                    lista.classList.add('hidden');
                    return;
                }

                resultados.forEach(function (producto, indice) {
                    const li = document.createElement('li');
                    li.textContent = producto.nombre + (producto.codigo ? ' (' + producto.codigo + ')' : '') + ' — $' + formatearPrecio(producto.precio);
                    li.className = 'px-3 py-2 text-sm cursor-pointer' + (indice === indiceActivo ? ' bg-slate-100' : '');
                    li.addEventListener('mousedown', function (evento) {
                        evento.preventDefault();
                        seleccionar(producto);
                    });
                    lista.appendChild(li);
                });

                lista.classList.remove('hidden');
            }

            function seleccionar(producto) {
                hidden.value = producto.id;
                input.value = producto.nombre;
                resultados = [];
                indiceActivo = -1;
                renderizar();
                aplicarModoProducto(producto);

                if (producto.es_por_peso) {
                    inputPrecioUnitario.focus();
                } else if (cantidadInput) {
                    cantidadInput.focus();
                    cantidadInput.select();
                }
            }

            input.addEventListener('input', function () {
                hidden.value = '';
                const texto = input.value.trim();
                indiceActivo = -1;
                aplicarModoProducto(null);
                clearTimeout(timerDebounce);

                if (texto === '') {
                    resultados = [];
                    renderizar();
                    return;
                }

                // Debounce corto: no dispara una búsqueda por cada letra
                // tipeada, solo cuando se deja de escribir un instante.
                timerDebounce = setTimeout(function () {
                    buscarEnServidor(texto).then(function (datos) {
                        if (datos === null) {
                            return;
                        }

                        resultados = datos;
                        renderizar();
                    });
                }, 200);
            });

            input.addEventListener('keydown', function (evento) {
                if (evento.key === 'Enter') {
                    const texto = input.value.trim();

                    if (texto === '') {
                        return;
                    }

                    evento.preventDefault();
                    clearTimeout(timerDebounce);

                    // Nunca se agrega solo al carrito acá: este Enter busca y
                    // selecciona el producto, salta el foco a Cantidad (o a
                    // Precio si es por peso) — recién un segundo Enter ahí
                    // (submit nativo del form) lo agrega.
                    function buscarYSeleccionar() {
                        buscarEnServidor(texto).then(function (datos) {
                            if (datos === null) {
                                return;
                            }

                            resultados = datos;

                            // Coincidencia exacta de código (lector de código de barras o el
                            // código completo tipeado a mano) tiene prioridad sobre lo
                            // resaltado en la lista — el servidor ya la devuelve primera.
                            const texto_min = texto.toLowerCase();
                            const productoEscaneado = resultados.find(function (producto) {
                                return producto.codigo && producto.codigo.toLowerCase() === texto_min;
                            });

                            const elegido = productoEscaneado
                                || (indiceActivo >= 0 ? resultados[indiceActivo] : (resultados.length === 1 ? resultados[0] : null));

                            if (elegido) {
                                seleccionar(elegido);
                            } else {
                                renderizar();
                            }
                        });
                    }

                    // Un código de 13 dígitos puede ser de balanza — se
                    // consulta primero; si no matchea nada (empresa sin
                    // configurar, o un código de producto normal que
                    // casualmente tiene 13 dígitos), sigue con la búsqueda
                    // de siempre, sin ninguna diferencia visible.
                    if (/^\d{13}$/.test(texto)) {
                        buscarCodigoBalanza(texto).then(function (datos) {
                            if (datos && datos.encontrado) {
                                agregarPorBalanza(datos);

                                return;
                            }

                            buscarYSeleccionar();
                        });

                        return;
                    }

                    buscarYSeleccionar();

                    return;
                }

                if (resultados.length === 0) {
                    return;
                }

                if (evento.key === 'ArrowDown') {
                    evento.preventDefault();
                    indiceActivo = (indiceActivo + 1) % resultados.length;
                    renderizar();
                } else if (evento.key === 'ArrowUp') {
                    evento.preventDefault();
                    indiceActivo = (indiceActivo - 1 + resultados.length) % resultados.length;
                    renderizar();
                } else if (evento.key === 'Escape') {
                    resultados = [];
                    renderizar();
                }
            });

            input.addEventListener('blur', function () {
                setTimeout(function () {
                    resultados = [];
                    renderizar();
                }, 100);
            });

            form.addEventListener('submit', function (evento) {
                if (! hidden.value) {
                    evento.preventDefault();
                    input.focus();
                }
            });
        })();

        (function () {
            const formCerrar = document.getElementById('form_cerrar_carrito');

            if (! formCerrar) {
                return;
            }

            formCerrar.addEventListener('submit', function (evento) {
                const inputsConCambios = document.querySelectorAll('.item-cantidad, .item-precio, .item-peso');

                for (const campo of inputsConCambios) {
                    if (campo.value !== campo.dataset.valorGuardado) {
                        evento.preventDefault();
                        evento.stopImmediatePropagation();
                        alert('Tenés cambios de cantidad o precio sin guardar. Apretá "Actualizar" en esa línea antes de confirmar la compra.');
                        campo.focus();
                        return;
                    }
                }
            });
        })();

        (function () {
            // Al cancelar el carrito de verdad se termina (CarritoController
            // lo marca como cancelado) — a diferencia de cobrar/programar, acá
            // sí conviene borrar el borrador de forma explícita, porque
            // "Cancelar" puede volver a traer a esta misma pantalla si algo
            // falla antes de llegar al servidor (ej. sin conexión).
            const formCancelar = document.getElementById('form_cancelar_carrito');

            if (! formCancelar) {
                return;
            }

            formCancelar.addEventListener('submit', function () {
                try {
                    localStorage.removeItem('borrador_cobro_' + {{ (int) $pedido->id }});
                } catch (e) {}
            });
        })();

        @if ($vozVentaDisponible)
            (function () {
                const panel = document.getElementById('panel_voz');
                const SpeechRecognitionCtor = window.SpeechRecognition || window.webkitSpeechRecognition;

                // Sin soporte del navegador (ej. Firefox de escritorio), el
                // panel entero desaparece — mismo criterio que el escáner de
                // código de barras por cámara en otras pantallas del sistema.
                if (! SpeechRecognitionCtor) {
                    panel.classList.add('hidden');
                    return;
                }

                const btnGrabar = document.getElementById('btn_voz_grabar');
                const wrapTranscripcion = document.getElementById('voz_transcripcion_wrap');
                const textareaTranscripcion = document.getElementById('voz_transcripcion');
                const btnInterpretar = document.getElementById('btn_voz_interpretar');
                const btnCancelar = document.getElementById('btn_voz_cancelar');
                const campoError = document.getElementById('voz_error');
                const panelRevision = document.getElementById('voz_revision');
                const filasVoz = document.getElementById('voz_filas');
                const btnAgregar = document.getElementById('btn_voz_agregar');
                const formLote = document.getElementById('form_voz_lote');
                const inputsOcultosLote = document.getElementById('voz_inputs_ocultos');
                const urlBuscarProducto = {{ Js::from(route('carritos.buscarProducto')) }};
                const urlInterpretarVoz = {{ Js::from(route('carritos.interpretarVoz', $pedido)) }};

                let reconocimiento = null;
                let grabando = false;

                function formatearPrecio(precio) {
                    return (Number(precio) || 0).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                }

                function mostrarError(mensaje) {
                    campoError.textContent = mensaje;
                    campoError.classList.remove('hidden');
                }

                function ocultarError() {
                    campoError.classList.add('hidden');
                }

                function iniciarGrabacion() {
                    ocultarError();
                    reconocimiento = new SpeechRecognitionCtor();
                    reconocimiento.lang = 'es-AR';
                    reconocimiento.interimResults = false;
                    reconocimiento.maxAlternatives = 1;

                    reconocimiento.addEventListener('result', function (evento) {
                        textareaTranscripcion.value = evento.results[0][0].transcript;
                        wrapTranscripcion.classList.remove('hidden');
                        textareaTranscripcion.focus();
                    });

                    reconocimiento.addEventListener('error', function () {
                        mostrarError('No se pudo escuchar — revisá el permiso del micrófono e intentá de nuevo.');
                    });

                    reconocimiento.addEventListener('end', function () {
                        grabando = false;
                        btnGrabar.textContent = '🎤 Grabar';
                    });

                    try {
                        reconocimiento.start();
                        grabando = true;
                        btnGrabar.textContent = 'Escuchando... (tocá para cortar)';
                    } catch (e) {
                        mostrarError('No se pudo iniciar el micrófono.');
                    }
                }

                btnGrabar.addEventListener('click', function () {
                    if (grabando && reconocimiento) {
                        reconocimiento.stop();
                        return;
                    }

                    iniciarGrabacion();
                });

                btnCancelar.addEventListener('click', function () {
                    wrapTranscripcion.classList.add('hidden');
                    textareaTranscripcion.value = '';
                    ocultarError();
                });

                // --- búsqueda de producto reusable por fila (ambigua o sin
                // match) — mismo endpoint que el buscador manual de más arriba. ---
                function buscarProductoParaFila(texto, callback) {
                    fetch(urlBuscarProducto + '?q=' + encodeURIComponent(texto), { headers: { Accept: 'application/json' } })
                        .then((respuesta) => respuesta.json())
                        .then(callback)
                        .catch(() => callback([]));
                }

                function renderizarCamposCantidadPrecio(fila, celdaCantidad, celdaPrecio, itemPreview) {
                    celdaCantidad.innerHTML = '';
                    celdaPrecio.innerHTML = '';
                    fila.dataset.cantidadMencionada = itemPreview.cantidad_mencionada;

                    const esPorPeso = !!(itemPreview.producto && itemPreview.producto.es_por_peso);
                    fila.dataset.esPorPeso = esPorPeso ? '1' : '0';

                    if (esPorPeso) {
                        const inputKilos = document.createElement('input');
                        inputKilos.type = 'number';
                        inputKilos.step = '0.001';
                        inputKilos.min = '0.001';
                        inputKilos.value = itemPreview.cantidad_mencionada || '';
                        inputKilos.className = 'voz-kilos w-20 rounded border border-slate-300 text-sm px-2 py-1 focus:border-slate-500 focus:ring-slate-500';
                        celdaCantidad.appendChild(inputKilos);

                        const inputPrecio = document.createElement('input');
                        inputPrecio.type = 'number';
                        inputPrecio.step = '0.01';
                        inputPrecio.min = '0.01';
                        inputPrecio.value = itemPreview.precio_sugerido ?? '';
                        inputPrecio.className = 'voz-precio w-24 rounded border border-slate-300 text-sm px-2 py-1 focus:border-slate-500 focus:ring-slate-500';
                        celdaPrecio.appendChild(inputPrecio);

                        inputKilos.addEventListener('input', function () {
                            const kilos = parseFloat(inputKilos.value) || 0;
                            const precioBase = itemPreview.producto ? Number(itemPreview.producto.precio) : 0;
                            inputPrecio.value = kilos > 0 ? Math.round(kilos * precioBase * 100) / 100 : '';
                        });
                    } else {
                        const inputCantidad = document.createElement('input');
                        inputCantidad.type = 'number';
                        inputCantidad.step = '1';
                        inputCantidad.min = '1';
                        inputCantidad.value = Math.max(1, Math.round(itemPreview.cantidad_mencionada || 1));
                        inputCantidad.className = 'voz-cantidad w-16 rounded border border-slate-300 text-sm px-2 py-1 focus:border-slate-500 focus:ring-slate-500';
                        celdaCantidad.appendChild(inputCantidad);
                        celdaPrecio.textContent = '—';
                    }
                }

                function aplicarProductoEnFila(fila, inputBuscar, producto) {
                    fila.dataset.productoId = producto.id;
                    inputBuscar.value = producto.nombre;
                    inputBuscar.classList.remove('border-amber-400');

                    const celdaCantidad = fila.children[2];
                    const celdaPrecio = fila.children[3];
                    const cantidadMencionada = parseFloat(fila.dataset.cantidadMencionada || '1');

                    renderizarCamposCantidadPrecio(fila, celdaCantidad, celdaPrecio, {
                        cantidad_mencionada: cantidadMencionada,
                        producto: producto,
                        precio_sugerido: producto.es_por_peso ? Math.round(cantidadMencionada * Number(producto.precio) * 100) / 100 : null,
                    });
                }

                function crearFilaVoz(itemPreview) {
                    const fila = document.createElement('tr');
                    fila.dataset.productoId = itemPreview.producto ? itemPreview.producto.id : '';

                    const celdaDicho = document.createElement('td');
                    celdaDicho.className = 'py-1 pr-2 text-slate-500 align-top';
                    celdaDicho.textContent = itemPreview.texto_mencionado;
                    fila.appendChild(celdaDicho);

                    const celdaProducto = document.createElement('td');
                    celdaProducto.className = 'py-1 pr-2 relative align-top';

                    const inputBuscar = document.createElement('input');
                    inputBuscar.type = 'text';
                    inputBuscar.autocomplete = 'off';
                    inputBuscar.className = 'voz-buscador w-full rounded border border-slate-300 text-sm px-2 py-1 focus:border-slate-500 focus:ring-slate-500';
                    inputBuscar.value = itemPreview.producto ? itemPreview.producto.nombre : itemPreview.texto_mencionado;

                    if (itemPreview.estado !== 'resuelto') {
                        inputBuscar.classList.add('border-amber-400');
                    }

                    const listaResultados = document.createElement('ul');
                    listaResultados.className = 'hidden absolute z-10 mt-1 w-full max-h-40 overflow-auto rounded border border-slate-200 bg-white shadow-lg text-sm';

                    celdaProducto.appendChild(inputBuscar);
                    celdaProducto.appendChild(listaResultados);

                    if (itemPreview.estado === 'ambiguo' && itemPreview.candidatos.length) {
                        const sugeridos = document.createElement('div');
                        sugeridos.className = 'mt-1 flex flex-wrap gap-1';

                        itemPreview.candidatos.forEach(function (candidato) {
                            const btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'text-xs rounded border border-slate-300 px-2 py-0.5 hover:border-slate-500';
                            btn.textContent = candidato.nombre;
                            btn.addEventListener('click', function () {
                                aplicarProductoEnFila(fila, inputBuscar, candidato);
                                sugeridos.remove();
                            });
                            sugeridos.appendChild(btn);
                        });

                        celdaProducto.appendChild(sugeridos);
                    }

                    fila.appendChild(celdaProducto);

                    const celdaCantidad = document.createElement('td');
                    celdaCantidad.className = 'py-1 pr-2 align-top';
                    fila.appendChild(celdaCantidad);

                    const celdaPrecio = document.createElement('td');
                    celdaPrecio.className = 'py-1 pr-2 align-top';
                    fila.appendChild(celdaPrecio);

                    renderizarCamposCantidadPrecio(fila, celdaCantidad, celdaPrecio, itemPreview);

                    const celdaQuitar = document.createElement('td');
                    celdaQuitar.className = 'py-1 align-top';
                    const btnQuitar = document.createElement('button');
                    btnQuitar.type = 'button';
                    btnQuitar.textContent = 'Quitar';
                    btnQuitar.className = 'text-xs text-red-600 hover:underline';
                    btnQuitar.addEventListener('click', function () {
                        fila.remove();
                    });
                    celdaQuitar.appendChild(btnQuitar);
                    fila.appendChild(celdaQuitar);

                    let timerBusqueda = null;

                    inputBuscar.addEventListener('input', function () {
                        fila.dataset.productoId = '';
                        const texto = inputBuscar.value.trim();
                        clearTimeout(timerBusqueda);

                        if (texto === '') {
                            listaResultados.classList.add('hidden');
                            return;
                        }

                        timerBusqueda = setTimeout(function () {
                            buscarProductoParaFila(texto, function (resultados) {
                                listaResultados.innerHTML = '';

                                if (! resultados.length) {
                                    listaResultados.classList.add('hidden');
                                    return;
                                }

                                resultados.forEach(function (producto) {
                                    const li = document.createElement('li');
                                    li.className = 'px-2 py-1 cursor-pointer hover:bg-slate-100';
                                    li.textContent = producto.nombre + ' — $' + formatearPrecio(producto.precio);
                                    li.addEventListener('mousedown', function (evento) {
                                        evento.preventDefault();
                                        aplicarProductoEnFila(fila, inputBuscar, producto);
                                        listaResultados.classList.add('hidden');
                                    });
                                    listaResultados.appendChild(li);
                                });

                                listaResultados.classList.remove('hidden');
                            });
                        }, 200);
                    });

                    inputBuscar.addEventListener('blur', function () {
                        setTimeout(function () {
                            listaResultados.classList.add('hidden');
                        }, 100);
                    });

                    return fila;
                }

                // --- aplicar cliente/pago/comprobante/factura directo en los
                // campos reales de partials/formulario-cobro.blade.php (nunca
                // se toca ese archivo) — selectores por name fijo o por
                // sufijo de id, porque esa vista prefija sus ids con un
                // uniqid() distinto en cada carga de página. ---
                function aplicarDatosAlFormularioCobro(datos) {
                    const cobroWrap = document.getElementById('cobro_wrap');

                    if (! cobroWrap) {
                        return;
                    }

                    if (datos.forma_pago) {
                        const selectMedio = cobroWrap.querySelector('select[id$="_medio_pago_simple"]');

                        if (selectMedio && Array.from(selectMedio.options).some((o) => o.value === datos.forma_pago)) {
                            selectMedio.value = datos.forma_pago;
                            selectMedio.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    }

                    if (datos.tipo_comprobante) {
                        const selectComprobante = cobroWrap.querySelector('select[name="tipo_comprobante"]');

                        if (selectComprobante && Array.from(selectComprobante.options).some((o) => o.value === datos.tipo_comprobante)) {
                            selectComprobante.value = datos.tipo_comprobante;
                            selectComprobante.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    }

                    if (datos.tipo_factura) {
                        const radioFactura = cobroWrap.querySelector('input[name="tipo_factura"][value="' + datos.tipo_factura + '"]');

                        if (radioFactura) {
                            radioFactura.checked = true;
                            radioFactura.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    }

                    if (! datos.cliente) {
                        return;
                    }

                    if (datos.cliente.estado === 'resuelto') {
                        const inputBuscarCliente = cobroWrap.querySelector('input[id$="_buscador_cliente"]');
                        const hiddenClienteId = cobroWrap.querySelector('input[name="cliente_id"]');

                        if (inputBuscarCliente && hiddenClienteId) {
                            const c = datos.cliente.cliente;
                            inputBuscarCliente.value = c.nombre + (c.cuit ? ' (' + c.cuit + ')' : '');
                            hiddenClienteId.value = c.id;
                            hiddenClienteId.dispatchEvent(new Event('change', { bubbles: true }));
                        }

                        return;
                    }

                    if (datos.cliente.estado === 'no_encontrado') {
                        // Ningún cliente activo matchea ese nombre — se deja el
                        // texto tipeado en "+ Nuevo cliente" para que el cajero
                        // confirme, nunca se crea ni se selecciona solo (mismo
                        // criterio que la importación de ventas históricas).
                        const toggleNuevo = cobroWrap.querySelector('button[id$="_toggle_nuevo_cliente"]');
                        const formNuevo = cobroWrap.querySelector('div[id$="_form_nuevo_cliente"]');
                        const campoNombre = cobroWrap.querySelector('input[name="cliente_nombre"]');

                        if (formNuevo && formNuevo.classList.contains('hidden') && toggleNuevo) {
                            toggleNuevo.click();
                        }

                        if (campoNombre) {
                            campoNombre.value = datos.cliente.texto_mencionado;
                            campoNombre.dispatchEvent(new Event('input', { bubbles: true }));
                        }
                    }

                    // "ambiguo": no se toca nada — el cajero elige a mano en el
                    // buscador de cliente de siempre, mismo criterio de nunca
                    // adivinar entre varios posibles.
                }

                function renderizarRevision(datos) {
                    filasVoz.innerHTML = '';
                    datos.items.forEach(function (item) {
                        filasVoz.appendChild(crearFilaVoz(item));
                    });

                    panelRevision.classList.toggle('hidden', datos.items.length === 0);
                    wrapTranscripcion.classList.add('hidden');

                    aplicarDatosAlFormularioCobro(datos);

                    if (datos.items.length === 0) {
                        mostrarError('No se reconoció ningún producto en lo que se dijo — podés cargarlos a mano.');
                    }
                }

                btnInterpretar.addEventListener('click', function () {
                    const texto = textareaTranscripcion.value.trim();

                    if (texto === '') {
                        return;
                    }

                    ocultarError();
                    btnInterpretar.disabled = true;
                    btnInterpretar.textContent = 'Interpretando...';

                    fetch(urlInterpretarVoz, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': {{ Js::from(csrf_token()) }},
                        },
                        body: JSON.stringify({ transcripcion: texto }),
                    })
                        .then(function (respuesta) {
                            if (respuesta.status === 409) {
                                return respuesta.json().then(function (datos) {
                                    window.location.href = datos.redirect_url;
                                });
                            }

                            if (respuesta.status === 422) {
                                return respuesta.json().then(function (datos) {
                                    mostrarError(datos.message || 'No se pudo interpretar lo que se dijo.');
                                });
                            }

                            if (! respuesta.ok) {
                                mostrarError('No se pudo interpretar lo que se dijo. Probá de nuevo.');
                                return;
                            }

                            return respuesta.json().then(renderizarRevision);
                        })
                        .catch(function () {
                            mostrarError('No se pudo conectar. Revisá tu conexión e intentá de nuevo.');
                        })
                        .finally(function () {
                            btnInterpretar.disabled = false;
                            btnInterpretar.textContent = 'Interpretar';
                        });
                });

                btnAgregar.addEventListener('click', function () {
                    const filas = Array.from(filasVoz.querySelectorAll('tr'));
                    ocultarError();

                    for (const fila of filas) {
                        if (! fila.dataset.productoId) {
                            mostrarError('Hay una línea sin producto elegido — buscalo o quitala antes de agregar.');
                            return;
                        }
                    }

                    if (filas.length === 0) {
                        return;
                    }

                    inputsOcultosLote.innerHTML = '';

                    filas.forEach(function (fila, indice) {
                        const inputId = document.createElement('input');
                        inputId.type = 'hidden';
                        inputId.name = 'items[' + indice + '][producto_id]';
                        inputId.value = fila.dataset.productoId;
                        inputsOcultosLote.appendChild(inputId);

                        if (fila.dataset.esPorPeso === '1') {
                            const kilos = fila.querySelector('.voz-kilos');
                            const precio = fila.querySelector('.voz-precio');

                            const inputPrecio = document.createElement('input');
                            inputPrecio.type = 'hidden';
                            inputPrecio.name = 'items[' + indice + '][precio_unitario]';
                            inputPrecio.value = precio ? precio.value : '';
                            inputsOcultosLote.appendChild(inputPrecio);

                            if (kilos && kilos.value !== '') {
                                const inputPeso = document.createElement('input');
                                inputPeso.type = 'hidden';
                                inputPeso.name = 'items[' + indice + '][peso_kg]';
                                inputPeso.value = kilos.value;
                                inputsOcultosLote.appendChild(inputPeso);
                            }
                        } else {
                            const cantidad = fila.querySelector('.voz-cantidad');
                            const inputCantidad = document.createElement('input');
                            inputCantidad.type = 'hidden';
                            inputCantidad.name = 'items[' + indice + '][cantidad]';
                            inputCantidad.value = cantidad ? cantidad.value : 1;
                            inputsOcultosLote.appendChild(inputCantidad);
                        }
                    });

                    formLote.submit();
                });
            })();
        @endif
    </script>

    @if (in_array(auth()->user()->role, ['admin', 'cajero_vendedor']))
        @include('partials.modal-cobro-qr', [
            'formId' => 'form_cerrar_carrito',
            'redirectUrl' => route('carritos.index'),
            'intentoQrPendiente' => $intentoQrPendiente,
        ])

        @include('partials.modal-abrir-caja')
    @endif
@endsection
