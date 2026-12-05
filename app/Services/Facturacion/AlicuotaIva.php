<?php

namespace App\Services\Facturacion;

/**
 * Alícuotas de IVA habilitadas para Factura A/B (Factura C es Monotributo,
 * nunca discrimina IVA, no usa esta clase). Los Id son el nomenclador fijo
 * de alícuotas de AFIP/ARCA (WSFEv1) — estables desde hace años, los mismos
 * que usan los SDK de facturación electrónica argentina: 3=0%, 4=10,5%,
 * 5=21%, 6=27%, 8=5%, 9=2,5%. Acá solo se habilitan 4 y 5.
 */
class AlicuotaIva
{
    public const OPCIONES = [
        '21' => '21%',
        '10.5' => '10,5%',
    ];

    public const DEFECTO = 21.0;

    private const MAPA_AFIP = [
        '21' => 5,
        '10.5' => 4,
    ];

    public static function codigoAfip(float $alicuota): int
    {
        return self::MAPA_AFIP[self::valor($alicuota)] ?? self::MAPA_AFIP['21'];
    }

    public static function etiqueta(float $alicuota): string
    {
        return self::OPCIONES[self::valor($alicuota)] ?? self::OPCIONES['21'];
    }

    /**
     * Normaliza el float (puede llegar como 21.0, "21.00" por el cast
     * `decimal:2` de Empresa/Factura, 10.5, etc.) a la clave de texto de
     * OPCIONES/MAPA_AFIP, sin depender de cómo esté formateado — también se
     * usa para armar el `value` de inputs/selects que tienen que matchear
     * esas claves en la validación.
     */
    public static function valor(float $alicuota): string
    {
        return rtrim(rtrim(sprintf('%.2f', $alicuota), '0'), '.');
    }
}
