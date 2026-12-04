@extends('layouts.app')

@section('titulo', 'Nuevo producto')

@section('contenido')
    <div class="max-w-lg bg-white rounded-lg shadow p-6">
        <button type="button" id="btn_escanear_codigo" class="mb-4 inline-flex items-center gap-1.5 rounded border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-4 h-4 shrink-0">
                <path d="M5 7V5a1 1 0 0 1 1-1h2M17 4h2a1 1 0 0 1 1 1v2M19 17v2a1 1 0 0 1-1 1h-2M7 20H5a1 1 0 0 1-1-1v-2"/>
                <path d="M4 12h16"/>
            </svg>
            Escanear código de barras
        </button>

        <div id="escaner_codigo" class="hidden mb-4 rounded border border-slate-200 bg-slate-50 p-4">
            <div id="escaner_camara_wrap" class="mb-3 overflow-hidden rounded bg-black min-h-[200px] flex items-center justify-center"></div>
            <p id="escaner_estado" class="text-sm text-slate-500 mb-2">Apuntá la cámara al código de barras...</p>
            <div class="flex items-center gap-2 mb-2">
                <input type="text" id="escaner_codigo_manual" placeholder="o escribí el código a mano"
                    class="flex-1 rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                <button type="button" id="escaner_buscar_manual" class="rounded bg-slate-900 text-white px-3 py-2 text-sm font-medium hover:bg-slate-800">
                    Buscar
                </button>
            </div>
            <button type="button" id="escaner_cerrar" class="text-sm text-slate-500 hover:underline">Cerrar</button>
        </div>

        <div class="flex items-start gap-2 mb-4">
            <input type="checkbox" id="carga_por_lote" name="carga_por_lote" value="1" form="form_producto"
                @checked($cargaPorLotePreseleccionada) class="mt-0.5 rounded border-slate-300">
            <label for="carga_por_lote" class="text-sm text-slate-600">
                Cargar varios productos del mismo proveedor y categoría — al guardar, te deja acá mismo con esos dos campos ya puestos para el siguiente.
            </label>
        </div>

        <div id="aviso_codigo_existente" class="hidden mb-4 rounded border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800">
            <p class="font-medium mb-2">Este código ya es un producto de tu empresa: "<span id="aviso_codigo_existente_nombre"></span>". ¿Qué querés hacer?</p>
            <label class="flex items-start gap-2 mb-1.5 cursor-pointer">
                <input type="radio" name="modo_duplicados" value="actualizar" form="form_producto" class="mt-0.5" checked>
                <span><strong>Actualizarlo</strong> — pisa nombre, precio, costo, stock, etc. con los datos de este formulario (ya lo precargamos con lo que tiene ahora, para que edites desde ahí).</span>
            </label>
            <label class="flex items-start gap-2 mb-1.5 cursor-pointer">
                <input type="radio" name="modo_duplicados" value="ignorar" form="form_producto" class="mt-0.5">
                <span><strong>Dejarlo como está</strong> — no crea ni cambia nada.</span>
            </label>
            <label class="flex items-start gap-2 cursor-pointer">
                <input type="radio" name="modo_duplicados" value="copiar" form="form_producto" class="mt-0.5">
                <span><strong>Crear una copia nueva</strong> — no toca el existente, crea otro con estos datos pero sin código (para no chocar con el que ya existe).</span>
            </label>
        </div>
        <div id="aviso_sin_datos_web" class="hidden mb-4 rounded border border-slate-300 bg-slate-50 p-3 text-sm text-slate-600"></div>

        <form method="POST" action="{{ route('productos.store') }}" class="space-y-4" id="form_producto">
            @csrf
            <input type="hidden" id="escaneo_continuo" name="escaneo_continuo" value="0">
            <input type="hidden" id="producto_duplicado_id" name="producto_duplicado_id" value="">

            <div>
                <label for="nombre" class="block text-sm font-medium mb-1">Nombre</label>
                <input id="nombre" name="nombre" type="text" value="{{ old('nombre') }}" required
                    class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
            </div>

            <div>
                <label for="detalle" class="block text-sm font-medium mb-1">Detalle (opcional)</label>
                <textarea id="detalle" name="detalle" rows="2" maxlength="2000"
                    class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">{{ old('detalle') }}</textarea>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label for="codigo" class="block text-sm font-medium mb-1">Código / SKU</label>
                    <input id="codigo" name="codigo" type="text" value="{{ old('codigo') }}"
                        class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                </div>
                <div>
                    <label for="categoria" class="block text-sm font-medium mb-1">Categoría</label>
                    <input id="categoria" name="categoria" type="text" value="{{ old('categoria', $categoriaPreseleccionada) }}"
                        class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                </div>
            </div>

            <div>
                <label for="marca" class="block text-sm font-medium mb-1">Marca</label>
                <input id="marca" name="marca" type="text" value="{{ old('marca') }}"
                    class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label for="precio" class="block text-sm font-medium mb-1">Precio</label>
                    <input id="precio" name="precio" type="number" step="0.01" min="0" value="{{ old('precio') }}" required
                        class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                </div>
                <div>
                    <label for="costo" class="block text-sm font-medium mb-1">Costo</label>
                    <input id="costo" name="costo" type="number" step="0.01" min="0" value="{{ old('costo') }}"
                        class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                @if (auth()->user()->empresa->controla_stock)
                    <div>
                        <label for="stock" class="block text-sm font-medium mb-1">Stock</label>
                        <input id="stock" name="stock" type="number" step="1" min="0" value="{{ old('stock', 0) }}"
                            class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                    </div>
                @else
                    <input type="hidden" name="stock" value="0">
                @endif
                <div class="@if (! auth()->user()->empresa->controla_stock) col-span-2 @endif">
                    @include('partials.selector-unidad-producto', ['valorUnidadInicial' => old('unidad', 'Unidad')])
                </div>
            </div>

            <div>
                <div class="flex items-center justify-between mb-1">
                    <label for="proveedor_id" class="block text-sm font-medium">Proveedor</label>
                    <a href="{{ route('productos.proveedores.create') }}" target="_blank" class="text-xs text-slate-500 hover:underline">+ Nuevo proveedor</a>
                </div>
                <select id="proveedor_id" name="proveedor_id"
                    class="w-full rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                    <option value="">— Sin proveedor —</option>
                    @foreach ($proveedores as $proveedor)
                        <option value="{{ $proveedor->id }}" @selected(old('proveedor_id', $proveedorIdPreseleccionado) == $proveedor->id)>{{ $proveedor->nombre }}</option>
                    @endforeach
                </select>
            </div>

            @include('partials.campos-precio-por-cantidad', ['producto' => null])

            <div class="flex gap-2">
                <button type="submit" id="btn_guardar_producto" class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                    Crear producto
                </button>
                <a href="{{ route('productos.index') }}" class="rounded px-4 py-2 text-sm font-medium text-slate-600 hover:underline">
                    Cancelar
                </a>
            </div>
        </form>
    </div>

    <script>
        (function () {
            const btnAbrir = document.getElementById('btn_escanear_codigo');
            const panel = document.getElementById('escaner_codigo');
            const camaraWrap = document.getElementById('escaner_camara_wrap');
            const estado = document.getElementById('escaner_estado');
            const inputManual = document.getElementById('escaner_codigo_manual');
            const btnBuscarManual = document.getElementById('escaner_buscar_manual');
            const btnCerrar = document.getElementById('escaner_cerrar');
            const avisoExistente = document.getElementById('aviso_codigo_existente');
            const avisoExistenteNombre = document.getElementById('aviso_codigo_existente_nombre');
            const avisoSinDatos = document.getElementById('aviso_sin_datos_web');
            const inputEscaneoContinuo = document.getElementById('escaneo_continuo');
            const inputProductoDuplicadoId = document.getElementById('producto_duplicado_id');
            const radiosModoDuplicados = document.querySelectorAll('input[name="modo_duplicados"]');
            const btnGuardar = document.getElementById('btn_guardar_producto');
            const textoBotonDefault = btnGuardar.textContent.trim();

            const inputNombre = document.getElementById('nombre');
            const inputCodigo = document.getElementById('codigo');
            const inputMarca = document.getElementById('marca');
            const inputCategoria = document.getElementById('categoria');
            const inputPrecio = document.getElementById('precio');
            const inputCosto = document.getElementById('costo');
            const inputStock = document.getElementById('stock');
            const inputUnidad = document.getElementById('unidad');
            const selectUnidad = document.getElementById('unidad_select');
            const selectProveedor = document.getElementById('proveedor_id');
            const UNIDADES_ESTANDAR = {{ Js::from(\App\Models\Producto::UNIDADES) }};

            // Mismo patrón que el resto del selector de unidad (ver
            // partials/selector-unidad-producto.blade.php): si el valor que
            // llegó al input real coincide con una opción estándar, el
            // select la muestra elegida y el input queda oculto; si no
            // coincide (incluye null/vacío la primera vez que no se tocó
            // nada), cae en "Otra" con el input visible para no perder el
            // dato ni inventar una opción que no se pidió.
            function sincronizarUnidadDesdeInput() {
                const valorActual = inputUnidad.value;

                if (valorActual && UNIDADES_ESTANDAR.includes(valorActual)) {
                    selectUnidad.value = valorActual;
                    inputUnidad.classList.add('hidden');
                } else {
                    selectUnidad.value = '__otra__';
                    inputUnidad.classList.remove('hidden');
                }
            }

            function sincronizarUnidadDesdeSelect() {
                if (selectUnidad.value === '__otra__') {
                    inputUnidad.classList.remove('hidden');
                    inputUnidad.value = '';
                    inputUnidad.focus();
                } else {
                    inputUnidad.classList.add('hidden');
                    inputUnidad.value = selectUnidad.value;
                }
            }

            sincronizarUnidadDesdeInput();
            selectUnidad.addEventListener('change', sincronizarUnidadDesdeSelect);

            const token = document.querySelector('input[name="_token"]').value;
            const urlBuscar = {{ Js::from(route('productos.buscarCodigoBarra')) }};

            let stream = null;
            let detector = null;
            let html5QrCode = null;
            let escaneando = false;
            let buscandoCodigo = false;

            function rellenarSiVacio(input, valor) {
                if (valor && !input.value.trim()) {
                    input.value = valor;
                }
            }

            // A diferencia de rellenarSiVacio, esta pisa el valor que haya
            // — se usa solo para precargar los datos REALES de un producto
            // ya existente (ver abajo), nunca con datos adivinados de una
            // fuente externa.
            function rellenarSiempre(input, valor) {
                if (! input) {
                    return;
                }

                input.value = (valor === null || valor === undefined) ? '' : valor;
            }

            function textoSegunModoElegido() {
                const elegido = document.querySelector('input[name="modo_duplicados"]:checked');

                if (! elegido) {
                    return textoBotonDefault;
                }

                return {
                    actualizar: 'Actualizar producto',
                    ignorar: 'Dejar como está',
                    copiar: 'Crear copia nueva',
                }[elegido.value] ?? textoBotonDefault;
            }

            function actualizarTextoBoton() {
                btnGuardar.textContent = avisoExistente.classList.contains('hidden')
                    ? textoBotonDefault
                    : textoSegunModoElegido();
            }

            function limpiarEstadoDuplicado() {
                avisoExistente.classList.add('hidden');
                inputProductoDuplicadoId.value = '';
                actualizarTextoBoton();
            }

            function aplicarResultado(codigo, datos) {
                rellenarSiVacio(inputCodigo, codigo);
                avisoSinDatos.classList.add('hidden');

                if (datos.existe_en_mi_empresa) {
                    const p = datos.producto_existente;

                    avisoExistenteNombre.textContent = p.nombre;
                    inputProductoDuplicadoId.value = p.id;
                    radiosModoDuplicados.forEach((r) => { r.checked = r.value === 'actualizar'; });
                    avisoExistente.classList.remove('hidden');

                    // Precargamos con los datos reales del producto existente
                    // (no con lo que haya quedado del escaneo) — así, elijas
                    // actualizarlo o copiarlo, el punto de partida es
                    // correcto y nunca se arriesga a pisar algo con un campo
                    // vacío.
                    rellenarSiempre(inputNombre, p.nombre);
                    rellenarSiempre(inputMarca, p.marca);
                    rellenarSiempre(inputCategoria, p.categoria);
                    rellenarSiempre(inputPrecio, p.precio);
                    rellenarSiempre(inputCosto, p.costo);
                    if (inputStock) {
                        rellenarSiempre(inputStock, p.stock);
                    }
                    rellenarSiempre(inputUnidad, p.unidad);
                    sincronizarUnidadDesdeInput();
                    if (selectProveedor) {
                        selectProveedor.value = p.proveedor_id ?? '';
                    }
                    [1, 2, 3].forEach((n) => {
                        rellenarSiempre(document.getElementById('cantidad_minima_' + n), p['cantidad_minima_' + n]);
                        rellenarSiempre(document.getElementById('precio_cantidad_' + n), p['precio_cantidad_' + n]);
                    });

                    actualizarTextoBoton();

                    return;
                }

                limpiarEstadoDuplicado();

                rellenarSiVacio(inputNombre, datos.nombre);
                rellenarSiVacio(inputMarca, datos.marca);
                rellenarSiVacio(inputCategoria, datos.categoria);

                if (! datos.nombre && !datos.marca && !datos.categoria) {
                    avisoSinDatos.textContent = 'Código cargado — no encontramos más datos para completar automáticamente. Completá nombre, marca, categoría y precio a mano.';
                    avisoSinDatos.classList.remove('hidden');
                } else if (! datos.nombre) {
                    avisoSinDatos.textContent = 'Código cargado — encontramos categoría/marca pero no el nombre. Completalo a mano, el resto ya quedó cargado.';
                    avisoSinDatos.classList.remove('hidden');
                }
            }

            radiosModoDuplicados.forEach((radio) => radio.addEventListener('change', actualizarTextoBoton));

            // Si después de un escaneo con duplicado el usuario cambia el
            // código a mano, ese aviso ya no aplica — se descarta en vez de
            // dejarlo pegado a un código distinto.
            inputCodigo.addEventListener('input', limpiarEstadoDuplicado);

            function buscarCodigo(codigo) {
                codigo = (codigo || '').trim();

                if (! codigo || buscandoCodigo) {
                    return;
                }

                buscandoCodigo = true;
                inputEscaneoContinuo.value = '1';
                estado.textContent = 'Buscando...';

                fetch(urlBuscar, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': token,
                    },
                    body: JSON.stringify({codigo: codigo}),
                })
                    .then((respuesta) => respuesta.json())
                    .then((datos) => {
                        aplicarResultado(codigo, datos);
                        detenerCamara();
                        cerrarPanel();
                    })
                    .catch(() => {
                        estado.textContent = 'No se pudo buscar — revisá el código o cargalo a mano.';
                        buscandoCodigo = false;
                    });
            }

            function vibrarSiSePuede() {
                if (navigator.vibrate) {
                    navigator.vibrate(120);
                }
            }

            function detectarLoop(video) {
                if (! escaneando) {
                    return;
                }

                detector.detect(video)
                    .then((codigos) => {
                        if (codigos.length > 0) {
                            vibrarSiSePuede();
                            buscarCodigo(codigos[0].rawValue);

                            return;
                        }

                        requestAnimationFrame(() => detectarLoop(video));
                    })
                    .catch(() => requestAnimationFrame(() => detectarLoop(video)));
            }

            function leerConBarcodeDetector() {
                const video = document.createElement('video');
                video.setAttribute('muted', '');
                video.setAttribute('playsinline', '');
                video.className = 'w-full';
                camaraWrap.innerHTML = '';
                camaraWrap.appendChild(video);

                detector = new BarcodeDetector({formats: ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128']});

                navigator.mediaDevices.getUserMedia({video: {facingMode: 'environment'}})
                    .then((s) => {
                        stream = s;
                        video.srcObject = s;
                        video.play();
                        escaneando = true;
                        detectarLoop(video);
                    })
                    .catch(() => {
                        estado.textContent = 'No se pudo abrir la cámara — revisá el permiso o cargá el código a mano.';
                    });
            }

            function leerConHtml5Qrcode() {
                estado.textContent = 'Cargando lector de cámara...';

                const script = document.createElement('script');
                script.src = 'https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js';

                script.onload = function () {
                    estado.textContent = 'Apuntá la cámara al código de barras...';
                    html5QrCode = new Html5Qrcode('escaner_camara_wrap');
                    escaneando = true;

                    html5QrCode.start(
                        {facingMode: 'environment'},
                        {fps: 10, qrbox: 220},
                        function (codigoLeido) {
                            vibrarSiSePuede();
                            buscarCodigo(codigoLeido);
                        }
                    ).catch(function () {
                        estado.textContent = 'No se pudo abrir la cámara — revisá el permiso o cargá el código a mano.';
                    });
                };

                script.onerror = function () {
                    estado.textContent = 'No se pudo cargar el lector de cámara — cargá el código a mano.';
                };

                document.body.appendChild(script);
            }

            function abrirCamara() {
                estado.textContent = 'Apuntá la cámara al código de barras...';

                if ('BarcodeDetector' in window) {
                    leerConBarcodeDetector();
                } else {
                    leerConHtml5Qrcode();
                }
            }

            function detenerCamara() {
                escaneando = false;
                buscandoCodigo = false;

                if (stream) {
                    stream.getTracks().forEach((track) => track.stop());
                    stream = null;
                }

                if (html5QrCode) {
                    html5QrCode.stop().then(() => html5QrCode.clear()).catch(() => {});
                    html5QrCode = null;
                } else {
                    camaraWrap.innerHTML = '';
                }
            }

            function abrirPanel() {
                panel.classList.remove('hidden');
                abrirCamara();
            }

            function cerrarPanel() {
                detenerCamara();
                panel.classList.add('hidden');
            }

            btnAbrir.addEventListener('click', function () {
                if (panel.classList.contains('hidden')) {
                    abrirPanel();
                } else {
                    cerrarPanel();
                }
            });

            btnCerrar.addEventListener('click', cerrarPanel);

            btnBuscarManual.addEventListener('click', function () {
                buscarCodigo(inputManual.value);
                inputManual.value = '';
            });

            inputManual.addEventListener('keydown', function (evento) {
                if (evento.key === 'Enter') {
                    evento.preventDefault();
                    buscarCodigo(inputManual.value);
                    inputManual.value = '';
                }
            });

            @if ($abrirEscaner)
                abrirPanel();
            @endif
        })();
    </script>
@endsection
