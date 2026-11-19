@extends('layouts.app')

@section('titulo', 'Confirmar importación de ventas')

@php
    $etiquetas = [
        'referencia_venta' => 'N° de comprobante',
        'cliente_nombre' => 'Nombre del cliente',
        'cliente_cuit' => 'CUIT/DNI del cliente',
        'cliente_telefono' => 'Teléfono del cliente',
        'fecha' => 'Fecha de la venta',
        'producto_nombre' => 'Producto',
        'producto_codigo' => 'Código del producto',
        'cantidad' => 'Cantidad',
        'precio_unitario' => 'Precio unitario',
        'monto_fiado' => 'Monto fiado / saldo',
    ];
@endphp

@section('contenido')
    <div class="bg-white rounded-lg shadow p-6">
        <p class="text-sm text-slate-600 mb-4">
            Revisá que cada columna del Excel esté asignada al campo correcto. Ya propusimos una asignación —
            ajustá lo que haga falta. Cada fila es un producto vendido: el sistema las agrupa en ventas usando el
            N° de comprobante (o, si no lo mapeás, el cliente + la fecha).
        </p>

        <form method="POST" action="{{ route('ventas.importar.confirmar') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <div class="overflow-x-auto">
                <table class="w-full text-sm mb-4">
                    <thead class="bg-slate-50 text-slate-500 text-left">
                        <tr>
                            <th class="px-3 py-2 font-medium">Columna del Excel</th>
                            <th class="px-3 py-2 font-medium">Ejemplo</th>
                            <th class="px-3 py-2 font-medium">Se importa como</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        @foreach ($encabezados as $indice => $encabezado)
                            <tr>
                                <td class="px-3 py-2 font-medium">{{ $encabezado !== '' ? $encabezado : '(sin nombre)' }}</td>
                                <td class="px-3 py-2 text-slate-500">{{ $preview[0][$indice] ?? '—' }}</td>
                                <td class="px-3 py-2">
                                    <select name="mapeo[{{ $indice }}]" class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
                                        <option value="">Ignorar esta columna</option>
                                        @foreach ($campos as $campo)
                                            <option value="{{ $campo }}" @selected(($sugerencias[$indice] ?? null) === $campo)>
                                                {{ $etiquetas[$campo] }}
                                            </option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <p class="text-xs text-slate-400 mb-4">Se van a leer {{ $filasTotales }} {{ Str::plural('fila', $filasTotales) }} del archivo.</p>

            <div class="flex gap-2">
                <button type="submit" class="rounded bg-slate-900 text-white px-4 py-2 text-sm font-medium hover:bg-slate-800">
                    Continuar
                </button>
                <a href="{{ route('ventas.importar.subir') }}" class="rounded px-4 py-2 text-sm font-medium text-slate-600 hover:underline">
                    Cancelar
                </a>
            </div>
        </form>
    </div>
@endsection
