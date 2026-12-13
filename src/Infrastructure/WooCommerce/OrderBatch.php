<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\WooCommerce;

use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Infrastructure\Catalog\ProductSafety;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Each order line keeps the batch in stock when the order was placed. The
 * meta is visible, so the shop corrects it in the order when it packs a
 * different batch, and a recall finds the buyers of one batch.
 */
final class OrderBatch implements Module
{
    public const META = 'fluko_gpsr_batch';

    public function __construct(
        private readonly Hooks $hooks,
        private readonly ProductSafety $safety,
    ) {}

    public function register(): void
    {
        $this->hooks->action('woocommerce_checkout_create_order_line_item', [$this, 'copy'], 20, 4);
        $this->hooks->filter('woocommerce_order_item_display_meta_key', [$this, 'label'], 10, 3);
    }

    /**
     * @param array<string, mixed> $values Cart item.
     */
    public function copy(\WC_Order_Item_Product $item, string $key, array $values, \WC_Order $order): void
    {
        $product = $values['data'] ?? null;

        if (! $product instanceof \WC_Product) {
            return;
        }

        $batch = $this->safety->resolve($product)->text(Field::Batch);

        if ($batch !== '') {
            $item->add_meta_data(self::META, $batch, true);
        }
    }

    public function label(mixed $key, mixed $meta = null, mixed $item = null): mixed
    {
        return is_object($meta) && isset($meta->key) && $meta->key === self::META ? __('Batch', 'fluko-gpsr-for-woocommerce') : $key;
    }
}
