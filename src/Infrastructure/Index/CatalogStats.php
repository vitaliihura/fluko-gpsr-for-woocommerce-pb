<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Index;

use Fluko\Gpsr\Domain\Gap;
use Fluko\Gpsr\Domain\Status;

defined('ABSPATH') || exit;

/**
 * Numbers of the overview, read straight from the index: two grouped queries
 * whatever the catalogue size. Products in the trash do not count, drafts do,
 * as in the recount.
 */
final class CatalogStats
{
    /**
     * @return array{total: int, complete: int, incomplete: int, excluded: int, unchecked: int}
     */
    public function counts(): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an aggregate over the index, read once per screen.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT pm.meta_value AS status, COUNT(*) AS products FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
            WHERE p.post_type = 'product' AND p.post_status NOT IN ('trash', 'auto-draft')
            GROUP BY pm.meta_value",
            CompletenessIndex::STATUS_META,
        ), ARRAY_A);

        $counts = ['total' => 0, 'complete' => 0, 'incomplete' => 0, 'excluded' => 0, 'unchecked' => 0];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $status = Status::tryFrom((string) ($row['status'] ?? ''));
            $products = (int) $row['products'];
            $key = $status === null ? 'unchecked' : $status->value;
            $counts[$key] += $products;
            $counts['total'] += $products;
        }

        return $counts;
    }

    /**
     * @return array<string, int> Gap code => products missing it, in the order of Gap.
     */
    public function gaps(): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an aggregate over the index, read once per screen.
        $rows = $wpdb->get_col($wpdb->prepare(
            "SELECT pm.meta_value FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE pm.meta_key = %s AND p.post_type = 'product' AND p.post_status NOT IN ('trash', 'auto-draft')",
            CompletenessIndex::GAPS_META,
        ));

        $counts = array_fill_keys(array_map(static fn(Gap $gap): string => $gap->value, Gap::cases()), 0);

        foreach (is_array($rows) ? $rows : [] as $codes) {
            foreach (array_unique(explode(',', (string) $codes)) as $code) {
                if (isset($counts[$code])) {
                    ++$counts[$code];
                }
            }
        }

        return $counts;
    }

    /**
     * Products with gaps, most recently changed first: the ones a shop
     * manager most likely works on.
     *
     * @return list<int>
     */
    public function incomplete(int $limit): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a short list read once per screen.
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
            WHERE pm.meta_value = %s AND p.post_type = 'product' AND p.post_status NOT IN ('trash', 'auto-draft')
            ORDER BY p.post_modified_gmt DESC, p.ID DESC LIMIT %d",
            CompletenessIndex::STATUS_META,
            Status::Incomplete->value,
            $limit,
        ));

        return array_values(array_map('intval', is_array($ids) ? $ids : []));
    }

    /**
     * Products with gaps per marketplace seller, the most first. Products of
     * the shop itself are left out.
     *
     * @return array<int, int> Seller ID => products with gaps.
     */
    public function bySeller(): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- an aggregate over the index, read once per screen.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.post_author AS seller, COUNT(*) AS products FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = %s
            WHERE pm.meta_value = %s AND p.post_type = 'product' AND p.post_status NOT IN ('trash', 'auto-draft')
            GROUP BY p.post_author ORDER BY products DESC",
            CompletenessIndex::STATUS_META,
            Status::Incomplete->value,
        ), ARRAY_A);

        $counts = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $seller = (int) $row['seller'];

            if (\Fluko\Gpsr\Infrastructure\Marketplace\Sellers::isSeller($seller)) {
                $counts[$seller] = (int) $row['products'];
            }
        }

        return $counts;
    }
}
