<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Recalls;

use Fluko\Gpsr\Domain\Recall;

defined('ABSPATH') || exit;

/**
 * Recalls live in one autoloaded option: product pages check the active
 * ones on every view, and a shop has a few recalls in its life.
 */
final class RecallRepository
{
    public const OPTION = 'fluko_gpsr_recalls';

    /** @var list<Recall>|null */
    private ?array $recalls = null;

    public function __construct()
    {
        add_action('update_option_' . self::OPTION, [$this, 'forget'], 1, 0);
        add_action('add_option_' . self::OPTION, [$this, 'forget'], 1, 0);
        add_action('delete_option_' . self::OPTION, [$this, 'forget'], 1, 0);
    }

    /**
     * @return list<Recall> Newest first.
     */
    public function all(): array
    {
        if ($this->recalls !== null) {
            return $this->recalls;
        }

        $stored = get_option(self::OPTION, []);
        $rows = is_array($stored) && is_array($stored['recalls'] ?? null) ? $stored['recalls'] : [];
        $recalls = [];

        foreach ($rows as $row) {
            if (is_array($row) && (int) ($row['id'] ?? 0) > 0) {
                $recalls[] = Recall::fromArray($row);
            }
        }

        usort($recalls, static fn(Recall $a, Recall $b): int => $b->id <=> $a->id);

        return $this->recalls = $recalls;
    }

    /**
     * @return list<Recall>
     */
    public function active(): array
    {
        return array_values(array_filter($this->all(), static fn(Recall $recall): bool => $recall->isActive()));
    }

    public function get(int $id): ?Recall
    {
        foreach ($this->all() as $recall) {
            if ($recall->id === $id) {
                return $recall;
            }
        }

        return null;
    }

    /**
     * Active recalls that cover the product or its parent.
     *
     * @return list<Recall>
     */
    public function forProduct(\WC_Product $product): array
    {
        $parent = $product->get_parent_id();

        return array_values(array_filter($this->active(), static fn(Recall $recall): bool => $recall->covers($product->get_id(), $parent)));
    }

    public function save(Recall $recall): Recall
    {
        $recalls = $this->all();

        if ($recall->id === 0) {
            $recall = $recall->with(['id' => $this->nextId()]);
            $recalls[] = $recall;
        } else {
            $recalls = array_map(static fn(Recall $stored): Recall => $stored->id === $recall->id ? $recall : $stored, $recalls);
        }

        $this->write($recalls);

        return $recall;
    }

    public function delete(int $id): void
    {
        $this->write(array_values(array_filter($this->all(), static fn(Recall $recall): bool => $recall->id !== $id)));
    }

    public function forget(): void
    {
        $this->recalls = null;
    }

    private function nextId(): int
    {
        $stored = get_option(self::OPTION, []);
        $last = is_array($stored) ? (int) ($stored['last_id'] ?? 0) : 0;
        $ids = array_map(static fn(Recall $recall): int => $recall->id, $this->all());

        return max($last, $ids === [] ? 0 : max($ids)) + 1;
    }

    /**
     * @param list<Recall> $recalls
     */
    private function write(array $recalls): void
    {
        $stored = get_option(self::OPTION, []);
        $last = is_array($stored) ? (int) ($stored['last_id'] ?? 0) : 0;
        $ids = array_map(static fn(Recall $recall): int => $recall->id, $recalls);

        update_option(self::OPTION, [
            'last_id' => max($last, $ids === [] ? 0 : max($ids)),
            'recalls' => array_map(static fn(Recall $recall): array => $recall->toArray(), $recalls),
        ], true);

        $this->recalls = null;
    }
}
