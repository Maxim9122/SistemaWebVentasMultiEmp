<?php

namespace App\Services\VentaPorVoz;

use App\Services\VentaPorVoz\Exceptions\InterpretacionVozException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Capa HTTP pura sobre la API de Mensajes de Anthropic (Claude) — mismo
 * criterio que ClaudeVisionApiClient: sin SDK, sin lógica de negocio. Acá
 * Claude hace SOLO la parte lingüística (de una frase transcripta a "qué se
 * dijo"), nunca sabe a qué producto/cliente real de la empresa corresponde
 * eso — ese matcheo contra el catálogo real lo hace en PHP
 * ResolucionVentaPorVozService, para no mandarle el catálogo entero a
 * Claude en cada pedido (costo/latencia).
 */
class InterpretacionVentaPorVozService
{
    public function configurada(): bool
    {
        return filled(config('services.anthropic.api_key'));
    }

    /**
     * @return array{
     *     items: list<array{producto_mencionado: string, cantidad: float}>,
     *     cliente_mencionado: ?string,
     *     forma_pago_mencionada: ?string,
     *     tipo_comprobante_mencionado: ?string,
     *     tipo_factura_mencionada: ?string,
     * }
     *
     * @throws InterpretacionVozException si falla la conexión, la API
     *                                     devuelve un error, o la respuesta
     *                                     no cumple el schema esperado. Una
     *                                     transcripción sin ningún producto
     *                                     ni dato reconocible NO es un
     *                                     error — devuelve items: [] con el
     *                                     resto en null, el caller sigue
     *                                     andando igual.
     */
    public function interpretar(string $transcripcion): array
    {
        $this->asegurarConfigurada();

        try {
            $response = Http::withHeaders([
                'x-api-key' => config('services.anthropic.api_key'),
                'anthropic-version' => '2023-06-01',
            ])
                ->timeout(25)
                ->post('https://api.anthropic.com/v1/messages', [
                    'model' => config('services.anthropic.text_model'),
                    'max_tokens' => 1024,
                    'messages' => [[
                        'role' => 'user',
                        'content' => $this->prompt($transcripcion),
                    ]],
                    'output_config' => ['format' => $this->jsonSchema()],
                ]);
        } catch (ConnectionException $e) {
            throw new InterpretacionVozException(
                'No se pudo contactar al servicio de interpretación de voz. Probá de nuevo en unos segundos.',
                previous: $e,
            );
        }

        if ($response->failed()) {
            throw new InterpretacionVozException(
                'El servicio de interpretación de voz devolvió un error. Probá de nuevo en unos segundos.'
            );
        }

        $texto = $this->primerBloqueDeTexto($response->json('content', []));
        $datos = $texto !== null ? json_decode($texto, true) : null;

        if (! $this->tieneFormaEsperada($datos)) {
            throw new InterpretacionVozException(
                'No se pudo interpretar lo que se dijo. Probá repitiendo la frase de forma más clara, o cargá los productos a mano.'
            );
        }

        return $datos;
    }

    private function prompt(string $transcripcion): string
    {
        return <<<TEXTO
            Transcripción de una frase dicha en voz alta por el cajero/vendedor de un
            comercio argentino, para cargar una venta: "{$transcripcion}"

            Extraé SOLO lo que se dijo explícitamente, sin inventar ni asumir valores por
            defecto — cualquier dato no mencionado va como null.

            - items: cada producto mencionado, con producto_mencionado (el nombre o
              descripción tal como se dijo, sin corregir ortografía) y cantidad (el
              número dicho, puede ser decimal: "medio kilo" = 0.5, "dos kilos y medio" =
              2.5, "tres" = 3). No se sabe de antemano si esa cantidad es un peso en
              kilos o una cantidad de unidades — no lo decidas vos, cada producto real
              del catálogo ya sabe cuál de las dos le corresponde. Si no se mencionó
              ningún producto, items es una lista vacía.
            - cliente_mencionado: el nombre del cliente si se dijo, si no null.
            - forma_pago_mencionada: una de "efectivo", "tarjeta", "transferencia",
              "fiado" (fiado / cuenta corriente / a cuenta), o null si no se mencionó
              ninguna o se mencionó Mercado Pago/QR (ese medio no se puede cargar por
              voz todavía).
            - tipo_comprobante_mencionado: "factura" o "remito" si se dijo, si no null.
            - tipo_factura_mencionada: "A", "B" o "C" si se dijo el tipo de factura, si
              no null.
            TEXTO;
    }

    private function jsonSchema(): array
    {
        return [
            'type' => 'json_schema',
            'schema' => [
                'type' => 'object',
                'properties' => [
                    'items' => [
                        'type' => 'array',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'producto_mencionado' => ['type' => 'string'],
                                'cantidad' => ['type' => 'number'],
                            ],
                            'required' => ['producto_mencionado', 'cantidad'],
                            'additionalProperties' => false,
                        ],
                    ],
                    'cliente_mencionado' => ['type' => ['string', 'null']],
                    'forma_pago_mencionada' => [
                        'anyOf' => [
                            ['type' => 'string', 'enum' => ['efectivo', 'tarjeta', 'transferencia', 'fiado']],
                            ['type' => 'null'],
                        ],
                    ],
                    'tipo_comprobante_mencionado' => [
                        'anyOf' => [
                            ['type' => 'string', 'enum' => ['remito', 'factura']],
                            ['type' => 'null'],
                        ],
                    ],
                    'tipo_factura_mencionada' => [
                        'anyOf' => [
                            ['type' => 'string', 'enum' => ['A', 'B', 'C']],
                            ['type' => 'null'],
                        ],
                    ],
                ],
                'required' => [
                    'items',
                    'cliente_mencionado',
                    'forma_pago_mencionada',
                    'tipo_comprobante_mencionado',
                    'tipo_factura_mencionada',
                ],
                'additionalProperties' => false,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $bloques
     */
    private function primerBloqueDeTexto(array $bloques): ?string
    {
        foreach ($bloques as $bloque) {
            if (($bloque['type'] ?? null) === 'text') {
                return $bloque['text'];
            }
        }

        return null;
    }

    private function tieneFormaEsperada(mixed $datos): bool
    {
        return is_array($datos)
            && isset($datos['items'])
            && is_array($datos['items'])
            && array_key_exists('cliente_mencionado', $datos)
            && array_key_exists('forma_pago_mencionada', $datos)
            && array_key_exists('tipo_comprobante_mencionado', $datos)
            && array_key_exists('tipo_factura_mencionada', $datos);
    }

    private function asegurarConfigurada(): void
    {
        if (! $this->configurada()) {
            throw new \RuntimeException('ANTHROPIC_API_KEY no está configurada.');
        }
    }
}
