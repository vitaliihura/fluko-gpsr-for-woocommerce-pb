<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Migration;

defined('ABSPATH') || exit;

/**
 * Another GPSR plugin whose data can be copied over.
 *
 * Values are keyed by Field value: contacts as SourceParty, documents as a
 * list of attachment IDs or URLs, warnings as HTML, the rest as text. A
 * source only reads; nothing it holds is changed or deleted.
 */
interface Source
{
    public function id(): string;

    public function label(): string;

    /**
     * Products and variations that hold data of this plugin.
     */
    public function count(): int;

    /**
     * The next products and variations with data, by ID.
     *
     * @return array<int, array<string, mixed>> Post ID => values.
     */
    public function products(int $afterId, int $limit): array;

    /**
     * Values the plugin keeps on terms, for the matching level here.
     *
     * @return list<array{taxonomy: string, term: int, values: array<string, mixed>}>
     */
    public function terms(): array;

    /**
     * Store-wide values.
     *
     * @return array<string, mixed>
     */
    public function defaults(): array;

    /**
     * What the plugin keeps that has no place here, for the report.
     *
     * @return list<string>
     */
    public function leftovers(): array;
}
