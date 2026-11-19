<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ResolverClientesImportacionVentasRequest extends FormRequest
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
            'resolucion' => ['required', 'array'],
            'resolucion.*.tipo' => ['required', 'string', 'in:existente,nuevo'],
            'resolucion.*.cliente_id' => [
                'required_if:resolucion.*.tipo,existente',
                'nullable',
                'integer',
                Rule::exists('clientes', 'id')->where('empresa_id', $this->user()->empresa_id),
            ],
            'resolucion.*.nombre_nuevo' => ['required_if:resolucion.*.tipo,nuevo', 'nullable', 'string', 'max:255'],
            'resolucion.*.cuit_nuevo' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $datos = $this->datosImportacion();

            if (! $datos) {
                $validator->errors()->add('token', 'La importación expiró o no es válida. Volvé a subir el archivo.');

                return;
            }

            $resolucion = $this->input('resolucion', []);

            foreach ($datos['grupos'] as $indice => $grupo) {
                if ($grupo['resolucion']['tipo'] !== 'pendiente') {
                    continue;
                }

                if (! isset($resolucion[$indice])) {
                    $validator->errors()->add("resolucion.{$indice}", 'Falta resolver el cliente de esta venta.');
                }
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
