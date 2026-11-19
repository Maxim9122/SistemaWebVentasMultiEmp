@extends('layouts.app')

@section('titulo', 'Confirmar importación de ventas')

@section('contenido')
    <div id="panel-resumen-importacion-ventas" class="bg-white rounded-lg shadow p-6 space-y-4">
        <h2 class="text-lg font-semibold">Listo para importar</h2>

        <ul class="text-sm text-slate-600 space-y-1">
            <li>Se van a crear <strong>{{ $totalVentas }}</strong> {{ Str::plural('venta', $totalVentas) }}.</li>
            @if ($clientesNuevos > 0)
                <li><strong>{{ $clientesNuevos }}</strong> {{ Str::plural('cliente', $clientesNuevos) }} nuevo{{ $clientesNuevos === 1 ? '' : 's' }} se van a crear en el proceso.</li>
            @endif
            <li>Monto total a importar: <strong>${{ number_format($totalGeneral, 2, ',', '.') }}</strong>.</li>
        </ul>

        @if (! empty($erroresDeLectura))
            <div class="rounded border border-amber-300 bg-amber-50 px-4 py-3">
                <p class="text-sm font-medium text-amber-900 mb-1">
                    ⚠ {{ count($erroresDeLectura) }} {{ Str::plural('fila', count($erroresDeLectura)) }} del Excel
                    no se {{ count($erroresDeLectura) === 1 ? 'va' : 'van' }} a importar (fecha/cantidad/precio inválidos, o falta el cliente).
                </p>
                <details class="text-xs text-amber-800">
                    <summary class="cursor-pointer hover:underline">Ver cuáles ({{ count($erroresDeLectura) }})</summary>
                    <ul class="list-disc list-inside mt-1 space-y-0.5 max-h-32 overflow-y-auto">
                        @foreach ($erroresDeLectura as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </details>
            </div>
        @endif

        <p class="text-xs text-slate-400">Esta acción queda registrada en el historial y se puede deshacer después desde "Importaciones".</p>

        <div class="flex gap-2">
            <button type="button" id="btn-confirmar-importacion-ventas" class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                Importar
            </button>
            <a href="{{ route('ventas.importar.subir') }}" class="rounded px-4 py-2 text-sm font-medium text-slate-600 hover:underline">
                Cancelar
            </a>
        </div>
    </div>

    <div id="panel-progreso-importacion-ventas" class="hidden bg-white rounded-lg shadow p-6 space-y-3">
        <h2 class="text-lg font-semibold">Importando...</h2>
        <div class="w-full bg-slate-200 rounded-full h-2.5 overflow-hidden">
            <div id="barra-progreso-ventas" class="bg-slate-900 h-2.5 rounded-full transition-all" style="width: 0%"></div>
        </div>
        <p id="texto-progreso-ventas" class="text-sm text-slate-600">Procesando...</p>
        <p class="text-xs text-slate-400">No cierres ni recargues esta página hasta que termine.</p>
    </div>

    <div id="panel-error-importacion-ventas" class="hidden bg-white rounded-lg shadow p-6">
        <h2 class="text-lg font-semibold mb-3 text-red-700">Hubo un problema</h2>
        <p id="texto-error-ventas" class="text-sm text-slate-600 mb-4"></p>
        <a href="{{ route('ventas.importar.subir') }}" class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800 inline-block">
            Volver a empezar
        </a>
    </div>

    <div id="panel-resultado-importacion-ventas" class="hidden bg-white rounded-lg shadow p-6 space-y-4">
        <div class="flex gap-6 text-sm">
            <div>
                <p class="text-2xl font-semibold text-emerald-700" id="resultado-ventas-creadas">0</p>
                <p class="text-slate-500">Ventas creadas</p>
            </div>
            <div id="resultado-ventas-clientes-contenedor" class="hidden">
                <p class="text-2xl font-semibold text-sky-700" id="resultado-ventas-clientes">0</p>
                <p class="text-slate-500">Clientes nuevos</p>
            </div>
            <div>
                <p class="text-2xl font-semibold text-red-700" id="resultado-ventas-con-error">0</p>
                <p class="text-slate-500">Con error</p>
            </div>
        </div>

        <div id="resultado-ventas-errores-contenedor" class="hidden rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-medium mb-1">Ventas que no se pudieron importar:</p>
            <ul id="resultado-ventas-lista-errores" class="list-disc list-inside space-y-0.5 max-h-64 overflow-y-auto"></ul>
        </div>

        <div class="flex gap-2 pt-2">
            <a href="{{ route('ventas.index') }}" class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                Ver ventas
            </a>
            <a href="{{ route('ventas.importar.subir') }}" class="rounded px-4 py-2 text-sm font-medium text-slate-600 hover:underline">
                Importar otro archivo
            </a>
        </div>
    </div>

    <script>
        (function () {
            const csrfToken = '{{ csrf_token() }}';
            const token = '{{ $token }}';
            const total = {{ (int) $totalVentas }};

            const btnConfirmar = document.getElementById('btn-confirmar-importacion-ventas');
            const panelResumen = document.getElementById('panel-resumen-importacion-ventas');
            const panelProgreso = document.getElementById('panel-progreso-importacion-ventas');
            const panelError = document.getElementById('panel-error-importacion-ventas');
            const panelResultado = document.getElementById('panel-resultado-importacion-ventas');
            const barraProgreso = document.getElementById('barra-progreso-ventas');
            const textoProgreso = document.getElementById('texto-progreso-ventas');

            // Mismo motivo que productos/importar/confirmar.blade.php: avisa
            // si el usuario intenta salir mientras se está importando.
            function avisarAntesDeSalir(evento) {
                evento.preventDefault();
                evento.returnValue = '';
            }

            btnConfirmar.addEventListener('click', async function () {
                if (btnConfirmar.disabled) {
                    return;
                }

                btnConfirmar.disabled = true;
                panelResumen.classList.add('hidden');
                panelProgreso.classList.remove('hidden');

                window.addEventListener('beforeunload', avisarAntesDeSalir);

                let offset = 0;
                let importacionId = null;
                let terminado = false;
                const acumulado = { creadas: 0, clientesCreados: 0, errores: [] };

                try {
                    while (! terminado) {
                        const cuerpo = new FormData();
                        cuerpo.append('_token', csrfToken);
                        cuerpo.append('token', token);
                        cuerpo.append('offset', offset);
                        if (importacionId !== null) {
                            cuerpo.append('importacion_id', importacionId);
                        }

                        const respuesta = await fetch('{{ route('ventas.importar.procesarLote') }}', {
                            method: 'POST',
                            headers: { 'Accept': 'application/json' },
                            body: cuerpo,
                        });

                        const datos = await respuesta.json().catch(() => null);

                        if (! respuesta.ok || ! datos) {
                            const mensajes = datos?.errors ? Object.values(datos.errors).flat() : null;
                            throw new Error(mensajes?.[0] || datos?.mensaje || 'No se pudo completar la importación.');
                        }

                        importacionId = datos.importacion_id;
                        offset = datos.offset_siguiente;
                        terminado = datos.terminado;

                        acumulado.creadas += datos.creadas;
                        acumulado.clientesCreados += datos.clientesCreados;
                        acumulado.errores.push(...datos.errores);

                        const procesadas = Math.min(offset, total);
                        const porcentaje = total > 0 ? Math.round((procesadas / total) * 100) : 100;
                        barraProgreso.style.width = porcentaje + '%';
                        textoProgreso.textContent = `Procesando ${procesadas} de ${total}...`;
                    }

                    mostrarResultadoFinal(acumulado);
                } catch (error) {
                    panelProgreso.classList.add('hidden');
                    panelError.classList.remove('hidden');
                    document.getElementById('texto-error-ventas').textContent = error.message;
                } finally {
                    window.removeEventListener('beforeunload', avisarAntesDeSalir);
                }
            });

            function mostrarResultadoFinal(resultado) {
                panelProgreso.classList.add('hidden');

                document.getElementById('resultado-ventas-creadas').textContent = resultado.creadas;
                document.getElementById('resultado-ventas-con-error').textContent = resultado.errores.length;

                if (resultado.clientesCreados > 0) {
                    document.getElementById('resultado-ventas-clientes').textContent = resultado.clientesCreados;
                    document.getElementById('resultado-ventas-clientes-contenedor').classList.remove('hidden');
                }

                if (resultado.errores.length > 0) {
                    const lista = document.getElementById('resultado-ventas-lista-errores');
                    resultado.errores.forEach(function (error) {
                        const item = document.createElement('li');
                        item.textContent = error;
                        lista.appendChild(item);
                    });
                    document.getElementById('resultado-ventas-errores-contenedor').classList.remove('hidden');
                }

                panelResultado.classList.remove('hidden');
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        })();
    </script>
@endsection
