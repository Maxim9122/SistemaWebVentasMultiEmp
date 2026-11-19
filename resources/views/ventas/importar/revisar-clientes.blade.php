@extends('layouts.app')

@section('titulo', 'Revisar clientes')

@section('contenido')
    <div class="bg-white rounded-lg shadow p-6">
        <p class="text-sm text-slate-600 mb-4">
            {{ count($pendientes) }} {{ Str::plural('venta', count($pendientes)) }} de este archivo no se {{ count($pendientes) === 1 ? 'pudo' : 'pudieron' }}
            identificar sola — elegí para cada una si es un cliente que ya tenés cargado o si hay que crear uno
            nuevo. El resto de las ventas del archivo ya se resolvieron solas por CUIT/DNI o teléfono y no hace
            falta revisarlas.
        </p>

        <form method="POST" action="{{ route('ventas.importar.resolverClientes') }}" id="form_resolver_clientes" class="space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            @foreach ($pendientes as $indice => $venta)
                <div class="fila-resolver-cliente border border-slate-200 rounded p-4" data-indice="{{ $indice }}">
                    <div class="flex flex-wrap items-baseline justify-between gap-2 mb-2">
                        <p class="text-sm font-medium">
                            "{{ $venta['cliente_nombre_excel'] ?? '(sin nombre en el Excel)' }}"
                            <span class="text-slate-500 font-normal">— {{ \Illuminate\Support\Carbon::parse($venta['fecha'])->format('d/m/Y') }}</span>
                        </p>
                        <p class="text-sm text-slate-500">
                            {{ count($venta['lineas']) }} {{ Str::plural('producto', count($venta['lineas'])) }} — total ${{ number_format($venta['total'], 2, ',', '.') }}
                        </p>
                    </div>

                    <div class="relative">
                        <input type="text" class="buscador-cliente-fila w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500"
                            autocomplete="off" placeholder="Buscar cliente existente por nombre o CUIT...">
                        <input type="hidden" name="resolucion[{{ $indice }}][tipo]" class="campo-tipo">
                        <input type="hidden" name="resolucion[{{ $indice }}][cliente_id]" class="campo-cliente-id">
                        <ul class="resultados-cliente-fila hidden absolute z-10 mt-1 w-full max-w-md max-h-48 overflow-auto rounded border border-slate-200 bg-white shadow-lg"></ul>
                        <button type="button" class="toggle-nuevo-cliente-fila text-sm text-slate-600 hover:underline mt-1">+ Crear cliente nuevo</button>
                    </div>

                    <div class="form-nuevo-cliente-fila hidden grid grid-cols-2 gap-3 mt-2">
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">Nombre</label>
                            <input type="text" name="resolucion[{{ $indice }}][nombre_nuevo]" class="campo-nombre-nuevo w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500" value="{{ $venta['cliente_nombre_excel'] }}">
                        </div>
                        <div>
                            <label class="block text-xs text-slate-500 mb-1">CUIT/DNI (opcional)</label>
                            <input type="text" name="resolucion[{{ $indice }}][cuit_nuevo]" class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                        </div>
                    </div>

                    <p class="texto-elegido-fila text-xs text-slate-400 mt-1"></p>
                </div>
            @endforeach

            <div class="flex gap-2 pt-2">
                <button type="submit" class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                    Continuar
                </button>
                <a href="{{ route('ventas.importar.subir') }}" class="rounded px-4 py-2 text-sm font-medium text-slate-600 hover:underline">
                    Cancelar
                </a>
            </div>
        </form>
    </div>

    <script>
        (function () {
            const clientes = @json($clientesParaBuscador);
            const sugerencias = @json(array_map(fn ($v) => $v['resolucion']['sugerencia_cliente_id'] ?? null, $pendientes));

            document.querySelectorAll('.fila-resolver-cliente').forEach(function (fila) {
                const indice = fila.dataset.indice;
                const input = fila.querySelector('.buscador-cliente-fila');
                const tipo = fila.querySelector('.campo-tipo');
                const clienteId = fila.querySelector('.campo-cliente-id');
                const lista = fila.querySelector('.resultados-cliente-fila');
                const toggleNuevo = fila.querySelector('.toggle-nuevo-cliente-fila');
                const formNuevo = fila.querySelector('.form-nuevo-cliente-fila');
                const nombreNuevo = fila.querySelector('.campo-nombre-nuevo');
                const textoElegido = fila.querySelector('.texto-elegido-fila');

                let resultados = [];

                function renderizar() {
                    lista.innerHTML = '';

                    if (resultados.length === 0) {
                        lista.classList.add('hidden');
                        return;
                    }

                    resultados.forEach(function (cliente) {
                        const li = document.createElement('li');
                        li.textContent = cliente.nombre + (cliente.cuit ? ' (' + cliente.cuit + ')' : '');
                        li.className = 'px-3 py-2 text-sm cursor-pointer hover:bg-slate-100';
                        li.addEventListener('mousedown', function (evento) {
                            evento.preventDefault();
                            seleccionarExistente(cliente);
                        });
                        lista.appendChild(li);
                    });

                    lista.classList.remove('hidden');
                }

                function seleccionarExistente(cliente) {
                    tipo.value = 'existente';
                    clienteId.value = cliente.id;
                    input.value = cliente.nombre + (cliente.cuit ? ' (' + cliente.cuit + ')' : '');
                    resultados = [];
                    renderizar();
                    formNuevo.classList.add('hidden');
                    toggleNuevo.textContent = '+ Crear cliente nuevo';
                    textoElegido.textContent = 'Se va a usar el cliente ya cargado: ' + cliente.nombre + '.';
                }

                input.addEventListener('input', function () {
                    tipo.value = '';
                    clienteId.value = '';
                    textoElegido.textContent = '';
                    const texto = input.value.trim().toLowerCase();

                    resultados = texto === '' ? [] : clientes.filter(function (cliente) {
                        return cliente.nombre.toLowerCase().includes(texto) || (cliente.cuit && cliente.cuit.toLowerCase().includes(texto));
                    }).slice(0, 8);

                    renderizar();
                });

                input.addEventListener('blur', function () {
                    setTimeout(function () { resultados = []; renderizar(); }, 100);
                });

                toggleNuevo.addEventListener('click', function () {
                    const visible = !formNuevo.classList.contains('hidden');
                    formNuevo.classList.toggle('hidden', visible);
                    toggleNuevo.textContent = visible ? '+ Crear cliente nuevo' : 'Buscar cliente existente';

                    if (!visible) {
                        tipo.value = 'nuevo';
                        clienteId.value = '';
                        input.value = '';
                        textoElegido.textContent = 'Se va a crear un cliente nuevo.';
                    } else {
                        tipo.value = '';
                        textoElegido.textContent = '';
                    }
                });

                // La sugerencia (único cliente con ese nombre exacto) precarga
                // el buscador, pero NUNCA queda elegida sola — el texto deja
                // claro que hace falta confirmarla con un clic, igual que
                // cualquier otro resultado de la lista.
                const sugerenciaId = sugerencias[indice];
                if (sugerenciaId) {
                    const sugerido = clientes.find(function (c) { return c.id === sugerenciaId; });
                    if (sugerido) {
                        input.value = sugerido.nombre + (sugerido.cuit ? ' (' + sugerido.cuit + ')' : '');
                        textoElegido.textContent = 'Sugerencia (por nombre parecido) — confirmala o buscá otro cliente.';
                        input.addEventListener('focus', function alSeleccionarSugerido() {
                            input.select();
                            input.removeEventListener('focus', alSeleccionarSugerido);
                        });
                        // Un solo clic/tab sobre el campo y, si no se tocó
                        // nada, un submit directo la confirma — pero para no
                        // aceptarla sin ningún clic del usuario, el tipo
                        // queda vacío hasta que el input dispare 'input' o se
                        // haga clic en el resultado sugerido de la lista.
                        resultados = [sugerido];
                        renderizar();
                    }
                }
            });

            document.getElementById('form_resolver_clientes').addEventListener('submit', function (evento) {
                let faltaAlguna = false;

                document.querySelectorAll('.fila-resolver-cliente').forEach(function (fila) {
                    const tipo = fila.querySelector('.campo-tipo').value;
                    const clienteId = fila.querySelector('.campo-cliente-id').value;
                    const nombreNuevo = fila.querySelector('.campo-nombre-nuevo').value.trim();

                    const resuelta = (tipo === 'existente' && clienteId) || (tipo === 'nuevo' && nombreNuevo !== '');

                    fila.classList.toggle('border-red-400', !resuelta);

                    if (!resuelta) {
                        faltaAlguna = true;
                    }
                });

                if (faltaAlguna) {
                    evento.preventDefault();
                    alert('Todavía falta resolver el cliente de alguna venta (marcada en rojo).');
                }
            });
        })();
    </script>
@endsection
