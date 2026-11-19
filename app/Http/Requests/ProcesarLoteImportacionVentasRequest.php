<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Validator;

class ProcesarLoteImportacionVentasRequest extends FormRequest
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
            'token' => ['required', 'string'],
            'offset' => ['required', 'integer', 'min:0'],
            // null en el primer lote (todavía no existe) — los siguientes
            // lotes lo mandan para seguir acumulando en la misma importación
            // en vez de crear una nueva por cada lote.
            'importacion_id' => ['nullable', 'integer'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (! $this->datosImportacion()) {
                $validator->errors()->add('token', 'La importación expiró o no es válida. Volvé a subir el archivo.');
            }
        });
    }

    /**
     * @return array{empresa_id: int, ruta: string, encabezados: list<string>, nombre_archivo: string, mapeo: array<int, string|null>, grupos: array}|null
     */
    public function datosImportacion(): ?array
    {
        $datos = Cache::get('import-ventas:'.$this->input('token'));

        if (! $datos || $datos['empresa_id'] !== $this->user()->empresa_id || ! isset($datos['grupos'])) {
            return null;
        }

        return $datos;
    }
}
