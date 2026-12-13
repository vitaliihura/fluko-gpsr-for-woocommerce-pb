<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Rules;

use Fluko\Gpsr\Domain\Rule;

defined('ABSPATH') || exit;

/**
 * Rules live in one autoloaded option, in the order they apply: the product
 * page reads them on every view, and a shop has a handful, not thousands.
 */
final class RuleRepository
{
    public const OPTION = 'fluko_gpsr_rules';

    /** @var list<Rule>|null */
    private ?array $rules = null;

    public function __construct()
    {
        // Another request or a test may write the option directly.
        add_action('update_option_' . self::OPTION, [$this, 'forget'], 1, 0);
        add_action('add_option_' . self::OPTION, [$this, 'forget'], 1, 0);
        add_action('delete_option_' . self::OPTION, [$this, 'forget'], 1, 0);
    }

    /**
     * @return list<Rule> In the order they apply.
     */
    public function all(): array
    {
        if ($this->rules !== null) {
            return $this->rules;
        }

        $stored = get_option(self::OPTION, []);
        $rows = is_array($stored) && is_array($stored['rules'] ?? null) ? $stored['rules'] : [];
        $rules = [];

        foreach ($rows as $row) {
            if (is_array($row) && (int) ($row['id'] ?? 0) > 0) {
                $rules[] = Rule::fromArray($row);
            }
        }

        return $this->rules = $rules;
    }

    public function get(int $id): ?Rule
    {
        foreach ($this->all() as $rule) {
            if ($rule->id === $id) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * Stores the rule in its place, or last when it is new.
     */
    public function save(Rule $rule): Rule
    {
        $rules = $this->all();

        if ($rule->id === 0) {
            $data = $rule->toArray();
            $data['id'] = $this->nextId();
            $rule = Rule::fromArray($data);
            $rules[] = $rule;
        } else {
            $rules = array_map(static fn(Rule $stored): Rule => $stored->id === $rule->id ? $rule : $stored, $rules);
        }

        $this->write($rules);

        return $rule;
    }

    public function delete(int $id): void
    {
        $this->write(array_values(array_filter($this->all(), static fn(Rule $rule): bool => $rule->id !== $id)));
    }

    /**
     * Moves a rule one place up (-1) or down (1).
     */
    public function move(int $id, int $step): void
    {
        $rules = $this->all();
        $from = null;

        foreach ($rules as $index => $rule) {
            if ($rule->id === $id) {
                $from = $index;
            }
        }

        $to = $from === null ? null : $from + ($step < 0 ? -1 : 1);

        if ($from === null || $to === null || ! isset($rules[$to])) {
            return;
        }

        [$rules[$from], $rules[$to]] = [$rules[$to], $rules[$from]];
        $this->write(array_values($rules));
    }

    public function forget(): void
    {
        $this->rules = null;
    }

    private function nextId(): int
    {
        $stored = get_option(self::OPTION, []);
        $last = is_array($stored) ? (int) ($stored['last_id'] ?? 0) : 0;
        $ids = array_map(static fn(Rule $rule): int => $rule->id, $this->all());

        // IDs are never reused: a deleted rule's ID stays out of indexes and logs.
        return max($last, $ids === [] ? 0 : max($ids)) + 1;
    }

    /**
     * @param list<Rule> $rules
     */
    private function write(array $rules): void
    {
        $stored = get_option(self::OPTION, []);
        $last = is_array($stored) ? (int) ($stored['last_id'] ?? 0) : 0;
        $ids = array_map(static fn(Rule $rule): int => $rule->id, $rules);

        update_option(self::OPTION, [
            'last_id' => max($last, $ids === [] ? 0 : max($ids)),
            'rules' => array_map(static fn(Rule $rule): array => $rule->toArray(), $rules),
        ], true);

        $this->rules = $rules;
    }
}
