{{--
    Selector de unidad con opción "Otra" (texto libre) — ver el comentario en
    Producto::UNIDADES. Variables esperadas:
    - $prefijoUnidad: string para que los ids no choquen cuando este parcial
      se incluye más de una vez en la misma página (el modal de edición en
      productos/index.blade.php usa "editar_producto_", create/edit usan "").
    - $valorUnidadInicial: valor ya cargado (null/'' si no hay ninguno
      todavía) — en el modal de edición no se usa, ese campo se llena
      dinámicamente en JS al abrir el modal (ver index.blade.php).
--}}
@php
    $prefijoUnidad = $prefijoUnidad ?? '';
    $valorUnidadInicial = $valorUnidadInicial ?? null;
@endphp
<div>
    <label for="{{ $prefijoUnidad }}unidad_select" class="block text-sm font-medium mb-1">Unidad</label>
    <select id="{{ $prefijoUnidad }}unidad_select"
        class="w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
        @foreach (\App\Models\Producto::UNIDADES as $opcionUnidad)
            <option value="{{ $opcionUnidad }}">{{ $opcionUnidad }}</option>
        @endforeach
        <option value="__otra__">Otra (escribir)...</option>
    </select>
    <input id="{{ $prefijoUnidad }}unidad" name="unidad" type="text" value="{{ $valorUnidadInicial }}"
        placeholder="Escribí la unidad" autocomplete="off"
        class="hidden mt-2 w-full rounded border border-slate-300 text-sm focus:border-slate-500 focus:ring-slate-500">
</div>
