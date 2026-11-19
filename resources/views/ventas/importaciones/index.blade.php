@extends('layouts.app')

@section('titulo', 'Importaciones de ventas')

@section('contenido')
    <div class="mb-4">
        <a href="{{ route('ventas.index') }}" class="text-sm text-slate-500 hover:underline">&larr; Volver a Ventas</a>
    </div>

    <div class="bg-white rounded-lg shadow divide-y">
        @forelse ($importaciones as $importacion)
            <div class="p-4 flex items-center justify-between gap-4">
                <div>
                    <p class="font-medium">{{ $importacion->nombre_archivo }}</p>
                    <p class="text-sm text-slate-500">
                        {{ $importacion->created_at->format('d/m/Y H:i') }} · {{ $importacion->usuario->name ?? '—' }}
                    </p>
                    <p class="text-sm text-slate-500">
                        {{ $importacion->ventas_creadas_count }} {{ Str::plural('venta', $importacion->ventas_creadas_count) }} creadas
                        @if ($importacion->clientes_creados_count > 0)
                            · {{ $importacion->clientes_creados_count }} {{ Str::plural('cliente', $importacion->clientes_creados_count) }} nuevo{{ $importacion->clientes_creados_count === 1 ? '' : 's' }}
                        @endif
                        · ${{ number_format($importacion->monto_total_importado, 2, ',', '.') }} importados
                        · {{ $importacion->errores_count }} errores
                    </p>
                </div>
                <div class="flex items-center gap-3 shrink-0">
                    @if ($importacion->fueRevertida())
                        <span class="text-xs font-medium rounded px-2 py-1 bg-slate-200 text-slate-700">
                            Revertida el {{ $importacion->revertida_at->format('d/m/Y H:i') }}
                        </span>
                    @else
                        <form method="POST" action="{{ route('ventas.importaciones.deshacer', $importacion) }}"
                            onsubmit="return confirm('¿Deshacer esta importación? Las ventas creadas se van a borrar. Los clientes que se crearon en el proceso NO se eliminan. Esta acción no se puede deshacer.');">
                            @csrf
                            <button type="submit" class="text-sm text-red-600 hover:underline">Deshacer</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <p class="p-4 text-sm text-slate-500">Todavía no se importó ninguna venta.</p>
        @endforelse
    </div>
@endsection
