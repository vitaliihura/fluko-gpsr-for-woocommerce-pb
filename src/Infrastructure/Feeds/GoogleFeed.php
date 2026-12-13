<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Feeds;

use Fluko\Gpsr\Admin\Settings;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Google for WooCommerce sends the safety data with every product sync:
 * product_detail rows under one section and PDF documents as
 * document_link. MPN from the type or model is optional.
 */
final class GoogleFeed implements Module
{
    /** The Merchant API adapter; the older Content API one has no document links. */
    private const INPUT_ADAPTER = 'Automattic\\WooCommerce\\GoogleListingsAndAds\\Product\\WCProductInputAdapter';

    /** Google for WooCommerce schedules an update of these product IDs. */
    public const UPDATE_HOOK = 'woocommerce_gla_batch_retry_update_products';

    public function __construct(
        private readonly Hooks $hooks,
        private readonly FeedValues $values,
    ) {}

    public function register(): void
    {
        $this->hooks->filter('woocommerce_gla_product_attribute_values', [$this, 'attributes'], 20, 3);
        $this->hooks->action('fluko_gpsr_feed_changed', [$this, 'resync'], 10, 1);
    }

    public static function active(): bool
    {
        return defined('WC_GLA_VERSION');
    }

    public static function enabled(): bool
    {
        return ! empty(Settings::all()['feeds_google']);
    }

    /**
     * @param mixed $overrides Attribute values keyed by attribute name.
     *
     * @return mixed
     */
    public function attributes(mixed $overrides, mixed $product, mixed $adapter): mixed
    {
        if (! is_array($overrides) || ! $product instanceof \WC_Product || ! self::enabled()) {
            return $overrides;
        }

        $values = $this->values->for($product);

        if ($values === null) {
            return $overrides;
        }

        return self::merge($overrides, $values, $adapter, ! empty(Settings::all()['feeds_mpn']));
    }

    /**
     * @param array<array-key, mixed> $overrides
     * @param array<string, string>   $values
     *
     * @return array<array-key, mixed>
     */
    public static function merge(array $overrides, array $values, mixed $adapter, bool $mpn): array
    {
        $section = FeedValues::section();
        $rows = [];

        $existing = $overrides['productDetails'] ?? self::read($adapter, 'getProductDetails');

        foreach (is_array($existing) ? $existing : [] as $row) {
            $row = self::detail($row);

            // A previous sync of ours is replaced, not repeated.
            if ($row !== null && $row['sectionName'] !== $section) {
                $rows[] = $row;
            }
        }

        $details = FeedValues::productDetails($values);

        if ($details !== []) {
            $overrides['productDetails'] = [...$rows, ...$details];
        }

        $links = FeedValues::documentLinks($values);

        if ($links !== [] && is_a($adapter, self::INPUT_ADAPTER)) {
            $current = $overrides['documentLinks'] ?? self::read($adapter, 'getDocumentLinks');
            $current = is_array($current) ? array_values(array_filter($current, 'is_string')) : [];
            $overrides['documentLinks'] = array_slice(array_values(array_unique([...$current, ...$links])), 0, FeedValues::DOCUMENT_LIMIT);
        }

        if ($mpn && $values['model'] !== '' && ! isset($overrides['mpn'])) {
            $current = self::read($adapter, 'getMpn');

            if (! is_string($current) || $current === '') {
                $overrides['mpn'] = $values['model'];
            }
        }

        return $overrides;
    }

    /**
     * Asks Google for WooCommerce to send products again after their safety
     * data changed without a product save: a rule, a brand, a category, the
     * directory or the store defaults.
     *
     * @param mixed $ids Product and variation IDs.
     */
    public function resync(mixed $ids): void
    {
        if (! self::active() || ! self::enabled() || ! is_array($ids)) {
            return;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0)));

        if ($ids !== []) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- the hook of Google for WooCommerce that schedules a product update.
            do_action(self::UPDATE_HOOK, array_combine($ids, $ids));
        }
    }

    /**
     * @return array{sectionName: string, attributeName: string, attributeValue: string}|null
     */
    private static function detail(mixed $row): ?array
    {
        if (is_object($row) && method_exists($row, 'getSectionName') && method_exists($row, 'getAttributeName') && method_exists($row, 'getAttributeValue')) {
            $row = ['sectionName' => $row->getSectionName(), 'attributeName' => $row->getAttributeName(), 'attributeValue' => $row->getAttributeValue()];
        }

        if (! is_array($row)) {
            return null;
        }

        return [
            'sectionName' => (string) ($row['sectionName'] ?? ''),
            'attributeName' => (string) ($row['attributeName'] ?? ''),
            'attributeValue' => (string) ($row['attributeValue'] ?? ''),
        ];
    }

    /**
     * A current value from the adapter; it answers getters through __call,
     * which may throw for names it does not know.
     */
    private static function read(mixed $adapter, string $getter): mixed
    {
        if (! is_object($adapter) || ! is_callable([$adapter, $getter])) {
            return null;
        }

        try {
            return $adapter->{$getter}();
        } catch (\Throwable) {
            return null;
        }
    }
}
