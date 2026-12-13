<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Frontend;

use Fluko\Gpsr\Admin\Settings;
use Fluko\Gpsr\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Renders the product safety block for every placement: the automatic one
 * on the product page, the tab, the editor block and the shortcode.
 */
final class SafetyBlock
{
    public const HANDLE = 'fluko-gpsr-storefront';

    /** @var array<int, true> Products whose block is already on the page. */
    private array $rendered = [];

    /** @var array<int, array<string, mixed>|null> Parent sheets the variations compare against. */
    private array $bases = [];

    public function __construct(
        private readonly PluginInfo $info,
        private readonly SafetySheet $sheets,
        private readonly TemplateLoader $templates,
    ) {}

    public static function defaultTitle(): string
    {
        return __('Product safety', 'fluko-gpsr-for-woocommerce');
    }

    /**
     * @param bool        $auto  An automatic placement skips a product that already shows the block.
     * @param string|null $title Heading, null for the default, empty for none.
     */
    public function render(\WC_Product $product, bool $auto = false, ?string $title = null): string
    {
        if ($product instanceof \WC_Product_Variation) {
            $product = wc_get_product($product->get_parent_id()) ?: $product;
        }

        $id = $product->get_id();

        if ($auto && isset($this->rendered[$id])) {
            return '';
        }

        // A variable product keeps an empty, hidden block when its own data
        // is empty: a variation may bring data of its own.
        $html = $this->html($product, $id, $title, $product->is_type('variable'));

        if ($html === '') {
            return '';
        }

        $this->rendered[$id] = true;
        $this->enqueue($product->is_type('variable'));

        return $html;
    }

    /**
     * The block as it looks for one variation, for the script that swaps it
     * in. Null when it is the same as the parent's.
     */
    public function forVariation(\WC_Product_Variation $variation, ?string $title = null): ?string
    {
        $parent = wc_get_product($variation->get_parent_id());

        if (! $parent instanceof \WC_Product) {
            return null;
        }

        // Data, not markup, is compared: the e-mail is encoded at random on
        // every render.
        $own = $this->sheets->for($variation);
        $base = array_key_exists($parent->get_id(), $this->bases) ? $this->bases[$parent->get_id()] : ($this->bases[$parent->get_id()] = $this->sheets->for($parent));

        if (self::comparable($own) === self::comparable($base)) {
            return null;
        }

        return $this->html($variation, $parent->get_id(), $title, true);
    }

    /**
     * @param array<string, mixed>|null $sheet
     *
     * @return array<string, mixed>|null
     */
    private static function comparable(?array $sheet): ?array
    {
        if ($sheet !== null) {
            unset($sheet['product_id']);
        }

        return $sheet;
    }

    public function isRendered(int $productId): bool
    {
        return isset($this->rendered[$productId]);
    }

    /**
     * @param bool $keepEmpty An empty sheet still gives the block, hidden, for the variation script.
     */
    private function html(\WC_Product $product, int $blockProductId, ?string $title, bool $keepEmpty = false): string
    {
        $sheet = $this->sheets->for($product);
        $empty = SafetySheet::isEmpty($sheet);

        if ($empty && ! $keepEmpty) {
            return '';
        }

        $settings = Settings::all();
        $html = $this->templates->render('product-safety', [
            'sheet' => $sheet ?? ['product_id' => $product->get_id(), 'parties' => [], 'identifiers' => [], 'warnings' => '', 'no_warnings' => false, 'pictograms' => [], 'documents' => []],
            'title' => $title ?? self::defaultTitle(),
            'style' => (string) $settings['style'],
            'nosnippet' => (bool) $settings['nosnippet'],
            'product' => $blockProductId,
        ]);

        return $empty ? (string) preg_replace('/<section /', '<section hidden ', $html, 1) : $html;
    }

    public function registerAssets(): void
    {
        $file = $this->info->dir() . 'assets/dist/storefront.asset.php';
        $asset = is_readable($file) ? require $file : [];
        $asset = is_array($asset) ? $asset : [];
        $version = is_string($asset['version'] ?? null) ? $asset['version'] : $this->info->version;
        $deps = array_values(array_filter(array_map('strval', (array) ($asset['dependencies'] ?? []))));

        wp_register_style(self::HANDLE, $this->info->url() . 'assets/dist/storefront.css', [], $version);
        wp_style_add_data(self::HANDLE, 'rtl', 'replace');
        // The variation events come from the WooCommerce jQuery form.
        wp_register_script(self::HANDLE, $this->info->url() . 'assets/dist/storefront.js', array_merge($deps, ['jquery']), $version, ['in_footer' => true, 'strategy' => 'defer']);
    }

    public function enqueue(bool $withScript = false): void
    {
        if (! wp_style_is(self::HANDLE, 'registered')) {
            $this->registerAssets();
        }

        /**
         * Filters whether the plugin loads its storefront CSS. The none look
         * loads none; markup and classes stay for the theme.
         *
         * @since 1.0.0
         *
         * @param bool   $enqueue Whether to load the CSS.
         * @param string $style   theme, brand or none.
         */
        $style = (string) Settings::all()['style'];

        if ((bool) apply_filters('fluko_gpsr_enqueue_styles', $style !== 'none', $style)) {
            wp_enqueue_style(self::HANDLE);
        }

        if ($withScript) {
            wp_enqueue_script(self::HANDLE);
        }
    }
}
