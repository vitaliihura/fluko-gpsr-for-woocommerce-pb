<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * Where a responsible person may be established. The regulation applies in
 * the European Economic Area, so Iceland, Liechtenstein and Norway count
 * alongside the 27 member states. Codes follow ISO 3166-1 as WooCommerce
 * stores them, Greece included as GR.
 */
final class Countries
{
    private const EEA = [
        'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU',
        'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK',
        'IS', 'LI', 'NO',
    ];

    public static function isEea(string $code): bool
    {
        return in_array(strtoupper($code), self::EEA, true);
    }

    /**
     * @return list<string>
     */
    public static function eea(): array
    {
        return self::EEA;
    }
}
