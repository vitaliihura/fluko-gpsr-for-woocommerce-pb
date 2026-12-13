<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Frontend;

use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * The durability guarantee in the cart and at checkout, before the order
 * button (Directive 2011/83, Article 8(2) as amended by 2024/825), and a
 * copy of guarantee, software and battery data on each order line, so the
 * order confirmation keeps the values of the day of purchase (Article 8(7)).
 */
final class GuaranteeNotes implements Module
{
    /** Order line meta: the guarantee as the buyer saw it. */
    public const GUARANTEE = 'fluko_gpsr_guarantee';

    /** Order line meta: the software update period. */
    public const SOFTWARE = 'fluko_gpsr_software_updates';

    /** Hidden order line meta: the product came with a battery. */
    public const BATTERY = '_fluko_gpsr_battery';

    public function __construct(
        private readonly Hooks $hooks,
        private readonly SafetySheet $sheets,
    ) {}

    public function register(): void
    {
        $this->hooks->filter('woocommerce_get_item_data', [$this, 'cartItemData'], 20, 2);
        $this->hooks->action('woocommerce_checkout_create_order_line_item', [$this, 'copyToOrder'], 20, 4);
        $this->hooks->filter('woocommerce_order_item_display_meta_key', [$this, 'metaLabel'], 10, 3);
        $this->hooks->action('woocommerce_review_order_before_submit', [$this, 'checkoutNotice'], 10, 0);
        $this->hooks->action('woocommerce_email_after_order_table', [$this, 'emailNotes'], 20, 4);
    }

    /**
     * @param array<int, array<string, mixed>> $data
     * @param array<string, mixed>             $item
     *
     * @return array<int, array<string, mixed>>
     */
    public function cartItemData(array $data, array $item): array
    {
        $product = $item['data'] ?? null;
        $guarantee = $product instanceof \WC_Product ? $this->sheets->guaranteeFor($product) : null;

        if ($guarantee !== null && $guarantee['years'] !== '') {
            $data[] = ['key' => self::label(self::GUARANTEE), 'value' => self::guaranteeText($guarantee)];
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $values Cart item.
     */
    public function copyToOrder(\WC_Order_Item_Product $item, string $key, array $values, \WC_Order $order): void
    {
        $product = $values['data'] ?? null;
        $guarantee = $product instanceof \WC_Product ? $this->sheets->guaranteeFor($product) : null;

        if ($guarantee === null) {
            return;
        }

        if ($guarantee['years'] !== '') {
            $item->add_meta_data(self::GUARANTEE, self::guaranteeText($guarantee), true);
        }

        if ($guarantee['software_updates'] !== '') {
            $item->add_meta_data(self::SOFTWARE, $guarantee['software_updates'], true);
        }

        if ($guarantee['battery'] !== '') {
            $item->add_meta_data(self::BATTERY, $guarantee['battery'], true);
        }
    }

    public function metaLabel(mixed $key, mixed $meta = null, mixed $item = null): mixed
    {
        $metaKey = is_object($meta) && isset($meta->key) && is_string($meta->key) ? $meta->key : '';

        return in_array($metaKey, [self::GUARANTEE, self::SOFTWARE], true) ? self::label($metaKey) : $key;
    }

    public function checkoutNotice(): void
    {
        $url = Guarantee::noticeUrl();

        if ($url !== '') {
            printf('<p class="fluko-gpsr-checkout-notice"><a href="%s" target="_blank" rel="noopener">%s</a></p>', esc_url($url), esc_html__('Your legal guarantee rights in the EU', 'fluko-gpsr-for-woocommerce'));
        }
    }

    /**
     * The guarantee notice and, for orders with batteries, how to return
     * waste batteries. Customer emails only.
     */
    public function emailNotes(mixed $order, mixed $toAdmin = false, mixed $plain = false, mixed $email = null): void
    {
        if (! $order instanceof \WC_Order || $toAdmin === true) {
            return;
        }

        $battery = false;

        foreach ($order->get_items() as $item) {
            if ($item instanceof \WC_Order_Item_Product && (string) $item->get_meta(self::BATTERY) !== '') {
                $battery = true;
                break;
            }
        }

        $url = Guarantee::noticeUrl();

        if ($plain === true) {
            if ($battery) {
                echo "\n" . esc_html(wp_strip_all_tags(Guarantee::batteryText())) . "\n";
            }

            if ($url !== '') {
                echo "\n" . esc_html__('Your legal guarantee rights in the EU', 'fluko-gpsr-for-woocommerce') . ': ' . esc_url_raw($url) . "\n";
            }

            return;
        }

        if ($battery) {
            echo '<div class="fluko-gpsr-email-battery" style="margin: 0 0 16px;">' . wp_kses(wpautop(Guarantee::batteryText()), SafetySheet::warningTags()) . '</div>';
        }

        if ($url !== '') {
            printf('<p class="fluko-gpsr-email-notice" style="margin: 0 0 16px;"><a href="%s">%s</a></p>', esc_url($url), esc_html__('Your legal guarantee rights in the EU', 'fluko-gpsr-for-woocommerce'));
        }
    }

    private static function label(string $key): string
    {
        return $key === self::SOFTWARE
            ? __('Software updates', 'fluko-gpsr-for-woocommerce')
            : __('Producer guarantee of durability', 'fluko-gpsr-for-woocommerce');
    }

    /**
     * "3 years, Acme, model X1": the length and who gives the guarantee.
     *
     * @param array{years_text: string, producer: string, model: string} $guarantee
     */
    private static function guaranteeText(array $guarantee): string
    {
        return implode(', ', array_filter([$guarantee['years_text'], $guarantee['producer'], $guarantee['model']], static fn(string $part): bool => $part !== ''));
    }
}
