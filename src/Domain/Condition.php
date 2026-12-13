<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * One condition of a rule: the product matches when it has any of the
 * values. Term conditions compare IDs, the SKU condition compares the start
 * of the SKU without regard to case.
 */
final class Condition
{
    /** @var list<int>|list<string> */
    public readonly array $values;

    /**
     * @param list<int|string> $values
     */
    public function __construct(
        public readonly ConditionType $type,
        array $values,
    ) {
        $this->values = $type->holdsTerms() ? self::ids($values) : self::prefixes($values);
    }

    public function isEmpty(): bool
    {
        return $this->values === [];
    }

    public function matches(ProductSubject $subject): bool
    {
        if (! $this->type->holdsTerms()) {
            $sku = strtolower($subject->sku);

            foreach ($this->values as $prefix) {
                if ($sku !== '' && str_starts_with($sku, strtolower((string) $prefix))) {
                    return true;
                }
            }

            return false;
        }

        return array_intersect($this->values, $subject->terms($this->type)) !== [];
    }

    /**
     * @param list<int|string> $values
     *
     * @return list<int>
     */
    private static function ids(array $values): array
    {
        $ids = array_filter(array_map('intval', $values), static fn(int $id): bool => $id > 0);

        return array_values(array_unique($ids));
    }

    /**
     * @param list<int|string> $values
     *
     * @return list<string>
     */
    private static function prefixes(array $values): array
    {
        $prefixes = array_filter(array_map(static fn($value): string => trim((string) $value), $values), static fn(string $prefix): bool => $prefix !== '');

        return array_values(array_unique($prefixes));
    }
}
