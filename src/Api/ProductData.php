<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Api;

use Fluko\Gpsr\Frontend\SafetySheet;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * The resolved product safety data in the Store API (extensions.fluko_gpsr
 * of wc/store/v1/products) and in the WooCommerce REST API (fluko_gpsr of
 * wc/v3/products and their variations), read only. The stored values stay
 * writable through meta_data, under the keys in docs/hooks.md.
 */
final class ProductData implements Module
{
    public const NAMESPACE = 'fluko_gpsr';

    public function __construct(
        private readonly Hooks $hooks,
        private readonly SafetySheet $sheets,
    ) {}

    public function register(): void
    {
        if (did_action('woocommerce_blocks_loaded') > 0) {
            $this->registerStoreApi();
        } else {
            $this->hooks->action('woocommerce_blocks_loaded', [$this, 'registerStoreApi'], 10, 0);
        }

        $this->hooks->filter('woocommerce_rest_prepare_product_object', [$this, 'rest'], 10, 2);
        $this->hooks->filter('woocommerce_rest_prepare_product_variation_object', [$this, 'rest'], 10, 2);
    }

    public function registerStoreApi(): void
    {
        if (! function_exists('woocommerce_store_api_register_endpoint_data')) {
            return;
        }

        woocommerce_store_api_register_endpoint_data([
            'endpoint' => 'product',
            'namespace' => self::NAMESPACE,
            'data_callback' => fn(mixed $product): array => $product instanceof \WC_Product ? $this->data($product) : [],
            'schema_callback' => [self::class, 'schema'],
            'schema_type' => ARRAY_A,
        ]);
    }

    /**
     * @param \WP_REST_Response|mixed $response
     *
     * @return \WP_REST_Response|mixed
     */
    public function rest(mixed $response, mixed $product): mixed
    {
        if ($response instanceof \WP_REST_Response && $product instanceof \WC_Product) {
            $data = $response->get_data();

            if (is_array($data)) {
                $data[self::NAMESPACE] = $this->data($product);
                $response->set_data($data);
            }
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    public function data(\WC_Product $product): array
    {
        $sheet = $this->sheets->for($product);

        if ($sheet === null) {
            return ['excluded' => true];
        }

        unset($sheet['product_id']);

        return ['excluded' => false] + $sheet;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function schema(): array
    {
        $readonly = ['context' => ['view', 'edit'], 'readonly' => true];

        return [
            'excluded' => ['description' => __('Whether the product is outside the GPSR.', 'fluko-gpsr-for-woocommerce'), 'type' => 'boolean'] + $readonly,
            'parties' => ['description' => __('Manufacturer, EU responsible person and importer with their postal and electronic addresses.', 'fluko-gpsr-for-woocommerce'), 'type' => 'array', 'items' => ['type' => 'object']] + $readonly,
            'identifiers' => ['description' => __('Type or model, GTIN, MPN, or the SKU when there is no other number.', 'fluko-gpsr-for-woocommerce'), 'type' => 'array', 'items' => ['type' => 'object']] + $readonly,
            'warnings' => ['description' => __('Warnings and safety information, HTML.', 'fluko-gpsr-for-woocommerce'), 'type' => 'string'] + $readonly,
            'no_warnings' => ['description' => __('Whether the product needs no warnings.', 'fluko-gpsr-for-woocommerce'), 'type' => 'boolean'] + $readonly,
            'pictograms' => ['description' => __('GHS hazard pictograms with code, name and image URL.', 'fluko-gpsr-for-woocommerce'), 'type' => 'array', 'items' => ['type' => 'object']] + $readonly,
            'documents' => ['description' => __('Safety documents with title and URL.', 'fluko-gpsr-for-woocommerce'), 'type' => 'array', 'items' => ['type' => 'object']] + $readonly,
            'guarantee' => ['description' => __('Producer durability guarantee in years, software updates, repairability class, spare parts and repair, battery, and the link to the legal guarantee notice.', 'fluko-gpsr-for-woocommerce'), 'type' => 'object'] + $readonly,
        ];
    }
}
