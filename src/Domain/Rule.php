<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * A stored assignment: products that meet every condition inherit the values
 * of the rule, unless the product or variation sets its own.
 */
final class Rule
{
    /** Fields a rule may set. Model and MPN belong to one product only. */
    public const FIELDS = [
        Field::Manufacturer,
        Field::ResponsiblePerson,
        Field::Importer,
        Field::Warnings,
        Field::NoWarnings,
        Field::Pictograms,
        Field::Excluded,
        Field::GuaranteeYears,
        Field::SoftwareUpdates,
        Field::RepairInfo,
        Field::Battery,
    ];

    /** @var list<Condition> */
    public readonly array $conditions;

    public readonly Layer $layer;

    /**
     * @param list<Condition>     $conditions
     * @param array<string, mixed> $values Keyed by Field value.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly bool $enabled,
        array $conditions,
        array $values,
    ) {
        $this->conditions = array_values(array_filter($conditions, static fn(Condition $condition): bool => ! $condition->isEmpty()));
        $allowed = array_map(static fn(Field $field): string => $field->value, self::FIELDS);
        $this->layer = new Layer(Level::Rule, $id, array_intersect_key($values, array_flip($allowed)));
    }

    /**
     * A rule without conditions would silently cover the whole catalogue;
     * that is what the store defaults are for, so it matches nothing.
     */
    public function matches(ProductSubject $subject): bool
    {
        if (! $this->enabled || $this->conditions === []) {
            return false;
        }

        foreach ($this->conditions as $condition) {
            if (! $condition->matches($subject)) {
                return false;
            }
        }

        return true;
    }

    public function condition(ConditionType $type): ?Condition
    {
        foreach ($this->conditions as $condition) {
            if ($condition->type === $type) {
                return $condition;
            }
        }

        return null;
    }

    /**
     * @return array{id: int, name: string, enabled: bool, conditions: array<string, list<int>|list<string>>, values: array<string, int|string|bool|list<int>>}
     */
    public function toArray(): array
    {
        $conditions = [];

        foreach ($this->conditions as $condition) {
            $conditions[$condition->type->value] = $condition->values;
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'enabled' => $this->enabled,
            'conditions' => $conditions,
            'values' => $this->layer->values(),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $conditions = [];
        $stored = is_array($data['conditions'] ?? null) ? $data['conditions'] : [];

        foreach (ConditionType::cases() as $type) {
            $values = $stored[$type->value] ?? [];
            $conditions[] = new Condition($type, is_array($values) ? array_values($values) : []);
        }

        return new self(
            (int) ($data['id'] ?? 0),
            trim((string) ($data['name'] ?? '')),
            (bool) ($data['enabled'] ?? true),
            $conditions,
            is_array($data['values'] ?? null) ? $data['values'] : [],
        );
    }
}
