<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * The nine hazard pictograms of the Globally Harmonised System, as listed in
 * Annex V of Regulation (EC) 1272/2008. Stored by their number.
 */
enum Pictogram: int
{
    case Explosive = 1;
    case Flammable = 2;
    case Oxidising = 3;
    case CompressedGas = 4;
    case Corrosive = 5;
    case AcuteToxicity = 6;
    case Harmful = 7;
    case HealthHazard = 8;
    case Environment = 9;

    public function code(): string
    {
        return sprintf('GHS%02d', $this->value);
    }

    /**
     * Accepts 7, "7", "GHS07" or "ghs7", as a CSV file may hold it.
     */
    public static function parse(mixed $value): ?self
    {
        if (is_string($value) && preg_match('/^\s*(?:ghs)?0*([1-9])\s*$/i', $value, $match) === 1) {
            $value = (int) $match[1];
        }

        return is_int($value) ? self::tryFrom($value) : null;
    }
}
