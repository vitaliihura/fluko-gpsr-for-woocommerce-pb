<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * What the product itself already carries in WooCommerce and Article 19(c)
 * relies on: a picture and identifiers.
 */
final class ProductFacts
{
    public function __construct(
        public readonly bool $hasImage,
        public readonly string $gtin = '',
        public readonly string $mpn = '',
        public readonly string $sku = '',
        // Stands in for the type when the shop treats the product name as
        // the type; empty otherwise.
        public readonly string $type = '',
    ) {}
}
