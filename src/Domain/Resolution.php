<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * The values a product ends up with and the layer each one came from, so the
 * admin can say "inherited from brand X" next to a field.
 */
final class Resolution
{
    /**
     * @param array<string, Layer> $sources Keyed by Field value.
     */
    public function __construct(private readonly array $sources) {}

    /**
     * @return int|string|bool|list<int>|null
     */
    public function get(Field $field): int|string|bool|array|null
    {
        return isset($this->sources[$field->value]) ? $this->sources[$field->value]->get($field) : null;
    }

    public function source(Field $field): ?Layer
    {
        return $this->sources[$field->value] ?? null;
    }

    public function partyId(Field $field): int
    {
        $value = $this->get($field);

        return is_int($value) ? $value : 0;
    }

    public function text(Field $field): string
    {
        $value = $this->get($field);

        return is_string($value) ? $value : '';
    }

    public function flag(Field $field): bool
    {
        return $this->get($field) === true;
    }

    /**
     * @return list<int>
     */
    public function ids(Field $field): array
    {
        $value = $this->get($field);

        return is_array($value) ? $value : [];
    }
}
