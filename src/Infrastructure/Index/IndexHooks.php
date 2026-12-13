<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Index;

use Fluko\Gpsr\Infrastructure\Catalog\LayerStore;
use Fluko\Gpsr\Infrastructure\Feeds\FeedValues;
use Fluko\Gpsr\Infrastructure\Marketplace\Sellers;
use Fluko\Gpsr\Infrastructure\Rules\RuleRepository;
use Fluko\Gpsr\Infrastructure\Catalog\ProductSafety;
use Fluko\Gpsr\Infrastructure\Directory\PartyPostType;
use Fluko\Gpsr\Infrastructure\Directory\PartyRepository;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Keeps the index current.
 *
 * A product change reassesses that product at the end of the request, once,
 * however many hooks fired for it. A change that can touch many products
 * starts a background recount. Meta hooks are used rather than the plugin's
 * own save calls, so the CSV importer, REST, WP-CLI and multilingual plugins
 * are covered too.
 */
final class IndexHooks implements Module
{
    private const TAXONOMIES = [ProductSafety::BRAND_TAXONOMY, ProductSafety::CATEGORY_TAXONOMY];

    /** @var array<int, true> */
    private array $queue = [];

    public function __construct(
        private readonly Hooks $hooks,
        private readonly CompletenessIndex $index,
        private readonly Recount $recount,
        private readonly PartyRepository $parties,
    ) {}

    public function register(): void
    {
        $this->hooks->action('woocommerce_new_product', [$this, 'queue']);
        $this->hooks->action('woocommerce_update_product', [$this, 'queue']);
        $this->hooks->action('woocommerce_new_product_variation', [$this, 'queue']);
        $this->hooks->action('woocommerce_update_product_variation', [$this, 'queue']);
        $this->hooks->action('set_object_terms', [$this, 'termsChanged'], 10, 4);

        foreach (['added_post_meta', 'updated_post_meta', 'deleted_post_meta'] as $hook) {
            $this->hooks->action($hook, [$this, 'postMetaChanged'], 10, 3);
        }

        foreach (['added_term_meta', 'updated_term_meta', 'deleted_term_meta'] as $hook) {
            $this->hooks->action($hook, [$this, 'termMetaChanged'], 10, 3);
        }

        foreach (['added_user_meta', 'updated_user_meta', 'deleted_user_meta'] as $hook) {
            $this->hooks->action($hook, [$this, 'userMetaChanged'], 10, 3);
        }

        $this->hooks->action('delete_term', [$this, 'termDeleted'], 10, 3);

        foreach (['trashed_post', 'untrashed_post', 'deleted_post'] as $hook) {
            $this->hooks->action($hook, [$this, 'postRemoved']);
        }

        $this->hooks->action('update_option_' . LayerStore::STORE_OPTION, [$this->recount, 'request'], 10, 0);
        $this->hooks->action('add_option_' . LayerStore::STORE_OPTION, [$this->recount, 'request'], 10, 0);
        $this->hooks->action('update_option_' . RuleRepository::OPTION, [$this->recount, 'request'], 10, 0);
        $this->hooks->action('add_option_' . RuleRepository::OPTION, [$this->recount, 'request'], 10, 0);
        $this->hooks->action('fluko_gpsr_party_saved', [$this, 'partySaved']);
        // The "name states the type" option changes what the check accepts.
        $this->hooks->action('update_option_fluko_gpsr_options', [$this, 'optionsChanged'], 10, 2);

        $this->hooks->action('shutdown', [$this, 'flush'], 1, 0);
    }

    public function queue(int|string $productId): void
    {
        $this->queue[(int) $productId] = true;
    }

    /**
     * @param int|string               $objectId
     * @param array<int|string>|string $terms
     */
    public function termsChanged($objectId, $terms, mixed $ttIds, string $taxonomy): void
    {
        if (in_array($taxonomy, self::TAXONOMIES, true) && get_post_type((int) $objectId) === 'product') {
            $this->queue((int) $objectId);
        }
    }

    /**
     * @param int|string|list<int> $metaId
     */
    public function postMetaChanged($metaId, int|string $postId, string $key): void
    {
        if (! self::isLayerKey($key)) {
            return;
        }

        $type = get_post_type((int) $postId);

        if ($type === 'product' || $type === 'product_variation') {
            $this->queue((int) $postId);
        } elseif ($type === PartyPostType::POST_TYPE) {
            $this->parties->forget((int) $postId);
            $this->recount->request();
        }
    }

    /**
     * @param int|string|list<int> $metaId
     */
    public function termMetaChanged($metaId, int|string $termId, string $key): void
    {
        if (! self::isLayerKey($key)) {
            return;
        }

        $term = get_term((int) $termId);

        if ($term instanceof \WP_Term && in_array($term->taxonomy, self::TAXONOMIES, true)) {
            $this->recount->request();
        }
    }

    /**
     * A seller changed its defaults: its products are checked again.
     *
     * @param int|string|list<int> $metaId
     */
    public function userMetaChanged($metaId, int|string $userId, string $key): void
    {
        if (! self::isLayerKey($key) || ! Sellers::isSeller((int) $userId)) {
            return;
        }

        $ids = get_posts([
            'post_type' => 'product',
            'post_status' => 'any',
            'author' => (int) $userId,
            'fields' => 'ids',
            'posts_per_page' => -1,
            'no_found_rows' => true,
        ]);

        foreach ($ids as $id) {
            $this->queue((int) $id);
        }
    }

    public function termDeleted(int|string $termId, int|string $ttId, string $taxonomy): void
    {
        if (in_array($taxonomy, self::TAXONOMIES, true)) {
            $this->recount->request();
        }
    }

    public function postRemoved(int|string $postId): void
    {
        $postId = (int) $postId;
        $type = get_post_type($postId);

        if ($type === PartyPostType::POST_TYPE) {
            $this->parties->forget($postId);
            $this->recount->request();
        } elseif ($type === 'product_variation') {
            $parent = wp_get_post_parent_id($postId);

            if ($parent > 0) {
                $this->queue($parent);
            }
        }
    }

    public function optionsChanged(mixed $old, mixed $new): void
    {
        // Feed options change what the feeds get for every product.
        foreach (['name_as_type', 'feeds_google', 'feeds_mpn', 'feeds_meta'] as $key) {
            $was = is_array($old) && ! empty($old[$key]);
            $is = is_array($new) && ! empty($new[$key]);

            if ($was !== $is) {
                $this->recount->request();

                return;
            }
        }
    }

    public function partySaved(int $partyId): void
    {
        $this->recount->request();
    }

    /**
     * Reassesses the queued products. Runs on shutdown and can be called
     * earlier by code that needs the index current right away.
     */
    public function flush(): void
    {
        $ids = array_keys($this->queue);
        $this->queue = [];
        $done = [];

        foreach ($ids as $id) {
            $parent = get_post_type($id) === 'product_variation' ? wp_get_post_parent_id($id) : $id;

            if ($parent > 0 && ! isset($done[$parent])) {
                $done[$parent] = true;
                $this->index->refresh($parent);
            }
        }
    }

    /**
     * The index and the feed values write their own meta with the same
     * prefix; those writes must not queue the product again.
     */
    private static function isLayerKey(string $key): bool
    {
        return str_starts_with($key, LayerStore::PREFIX)
            && ! str_starts_with($key, FeedValues::META_PREFIX)
            && $key !== CompletenessIndex::STATUS_META
            && $key !== CompletenessIndex::GAPS_META;
    }
}
