<?php

namespace App\Http\Requests;

use App\Services\MapeoColumnasVentaService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Validator;

class ConfirmarMapeoImportacionVentasRequest extends FormRequest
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
            'mapeo' => ['required', 'array'],
            'mapeo.*' => ['nullable', 'string', 'in:'.implode(',', MapeoColumnasVentaService::CAMPOS)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (! $this->datosImportacion()) {
                $validator->errors()->add('token', 'La importación expiró o no es válida. Volvé a subir el archivo.');

                return;
            }

            $mapeo = array_filter($this->input('mapeo', []));

            foreach (['fecha', 'producto_nombre', 'cantidad', 'precio_unitario'] as $campoObligatorio) {
                if (! in_array($campoObligatorio, $mapeo, true)) {
                    $validator->errors()->add('mapeo', 'Tenés que asignar alguna columna al campo "'.$campoObligatorio.'".');
                }
            }

            if (! in_array('cliente_nombre', $mapeo, true) && ! in_array('cliente_cuit', $mapeo, true) && ! in_array('cliente_telefono', $mapeo, true)) {
                $validator->errors()->add('mapeo', 'Tenés que asignar al menos una columna a "Nombre del cliente", "CUIT/DNI del cliente" o "Teléfono del cliente" — si no, no hay forma de identificar a quién corresponde cada venta.');
            }

            if (count(array_diff_assoc($mapeo, array_unique($mapeo))) > 0) {
                $validator->errors()->add('mapeo', 'No podés asignar dos columnas al mismo campo.');
            }
        });
    }

    /**
     * @return array{empresa_id: int, ruta: string, encabezados: list<string>, nombre_archivo: string}|null
     */
    public function datosImportacion(): ?array
    {
        $datos = Cache::get('import-ventas:'.$this->input('token'));

        if (! $datos || $datos['empresa_id'] !== $this->user()->empresa_id) {
            return null;
        }

        return $datos;
    }
}
