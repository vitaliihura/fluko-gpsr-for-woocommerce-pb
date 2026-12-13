<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Migration\Sources;

use Fluko\Gpsr\Domain\PartyRole;
use Fluko\Gpsr\Migration\CountryNames;
use Fluko\Gpsr\Migration\Source;
use Fluko\Gpsr\Migration\SourceParty;

defined('ABSPATH') || exit;

/**
 * A plugin that keeps its data as post meta on products and variations.
 */
abstract class MetaSource implements Source
{
    public function __construct(protected readonly CountryNames $countries) {}

    /**
     * Meta keys whose presence means the post has data of this plugin.
     *
     * @return list<string>
     */
    abstract protected function keys(): array;

    /**
     * @param array<string, string> $meta Single values of the post, keyed by meta key.
     *
     * @return array<string, mixed>
     */
    abstract protected function values(array $meta): array;

    public function count(): int
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- a one-off count; from() holds one %s per key.
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT pm.post_id) {$this->from()}", ...$this->keys()));
    }

    public function products(int $afterId, int $limit): array
    {
        global $wpdb;

        $args = [...$this->keys(), $afterId, $limit];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- batch read by ID range; from() holds one %s per key.
        $ids = array_map('intval', $wpdb->get_col($wpdb->prepare("SELECT DISTINCT pm.post_id {$this->from()} AND pm.post_id > %d ORDER BY pm.post_id ASC LIMIT %d", ...$args)));

        if ($ids === []) {
            return [];
        }

        update_meta_cache('post', $ids);
        $products = [];

        foreach ($ids as $id) {
            $meta = [];

            foreach ((array) get_post_meta($id) as $key => $values) {
                $meta[(string) $key] = is_array($values) && isset($values[0]) && is_scalar($values[0]) ? (string) $values[0] : '';
            }

            $products[$id] = array_filter($this->values($meta), static fn(mixed $value): bool => $value !== '' && $value !== [] && $value !== null);
        }

        return $products;
    }

    public function terms(): array
    {
        return [];
    }

    public function defaults(): array
    {
        return [];
    }

    private function from(): string
    {
        global $wpdb;

        $placeholders = implode(', ', array_fill(0, count($this->keys()), '%s'));

        return "FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE pm.meta_key IN ({$placeholders}) AND pm.meta_value <> ''
            AND p.post_type IN ('product', 'product_variation') AND p.post_status NOT IN ('trash', 'auto-draft')";
    }

    /**
     * A contact kept as separate fields. A country that is not recognised
     * stays in the address, so it can be fixed by hand.
     *
     * @param array<string, string> $fields Party field => value.
     */
    protected function party(PartyRole $role, array $fields): ?SourceParty
    {
        $fields = array_map(static fn(string $value): string => trim(html_entity_decode($value, ENT_QUOTES, 'UTF-8')), $fields);

        if (($fields['name'] ?? '') === '') {
            return null;
        }

        $country = $fields['country'] ?? '';

        if ($country !== '') {
            $code = ($this->countries)($country);
            $fields['country'] = $code ?? '';

            if ($code === null) {
                $fields['address_2'] = trim(($fields['address_2'] ?? '') . ', ' . $country, ', ');
            }
        }

        return new SourceParty($role, $fields);
    }

    /**
     * @param array<string, string> $meta
     */
    protected static function get(array $meta, string $key): string
    {
        return trim($meta[$key] ?? '');
    }
}
