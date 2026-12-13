<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Frontend;

use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Adds the manufacturer, the model and the MPN to the schema.org Product
 * data WooCommerce prints on the product page.
 */
final class StructuredData implements Module
{
    public function __construct(
        private readonly Hooks $hooks,
        private readonly SafetySheet $sheets,
    ) {}

    public function register(): void
    {
        $this->hooks->filter('woocommerce_structured_data_product', [$this, 'product'], 10, 2);
    }

    /**
     * @param array<string, mixed> $markup
     *
     * @return array<string, mixed>
     */
    public function product(array $markup, mixed $product): array
    {
        if (! $product instanceof \WC_Product) {
            return $markup;
        }

        $sheet = $this->sheets->for($product);

        if ($sheet === null) {
            return $markup;
        }

        foreach ($sheet['parties'] as $party) {
            if ($party['role'] === 'manufacturer' && ! isset($markup['manufacturer'])) {
                $markup['manufacturer'] = self::organization($party);
            }
        }

        foreach ($sheet['identifiers'] as $row) {
            if ($row['key'] === 'model' && ! isset($markup['model'])) {
                $markup['model'] = $row['value'];
            }

            if ($row['key'] === 'mpn' && ! isset($markup['mpn'])) {
                $markup['mpn'] = $row['value'];
            }
        }

        return $markup;
    }

    /**
     * @param array{name: string, postal: array{street: string, postcode: string, city: string, region: string, country: string}, email: string, contact_url: string} $party
     *
     * @return array<string, mixed>
     */
    private static function organization(array $party): array
    {
        $address = array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => $party['postal']['street'],
            'postalCode' => $party['postal']['postcode'],
            'addressLocality' => $party['postal']['city'],
            'addressRegion' => $party['postal']['region'],
            'addressCountry' => $party['postal']['country'],
        ], static fn(string $value): bool => $value !== '');

        return array_filter([
            '@type' => 'Organization',
            'name' => $party['name'],
            'address' => count($address) > 1 ? $address : null,
            'email' => $party['email'] !== '' ? $party['email'] : null,
            'url' => $party['contact_url'] !== '' ? $party['contact_url'] : null,
        ], static fn($value): bool => $value !== null);
    }
}
