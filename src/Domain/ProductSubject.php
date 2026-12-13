<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * What rule conditions can see of a product: its terms by condition type,
 * category and brand parents included, and its SKU.
 */
final class ProductSubject
{
    /**
     * @param array<string, list<int>> $terms Keyed by ConditionType value.
     */
    public function __construct(
        private readonly array $terms,
        public readonly string $sku,
    ) {}

    /**
     * @return list<int>
     */
    public function terms(ConditionType $type): array
    {
        return $this->terms[$type->value] ?? [];
    }
}
