<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * A value of the product safety record and how it is inherited.
 *
 * A layer that does not set a field passes it on to the next level. Values
 * that identify one product, its model and MPN, are not inherited from
 * brands, categories or the store.
 */
enum Field: string
{
    /** Battery values: none, supplied with the product, built into it. */
    public const BATTERY = ['none', 'included', 'built_in'];

    case Manufacturer = 'manufacturer';
    case ResponsiblePerson = 'responsible_person';
    case Importer = 'importer';
    case Warnings = 'warnings';
    case NoWarnings = 'no_warnings';
    case Documents = 'documents';
    case Pictograms = 'pictograms';
    case Excluded = 'excluded';
    case Model = 'model';
    case Mpn = 'mpn';
    // Durability, repair and battery information under Directive 2024/825
    // and Regulation 2023/1542, shown with the safety data.
    case GuaranteeYears = 'guarantee_years';
    case SoftwareUpdates = 'software_updates';
    case RepairClass = 'repair_class';
    case RepairInfo = 'repair_info';
    case Battery = 'battery';
    // The batch or serial number in stock now; order lines keep the one
    // they shipped with, so a recall can reach the buyers of one batch.
    case Batch = 'batch';

    public function inheritsFrom(Level $level): bool
    {
        return match ($this) {
            self::Model, self::Mpn, self::RepairClass, self::Batch => $level === Level::Variation || $level === Level::Product,
            default => true,
        };
    }

    /**
     * Brings a stored value to its canonical type. Null means the layer does
     * not set the field.
     *
     * @return int|string|bool|list<int>|null
     */
    public function normalize(mixed $value): int|string|bool|array|null
    {
        return match ($this) {
            self::Manufacturer, self::ResponsiblePerson, self::Importer => self::positiveInt($value),
            self::Warnings, self::Model, self::Mpn, self::SoftwareUpdates, self::RepairInfo, self::Batch => self::text($value),
            self::GuaranteeYears => self::years($value),
            self::RepairClass => self::oneOf($value, ['A', 'B', 'C', 'D', 'E']),
            self::Battery => self::oneOf($value, self::BATTERY),
            self::NoWarnings, self::Excluded => self::flag($value),
            self::Documents => self::ids($value),
            self::Pictograms => self::pictograms($value),
        };
    }

    private static function positiveInt(mixed $value): ?int
    {
        if (is_int($value) || (is_string($value) && ctype_digit(trim($value)))) {
            $id = (int) $value;

            return $id > 0 ? $id : null;
        }

        return null;
    }

    /**
     * A producer's durability guarantee counts only above the two years of
     * the legal guarantee. The EU label shows whole or half years.
     */
    private static function years(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            $value = (string) $value;
        }

        if (! is_string($value) || preg_match('/^\s*(\d{1,2})(?:[.,](0|5))?\s*$/', $value, $m) !== 1) {
            return null;
        }

        $years = (int) $m[1] + (($m[2] ?? '0') === '5' ? 0.5 : 0.0);

        if ($years <= 2) {
            return null;
        }

        return $years === floor($years) ? (string) (int) $years : number_format($years, 1, '.', '');
    }

    /**
     * @param list<string> $allowed
     */
    private static function oneOf(mixed $value, array $allowed): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        foreach ($allowed as $option) {
            if (strcasecmp($value, $option) === 0) {
                return $option;
            }
        }

        return null;
    }

    private static function text(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private static function flag(mixed $value): ?bool
    {
        return match (true) {
            $value === true, $value === 'yes', $value === '1', $value === 1 => true,
            $value === false, $value === 'no', $value === '0', $value === 0 => false,
            default => null,
        };
    }

    /**
     * Pictogram numbers in their Annex V order, unknown codes dropped.
     *
     * @return list<int>|null
     */
    private static function pictograms(mixed $value): ?array
    {
        if (is_string($value)) {
            $value = $value === '' ? [] : explode(',', $value);
        }

        if (! is_array($value)) {
            return null;
        }

        $numbers = [];

        foreach ($value as $item) {
            $pictogram = Pictogram::parse($item);

            if ($pictogram !== null) {
                $numbers[$pictogram->value] = $pictogram->value;
            }
        }

        ksort($numbers);

        return $numbers === [] ? null : array_values($numbers);
    }

    /**
     * @return list<int>|null
     */
    private static function ids(mixed $value): ?array
    {
        if (is_string($value)) {
            $value = $value === '' ? [] : explode(',', $value);
        }

        if (! is_array($value)) {
            return null;
        }

        $ids = [];

        foreach ($value as $item) {
            $id = self::positiveInt(is_string($item) ? trim($item) : $item);

            if ($id !== null && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids === [] ? null : $ids;
    }
}
