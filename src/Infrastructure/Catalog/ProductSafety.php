<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Catalog;

use Fluko\Gpsr\Domain\Assessment;
use Fluko\Gpsr\Domain\Completeness;
use Fluko\Gpsr\Domain\Layer;
use Fluko\Gpsr\Domain\Level;
use Fluko\Gpsr\Domain\ProductFacts;
use Fluko\Gpsr\Domain\Resolution;
use Fluko\Gpsr\Domain\Resolver;

defined('ABSPATH') || exit;

/**
 * The product safety record of a WooCommerce product: which layers apply,
 * what they resolve to and what is still missing.
 */
final class ProductSafety
{
    public const BRAND_TAXONOMY = 'product_brand';
    public const CATEGORY_TAXONOMY = 'product_cat';

    public function __construct(
        private readonly LayerStore $store,
        private readonly TermChain $terms,
        private readonly Resolver $resolver,
        private readonly Completeness $completeness,
        /** @var \Closure(): bool Whether the product name serves as the type. */
        private readonly \Closure $nameAsType,
        /** @var \Closure(int): list<Layer> Layers of the rules a product meets. */
        private readonly \Closure $rules,
        /** @var \Closure(int): int The marketplace seller of a product, 0 without one. */
        private readonly ?\Closure $seller = null,
    ) {}

    /**
     * @return list<Layer> Most specific first.
     */
    public function layers(\WC_Product $product): array
    {
        $layers = [];
        $parentId = $product->get_id();

        if ($product instanceof \WC_Product_Variation) {
            $layers[] = $this->store->post($product->get_id(), Level::Variation);
            $parentId = $product->get_parent_id();
        }

        $layers[] = $this->store->post($parentId, Level::Product);

        foreach (($this->rules)($parentId) as $layer) {
            $layers[] = $layer;
        }

        foreach ($this->terms->for($parentId, self::BRAND_TAXONOMY) as $term) {
            $layers[] = $this->store->term($term, Level::Brand);
        }

        $seller = $this->seller !== null ? ($this->seller)($parentId) : 0;

        if ($seller > 0) {
            $layers[] = $this->store->user($seller);
        }

        foreach ($this->terms->for($parentId, self::CATEGORY_TAXONOMY) as $term) {
            $layers[] = $this->store->term($term, Level::Category);
        }

        $layers[] = $this->store->store();

        return $layers;
    }

    public function resolve(\WC_Product $product): Resolution
    {
        return $this->resolver->resolve($this->layers($product));
    }

    /**
     * What the product would get without its own values: the base for the
     * "inherited" hints next to each field.
     */
    public function inherited(\WC_Product $product): Resolution
    {
        return $this->resolver->resolve(array_slice($this->layers($product), 1));
    }

    /**
     * A variable product is assessed through its variations: the offer page
     * shows the data of the variation a customer picks.
     */
    public function assess(\WC_Product $product): Assessment
    {
        if ($product->is_type('variable')) {
            $parts = [];

            foreach ($product->get_children() as $childId) {
                $child = wc_get_product($childId);

                if ($child instanceof \WC_Product_Variation) {
                    $parts[] = $this->assessOne($child);
                }
            }

            if ($parts !== []) {
                return Assessment::combine($parts);
            }
        }

        return $this->assessOne($product);
    }

    public function assessOne(\WC_Product $product): Assessment
    {
        return $this->completeness->assess($this->resolve($product), $this->facts($product));
    }

    public function facts(\WC_Product $product): ProductFacts
    {
        $parent = $product instanceof \WC_Product_Variation ? wc_get_product($product->get_parent_id()) : null;
        $own = static fn(callable $read): string => trim((string) $read($product));
        $inherited = static fn(callable $read): string => $parent instanceof \WC_Product ? trim((string) $read($parent)) : '';

        $gtin = static fn(\WC_Product $p): string => (string) $p->get_global_unique_id();
        // WooCommerce 11.4 adds an MPN field of its own.
        $mpn = static fn(\WC_Product $p): string => method_exists($p, 'get_mpn') ? (string) $p->get_mpn() : '';

        return new ProductFacts(
            hasImage: (int) $product->get_image_id() > 0,
            gtin: $own($gtin) !== '' ? $own($gtin) : $inherited($gtin),
            mpn: $own($mpn) !== '' ? $own($mpn) : $inherited($mpn),
            sku: trim((string) $product->get_sku()),
            type: ($this->nameAsType)() ? trim($product->get_name()) : '',
        );
    }
}
