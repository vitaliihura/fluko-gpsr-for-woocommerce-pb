<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Catalog;

defined('ABSPATH') || exit;

/**
 * The terms of a product in the order they are asked: the primary term
 * first, then the others, each followed by its parents. A product in
 * "Toys > Dolls" picks up values set on "Toys".
 */
final class TermChain
{
    /**
     * Primary term meta written by SEO plugins, read when present.
     */
    private const PRIMARY_META = ['_yoast_wpseo_primary_%s', 'rank_math_primary_%s'];

    /**
     * @return list<int>
     */
    public function for(int $productId, string $taxonomy): array
    {
        if (! taxonomy_exists($taxonomy)) {
            return [];
        }

        $terms = wp_get_post_terms($productId, $taxonomy, ['fields' => 'ids', 'orderby' => 'term_id']);

        if (! is_array($terms) || $terms === []) {
            return [];
        }

        $terms = array_map('intval', $terms);
        $primary = $this->primary($productId, $taxonomy, $terms);

        if ($primary > 0) {
            $terms = [$primary, ...array_values(array_diff($terms, [$primary]))];
        }

        /**
         * Filters the order in which a product's terms are asked for values.
         *
         * @since 1.0.0
         *
         * @param list<int> $terms     Term IDs, primary first.
         * @param int       $productId Product ID.
         * @param string    $taxonomy  product_cat or product_brand.
         */
        $terms = (array) apply_filters('fluko_gpsr_term_order', $terms, $productId, $taxonomy);

        $chain = [];

        foreach ($terms as $term) {
            foreach ([(int) $term, ...array_map('intval', get_ancestors((int) $term, $taxonomy, 'taxonomy'))] as $id) {
                if ($id > 0 && ! in_array($id, $chain, true)) {
                    $chain[] = $id;
                }
            }
        }

        return $chain;
    }

    /**
     * @param list<int> $assigned
     */
    private function primary(int $productId, string $taxonomy, array $assigned): int
    {
        foreach (self::PRIMARY_META as $pattern) {
            $primary = (int) get_post_meta($productId, sprintf($pattern, $taxonomy), true);

            if ($primary > 0 && in_array($primary, $assigned, true)) {
                return $primary;
            }
        }

        return 0;
    }
}
