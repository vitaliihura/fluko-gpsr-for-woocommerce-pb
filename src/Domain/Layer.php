<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * The values one level sets: a variation, a product, a brand or category
 * term, or the store defaults.
 */
final class Layer
{
    /** @var array<string, int|string|bool|list<int>> */
    private array $values = [];

    /**
     * @param array<string, mixed> $values Raw values keyed by Field value.
     */
    public function __construct(
        public readonly Level $level,
        public readonly int $ref = 0,
        array $values = [],
    ) {
        foreach (Field::cases() as $field) {
            $value = $field->normalize($values[$field->value] ?? null);

            if ($value !== null) {
                $this->values[$field->value] = $value;
            }
        }
    }

    public function has(Field $field): bool
    {
        return array_key_exists($field->value, $this->values);
    }

    /**
     * @return int|string|bool|list<int>|null
     */
    public function get(Field $field): int|string|bool|array|null
    {
        return $this->values[$field->value] ?? null;
    }

    /**
     * The value as a form field holds it: digits, text, yes or no, or IDs
     * separated by commas; empty when the layer does not set the field.
     */
    public function formValue(Field $field): string
    {
        $value = $this->get($field);

        return match (true) {
            $value === null => '',
            $value === true => 'yes',
            $value === false => 'no',
            is_array($value) => implode(',', $value),
            default => (string) $value,
        };
    }

    /**
     * @return array<string, int|string|bool|list<int>>
     */
    public function values(): array
    {
        return $this->values;
    }

    public function isEmpty(): bool
    {
        return $this->values === [];
    }
}
