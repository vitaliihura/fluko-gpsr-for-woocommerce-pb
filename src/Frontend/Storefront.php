<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Frontend;

use Fluko\Gpsr\Admin\Settings;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;
use Fluko\Gpsr\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Puts the product safety block on the product page.
 *
 * Classic templates, and block themes whose product template keeps the
 * classic one, get it through the WooCommerce hooks. Block product templates
 * get the editor block, inserted next to the core blocks by block hooks.
 * Article 19 wants the data clear and visible, so the default is an open
 * block under the summary; the tab, which hides it until a click, is an
 * option.
 */
final class Storefront implements Module
{
    public const BLOCK = 'fluko-gpsr/product-safety';
    public const SHORTCODE = 'fluko_gpsr';
    public const EDITOR_HANDLE = 'fluko-gpsr-block-editor';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly SafetyBlock $block,
    ) {}

    public function register(): void
    {
        $this->hooks->action('init', [$this, 'registerBlock'], 10, 0);
        $this->hooks->action('wp_enqueue_scripts', [$this, 'enqueueOnProduct'], 10, 0);
        add_shortcode(self::SHORTCODE, [$this, 'shortcode']);

        $this->hooks->filter('woocommerce_available_variation', [$this, 'variationData'], 10, 3);
        $this->hooks->filter('hooked_block_types', [$this, 'hookedBlocks'], 10, 4);
        $this->hooks->filter('hooked_block_' . self::BLOCK, [$this, 'markHooked'], 10, 4);

        match ((string) Settings::all()['placement']) {
            'block' => $this->hooks->action('woocommerce_after_single_product_summary', [$this, 'printAuto'], 5, 0),
            'summary' => $this->hooks->action('woocommerce_single_product_summary', [$this, 'printAuto'], 35, 0),
            'tab' => $this->hooks->filter('woocommerce_product_tabs', [$this, 'addTab'], 25),
            default => null,
        };
    }

    public function registerBlock(): void
    {
        wp_register_script(
            self::EDITOR_HANDLE,
            $this->info->url() . 'assets/dist/block.js',
            ['wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n'],
            $this->info->version,
            ['in_footer' => true],
        );
        wp_set_script_translations(self::EDITOR_HANDLE, 'fluko-gpsr-for-woocommerce', $this->info->dir() . 'languages');

        register_block_type($this->info->dir() . 'blocks/product-safety', [
            'render_callback' => [$this, 'renderBlock'],
        ]);
    }

    /**
     * The page loads the CSS in the head when it is a product page, so the
     * block does not jump when the stylesheet arrives late.
     */
    public function enqueueOnProduct(): void
    {
        $this->block->registerAssets();

        if (function_exists('is_product') && is_product()) {
            $this->block->enqueue();
        }
    }

    public function printAuto(): void
    {
        $product = self::currentProduct();

        if ($product !== null) {
            echo $this->block->render($product, true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes every value.
        }
    }

    /**
     * @param array<string, array<string, mixed>> $tabs
     *
     * @return array<string, array<string, mixed>>
     */
    public function addTab(array $tabs): array
    {
        $product = self::currentProduct();

        if ($product === null || $this->block->render($product) === '') {
            return $tabs;
        }

        $tabs['fluko_gpsr'] = [
            'title' => SafetyBlock::defaultTitle(),
            'priority' => 25,
            // The accordion of the newer Product Details block passes a
            // number instead of the tab key, so the callback ignores both.
            'callback' => function (): void {
                $product = self::currentProduct();

                if ($product !== null) {
                    echo $this->block->render($product); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes every value.
                }
            },
        ];

        return $tabs;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function renderBlock(array $attributes, string $content = '', ?\WP_Block $block = null): string
    {
        $auto = ! empty($attributes['auto']);

        if ($auto && ! in_array(Settings::all()['placement'], ['block', 'summary'], true)) {
            return '';
        }

        $postId = (int) ($block?->context['postId'] ?? 0);
        $product = $postId > 0 ? wc_get_product($postId) : self::currentProduct();

        if (! $product instanceof \WC_Product) {
            return '';
        }

        $title = ($attributes['showTitle'] ?? true) ? null : '';
        $html = $this->block->render($product, $auto, $title);

        if ($html === '') {
            return '';
        }

        $wrapper = get_block_wrapper_attributes(['class' => 'fluko-gpsr-block']);

        return '<div ' . $wrapper . '>' . $html . '</div>';
    }

    /**
     * [fluko_gpsr product="123" title="Safety"]: the block anywhere, for page
     * builders and custom product layouts. title="" leaves the heading out.
     *
     * @param array<string, string>|string $atts
     */
    public function shortcode(array|string $atts = []): string
    {
        $atts = shortcode_atts(['product' => '', 'title' => null], is_array($atts) ? $atts : [], self::SHORTCODE);
        $id = absint($atts['product']);
        $product = $id > 0 ? wc_get_product($id) : self::currentProduct();

        if (! $product instanceof \WC_Product) {
            return '';
        }

        return $this->block->render($product, false, is_string($atts['title']) ? sanitize_text_field($atts['title']) : null);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function variationData(array $data, mixed $product, mixed $variation): array
    {
        // The form is printed before the block in classic templates, so the
        // data goes out whether or not the block is on the page yet.
        if ($variation instanceof \WC_Product_Variation) {
            $html = $this->block->forVariation($variation);

            if ($html !== null) {
                $data['fluko_gpsr'] = $html;
            }
        }

        return $data;
    }

    /**
     * Block product templates: the block goes before Product Details, which
     * is right under the summary, or after the add to cart form.
     *
     * @param list<string> $types
     *
     * @return list<string>
     */
    public function hookedBlocks(array $types, string $position, ?string $anchor, mixed $context): array
    {
        if (! $context instanceof \WP_Block_Template || ! str_starts_with((string) $context->slug, 'single-product')) {
            return $types;
        }

        $placement = (string) Settings::all()['placement'];
        $match = match ($placement) {
            'block' => $position === 'before' && $anchor === 'woocommerce/product-details',
            'summary' => $position === 'after' && in_array($anchor, ['woocommerce/add-to-cart-form', 'woocommerce/add-to-cart-with-options'], true),
            default => false,
        };

        if ($match && ! in_array(self::BLOCK, $types, true)) {
            $types[] = self::BLOCK;
        }

        return $types;
    }

    /**
     * Marks the inserted block as automatic and gives it the width of the
     * block it sits next to, wide like Product Details in most themes.
     *
     * @param array<string, mixed>|null $parsed
     * @param array<string, mixed>|null $anchor
     *
     * @return array<string, mixed>|null
     */
    public function markHooked(?array $parsed, string $type = '', string $position = '', ?array $anchor = null): ?array
    {
        if (! is_array($parsed)) {
            return $parsed;
        }

        $attrs = is_array($parsed['attrs'] ?? null) ? $parsed['attrs'] : [];
        $attrs['auto'] = true;
        $align = $anchor['attrs']['align'] ?? null;

        if (in_array($align, ['wide', 'full'], true) && ! isset($attrs['align'])) {
            $attrs['align'] = $align;
        }

        $parsed['attrs'] = $attrs;

        return $parsed;
    }

    private static function currentProduct(): ?\WC_Product
    {
        global $product;

        if ($product instanceof \WC_Product) {
            return $product;
        }

        $found = is_singular('product') ? wc_get_product((int) get_queried_object_id()) : null;

        return $found instanceof \WC_Product ? $found : null;
    }
}
