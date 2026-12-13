<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Feeds;

use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Fluko GPSR sources in the field mapping of CTX Feed, Product Feed PRO and
 * RexFeed. The shop picks them for the feed columns it needs; nothing goes
 * into a feed on its own.
 */
final class FeedSources implements Module
{
    /** RexFeed reads custom sources under this prefix. */
    private const REX_PREFIX = 'custom_attributes_';

    public function __construct(
        private readonly Hooks $hooks,
        private readonly FeedValues $values,
    ) {}

    public function register(): void
    {
        // CTX Feed 8.
        $this->hooks->filter('ctxfeed_product_attribute_dropdown', [$this, 'ctxDropdown'], 20, 1);
        $this->hooks->filter('woo_feed_get_attribute', [$this, 'ctxValue'], 20, 4);

        // Product Feed PRO.
        $this->hooks->filter('adt_product_feed_attributes', [$this, 'pfpAttributes'], 20, 1);
        $this->hooks->filter('adt_get_product_data', [$this, 'pfpData'], 20, 3);

        // RexFeed.
        $this->hooks->filter('rex_wpfm_attributes', [$this, 'rexAttributes'], 20, 1);

        foreach (FeedValues::KEYS as $key) {
            $this->hooks->filter('product_custom_att_value_' . FeedValues::SOURCE_PREFIX . $key, [$this, 'rexValue'], 20, 3);
        }
    }

    /**
     * @param mixed $groups Option groups of the mapping dropdown.
     *
     * @return mixed
     */
    public function ctxDropdown(mixed $groups): mixed
    {
        if (! is_array($groups)) {
            return $groups;
        }

        $groups[] = [
            'optionGroup' => self::group(),
            'options' => self::options(''),
        ];

        return $groups;
    }

    public function ctxValue(mixed $value, mixed $product, mixed $config, mixed $source): mixed
    {
        $key = is_string($source) ? FeedValues::keyOf($source) : '';

        return $key !== '' && $product instanceof \WC_Product ? $this->values->value($product, $key) : $value;
    }

    /**
     * @param mixed $groups Attribute groups, label => [source => label].
     *
     * @return mixed
     */
    public function pfpAttributes(mixed $groups): mixed
    {
        if (is_array($groups)) {
            $groups[self::group()] = self::options('');
        }

        return $groups;
    }

    /**
     * @param mixed $data Product data keyed by source name.
     *
     * @return mixed
     */
    public function pfpData(mixed $data, mixed $feed, mixed $product): mixed
    {
        // An empty array means another extension left the product out.
        if (! is_array($data) || $data === [] || ! $product instanceof \WC_Product) {
            return $data;
        }

        foreach (FeedValues::KEYS as $key) {
            $data[FeedValues::SOURCE_PREFIX . $key] = $this->values->value($product, $key);
        }

        return $data;
    }

    /**
     * RexFeed resolves a source through its custom attribute filter only
     * when the source is listed among the custom attributes.
     *
     * @param mixed $groups Attribute groups, label => [source => label].
     *
     * @return mixed
     */
    public function rexAttributes(mixed $groups): mixed
    {
        if (! is_array($groups)) {
            return $groups;
        }

        $custom = isset($groups['Product Custom Attributes']) && is_array($groups['Product Custom Attributes']) ? $groups['Product Custom Attributes'] : [];
        // RexFeed lists every product meta key. Ours hold directory IDs and
        // product-level values only, without what the product inherits.
        $custom = array_filter($custom, static fn(mixed $source): bool => ! str_starts_with((string) $source, self::REX_PREFIX . '_fluko_gpsr_'), ARRAY_FILTER_USE_KEY);
        $groups['Product Custom Attributes'] = self::options(self::REX_PREFIX, self::group() . ': ') + $custom;

        return $groups;
    }

    public function rexValue(mixed $value, mixed $source, mixed $product): mixed
    {
        $key = is_string($source) ? FeedValues::keyOf($source) : '';

        return $key !== '' && $product instanceof \WC_Product ? $this->values->value($product, $key) : $value;
    }

    /**
     * Feed plugins the safety data goes to, with whether each is active.
     *
     * @return array<string, bool>
     */
    public static function plugins(): array
    {
        return [
            'Google for WooCommerce' => GoogleFeed::active(),
            'CTX Feed' => defined('WOO_FEED_FREE_VERSION'),
            'Product Feed PRO' => defined('WOOCOMMERCESEA_PLUGIN_VERSION'),
            'RexFeed' => defined('WPFM_VERSION'),
        ];
    }

    public static function group(): string
    {
        return 'Fluko GPSR';
    }

    /**
     * @return array<string, string>
     */
    private static function options(string $prefix, string $labelPrefix = ''): array
    {
        $options = [];

        foreach (FeedValues::labels() as $key => $label) {
            $options[$prefix . FeedValues::SOURCE_PREFIX . $key] = $labelPrefix . $label;
        }

        return $options;
    }
}
