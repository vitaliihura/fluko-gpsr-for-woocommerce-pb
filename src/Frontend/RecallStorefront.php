<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Frontend;

use Fluko\Gpsr\Domain\Recall;
use Fluko\Gpsr\Infrastructure\Recalls\RecallRepository;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Active recalls on the storefront: the notice on the page of a recalled
 * product, a page that lists every recall, and, when the shop asks for
 * it, no more sales of the recalled product.
 */
final class RecallStorefront implements Module
{
    public const SHORTCODE = 'fluko_gpsr_recalls';

    private bool $printed = false;

    public function __construct(
        private readonly Hooks $hooks,
        private readonly RecallRepository $recalls,
        private readonly RecallNotice $notice,
        private readonly SafetyBlock $block,
    ) {}

    public function register(): void
    {
        add_shortcode(self::SHORTCODE, [$this, 'shortcode']);
        $this->hooks->action('woocommerce_before_single_product', [$this, 'printOnProduct'], 20, 0);
        // Block themes have no classic hooks; the store notices block sits at the top of the product template.
        $this->hooks->filter('render_block_woocommerce/store-notices', [$this, 'appendToNotices'], 10, 1);
        $this->hooks->filter('woocommerce_is_purchasable', [$this, 'purchasable'], 20, 2);
        $this->hooks->filter('woocommerce_variation_is_purchasable', [$this, 'purchasable'], 20, 2);
    }

    /**
     * [fluko_gpsr_recalls]: every active recall, newest first. closed="yes"
     * adds the closed ones below.
     *
     * @param array<string, string>|string $atts
     */
    public function shortcode(array|string $atts = []): string
    {
        $atts = shortcode_atts(['closed' => 'no'], is_array($atts) ? $atts : [], self::SHORTCODE);
        $recalls = array_values(array_filter(
            $this->recalls->all(),
            static fn(Recall $recall): bool => $recall->isActive() || ($atts['closed'] === 'yes' && $recall->status === Recall::CLOSED),
        ));
        $this->block->enqueue();

        if ($recalls === []) {
            return '<p class="fluko-gpsr-recalls__empty">' . esc_html__('There are no product recalls at the moment.', 'fluko-gpsr-for-woocommerce') . '</p>';
        }

        $html = '';

        foreach ($recalls as $recall) {
            $html .= $this->notice->render($recall, 'page');
        }

        return '<div class="fluko-gpsr-recalls">' . $html . '</div>';
    }

    public function printOnProduct(): void
    {
        echo $this->productNotices(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes every value.
    }

    public function appendToNotices(mixed $content): mixed
    {
        if (! is_string($content) || ! function_exists('is_product') || ! is_product()) {
            return $content;
        }

        return $content . $this->productNotices();
    }

    public function purchasable(mixed $purchasable, mixed $product = null): mixed
    {
        if (! $purchasable || ! $product instanceof \WC_Product) {
            return $purchasable;
        }

        foreach ($this->recalls->forProduct($product) as $recall) {
            if ($recall->stopSales) {
                return false;
            }
        }

        return $purchasable;
    }

    private function productNotices(): string
    {
        if ($this->printed) {
            return '';
        }

        $product = wc_get_product((int) get_queried_object_id());

        if (! $product instanceof \WC_Product) {
            return '';
        }

        $recalls = $this->recalls->forProduct($product);

        // Variations of the product can be recalled on their own.
        foreach ($product->get_children() as $child) {
            foreach ($this->recalls->active() as $recall) {
                if ($recall->covers((int) $child) && ! in_array($recall, $recalls, true)) {
                    $recalls[] = $recall;
                }
            }
        }

        if ($recalls === []) {
            return '';
        }

        $this->printed = true;
        $this->block->enqueue();

        return implode('', array_map(fn(Recall $recall): string => $this->notice->render($recall, 'product'), $recalls));
    }
}
