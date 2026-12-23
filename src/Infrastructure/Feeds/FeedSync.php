<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Feeds;

use Fluko\Gpsr\Admin\Settings;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Follows the completeness index: every product it checks again gets its
 * feed values refreshed. Two things depend on that.
 *
 * Computed values mode writes the final values into product meta, for
 * feed plugins that read custom fields only.
 *
 * Google for WooCommerce sends a product again on its own when the product
 * is saved. A change of a rule, a brand, a category, the directory or the
 * store defaults saves no product, so the products whose data changed are
 * handed to it at the end of the request.
 */
final class FeedSync implements Module
{
    /** Marks products that carry computed values, so turning the mode off removes them. */
    public const STORED_META = '_fluko_gpsr_feed_stored';

    /** @var array<int, true> Saved in this request, Google for WooCommerce sends them already. */
    private array $saved = [];

    /** @var array<int, true> */
    private array $changed = [];

    public function __construct(
        private readonly Hooks $hooks,
        private readonly FeedValues $values,
    ) {}

    public function register(): void
    {
        $this->hooks->action('fluko_gpsr_product_refreshed', [$this, 'refreshed'], 10, 1);

        foreach (['woocommerce_new_product', 'woocommerce_update_product', 'woocommerce_new_product_variation', 'woocommerce_update_product_variation'] as $hook) {
            $this->hooks->action($hook, [$this, 'saved'], 5, 1);
        }

        $this->hooks->action('shutdown', [$this, 'flush'], 5, 0);
    }

    public function saved(int|string $productId): void
    {
        $this->saved[(int) $productId] = true;
    }

    public function refreshed(int|string $productId): void
    {
        $product = wc_get_product((int) $productId);

        if (! $product instanceof \WC_Product) {
            return;
        }

        $settings = Settings::all();
        $store = ! empty($settings['feeds_meta']);
        $google = GoogleFeed::active();

        $stored = get_post_meta($product->get_id(), self::STORED_META, true) !== '';

        if (! $store && ! $google && ! $stored) {
            return;
        }

        $this->values->forget();
        $values = $this->values->for($product);

        if ($store || $stored) {
            $this->store($product->get_id(), $store ? $values : null);
        }

        if ($google) {
            $this->compare($product->get_id(), self::hash($values, $settings));
        }
    }

    /**
     * Hands the changed products to the feed plugins, once per request.
     */
    public function flush(): void
    {
        $ids = [];

        foreach (array_keys($this->changed) as $id) {
            // A saved variable product sends its variations along.
            if (! isset($this->saved[$id]) && ! isset($this->saved[(int) wp_get_post_parent_id($id)])) {
                $ids[] = $id;
            }
        }

        // A long process such as a queue runner starts over after each flush.
        $this->changed = [];
        $this->saved = [];

        if ($ids !== []) {
            /**
             * Products and variations whose feed values changed without a
             * product save.
             *
             * @param list<int> $ids
             */
            do_action('fluko_gpsr_feed_changed', $ids);
        }
    }

    /**
     * What Google gets for the product; turning the sync on or off changes
     * it as well.
     *
     * @param array<string, string>|null $values
     * @param array<string, mixed>       $settings
     */
    public static function hash(?array $values, array $settings): string
    {
        if (empty($settings['feeds_google'])) {
            return 'off';
        }

        return md5((string) wp_json_encode([$values, ! empty($settings['feeds_mpn'])]));
    }

    private function compare(int $productId, string $hash): void
    {
        if (get_post_meta($productId, FeedValues::HASH_META, true) === $hash) {
            return;
        }

        update_post_meta($productId, FeedValues::HASH_META, $hash);
        $this->changed[$productId] = true;
    }

    /**
     * @param array<string, string>|null $values Null removes the stored values.
     */
    private function store(int $productId, ?array $values): void
    {
        // WordPress keeps no meta for id 0 and ignores such calls anyway.
        if ($productId < 1) {
            return;
        }

        foreach (FeedValues::KEYS as $key) {
            $value = $values[$key] ?? '';

            if ($value === '') {
                delete_post_meta($productId, FeedValues::META_PREFIX . $key);
            } else {
                update_post_meta($productId, FeedValues::META_PREFIX . $key, $value);
            }
        }

        if ($values === null) {
            delete_post_meta($productId, self::STORED_META);
        } else {
            update_post_meta($productId, self::STORED_META, '1');
        }
    }
}
