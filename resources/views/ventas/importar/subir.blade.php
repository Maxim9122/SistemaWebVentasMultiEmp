@extends('layouts.app')

@section('titulo', 'Importar ventas')

@section('contenido')
    <div class="max-w-lg bg-white rounded-lg shadow p-6">
        <div class="flex items-start justify-between gap-3 mb-4">
            <p class="text-sm text-slate-600">
                Subí el Excel (.xlsx, .xls) o CSV con las ventas/deuda de cuenta corriente de otro sistema. Una fila
                por cada producto vendido — en el siguiente paso vas a poder revisar y ajustar qué columna
                corresponde a cada dato antes de importar nada.
            </p>
            <button type="button" onclick="document.getElementById('modal_guia_excel_ventas').classList.remove('hidden'); document.getElementById('modal_guia_excel_ventas').classList.add('flex');"
                class="shrink-0 text-xs font-medium text-slate-600 border border-slate-300 rounded px-3 py-1.5 hover:bg-slate-50 whitespace-nowrap">
                Guía rápida
            </button>
        </div>

        <form method="POST" action="{{ route('ventas.importar.previsualizar') }}" enctype="multipart/form-data" class="space-y-4">
            @csrf

            <div>
                <label for="archivo" class="block text-sm font-medium mb-1">Archivo</label>
                <input id="archivo" name="archivo" type="file" accept=".xlsx,.xls,.csv" required
                    class="w-full text-sm rounded border border-slate-300 focus:border-slate-500 focus:ring-slate-500">
                <p class="text-xs text-slate-400 mt-1">Máximo 5 MB.</p>
            </div>

            <div class="flex gap-2">
                <button type="submit" class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                    Continuar
                </button>
                <a href="{{ route('ventas.index') }}" class="rounded px-4 py-2 text-sm font-medium text-slate-600 hover:underline">
                    Cancelar
                </a>
            </div>
        </form>

        <a href="{{ route('ventas.importaciones.index') }}" class="block mt-4 text-sm text-slate-500 hover:underline">
            Ver importaciones anteriores / deshacer
        </a>
    </div>

    @php
        $etiquetasCampos = [
            'referencia_venta' => 'N° de comprobante (opcional)',
            'cliente_nombre' => 'Nombre del cliente',
            'cliente_cuit' => 'CUIT/DNI del cliente',
            'cliente_telefono' => 'Teléfono del cliente (opcional)',
            'fecha' => 'Fecha de la venta',
            'producto_nombre' => 'Producto',
            'producto_codigo' => 'Código del producto (opcional)',
            'cantidad' => 'Cantidad',
            'precio_unitario' => 'Precio unitario',
            'monto_fiado' => 'Monto fiado / saldo (opcional)',
        ];
        $sinonimosPorCampo = \App\Services\MapeoColumnasVentaService::sinonimosPorCampo();
    @endphp

    <div id="modal_guia_excel_ventas" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4">
        <div class="bg-white rounded-lg shadow-xl max-w-lg w-full p-6 max-h-[85vh] overflow-y-auto">
            <h2 class="text-lg font-semibold mb-3">Guía rápida para el Excel</h2>

            <p class="text-sm text-slate-600 mb-3">
                Una fila por cada <strong>producto vendido</strong>, no una fila por venta. Si una venta tuvo varios
                productos, repetí el mismo N° de comprobante (o el mismo cliente + la misma fecha, si no tenés esa
                columna) en todas sus filas — así el sistema las agrupa en una sola venta.
            </p>

            <p class="text-sm text-slate-600 mb-3">
                Para identificar al cliente usá el CUIT/DNI o el teléfono siempre que los tengas (podés mapear uno,
                el otro, o los dos) — son la única forma segura de no mezclar a dos clientes con nombres parecidos.
                El teléfono se compara sin importar el formato (con +54, con el 15, con o sin el 0 de larga
                distancia). Si el Excel trae CUIT y teléfono para la misma venta y apuntan a dos clientes distintos,
                el sistema no adivina solo: te va a pedir que confirmes a mano. Sin ninguna de las dos columnas,
                también te va a pedir que confirmes a mano a qué cliente corresponde cada venta.
            </p>

            <p class="text-sm text-slate-600 mb-4">
                No hace falta que las columnas se llamen exactamente igual que en el sistema — reconocemos varios
                nombres habituales de forma automática, y en el paso siguiente vas a poder ajustar a mano cualquiera
                que no se haya reconocido bien.
            </p>

            <div class="space-y-3 mb-4">
                @foreach ($etiquetasCampos as $campo => $etiqueta)
                    <div class="border border-slate-200 rounded p-3">
                        <p class="text-sm font-medium text-slate-800">{{ $etiqueta }}</p>
                        <p class="text-xs text-slate-500 mt-1">
                            Se reconoce si tu columna se llama, por ejemplo:
                            {{ implode(', ', $sinonimosPorCampo[$campo] ?? []) }}.
                        </p>
                    </div>
                @endforeach
            </div>

            <div class="flex justify-end">
                <button type="button"
                    onclick="document.getElementById('modal_guia_excel_ventas').classList.add('hidden'); document.getElementById('modal_guia_excel_ventas').classList.remove('flex');"
                    class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                    Entendido
                </button>
            </div>
        </div>
    </div>
@endsection
