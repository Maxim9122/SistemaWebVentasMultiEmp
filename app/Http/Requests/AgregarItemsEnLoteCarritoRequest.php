<?php

namespace App\Http\Requests;

use App\Models\Producto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Alta de varios ítems de una sola vez en el carrito — usada por la revisión
 * de voz (ver CarritoController::agregarItemsEnLote()), nunca por el alta
 * manual de un solo producto (esa sigue siendo AgregarItemCarritoRequest).
 *
 * Mismo tope de 30 que AgregarItemCargaRapidaRequest, mismo motivo: esto
 * viene de una frase dicha de una sola vez, no de una selección masiva.
 */
class AgregarItemsEnLoteCarritoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.producto_id' => [
                'required',
                'integer',
                Rule::exists('productos', 'id')
                    ->where('empresa_id', $this->user()->empresa_id)
                    ->where('activo', true),
            ],
            'items.*.cantidad' => ['nullable', 'integer', 'min:1'],
            'items.*.precio_unitario' => ['nullable', 'numeric', 'min:0'],
            // Puramente informativo (ticket/reportes) — nunca obligatorio.
            'items.*.peso_kg' => ['nullable', 'numeric', 'min:0.001'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $itemsEnviados = $this->input('items', []);

            if (! is_array($itemsEnviados)) {
                return;
            }

            $idsValidos = array_filter(array_map(
                fn ($item) => is_array($item) && is_numeric($item['producto_id'] ?? null) ? (int) $item['producto_id'] : null,
                $itemsEnviados,
            ));

            if ($idsValidos === []) {
                return;
            }

            $productos = Producto::where('empresa_id', $this->user()->empresa_id)
                ->whereIn('id', $idsValidos)
                ->get()
                ->keyBy('id');

            foreach ($itemsEnviados as $indice => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $producto = $productos->get((int) ($item['producto_id'] ?? 0));

                if (! $producto) {
                    continue;
                }

                // Un producto por peso no tiene "precio de catálogo" (ver
                // CarritoController::resolverPrecio()) — el precio es
                // siempre el que se cargó a mano, obligatorio acá. El resto
                // de los productos no tienen eso, pero sí necesitan una
                // cantidad real (acá "nullable" en rules() es solo para no
                // chocar con los por peso, no para dejarla vacía de verdad).
                if ($producto->esPorPeso()) {
                    if (blank($item['precio_unitario'] ?? null)) {
                        $validator->errors()->add(
                            "items.{$indice}.precio_unitario",
                            "\"{$producto->nombre}\" es un producto por peso — necesita indicar el precio.",
                        );
                    }
                } elseif (blank($item['cantidad'] ?? null)) {
                    $validator->errors()->add(
                        "items.{$indice}.cantidad",
                        "Falta la cantidad de \"{$producto->nombre}\".",
                    );
                }
            }
        });
    }
}
