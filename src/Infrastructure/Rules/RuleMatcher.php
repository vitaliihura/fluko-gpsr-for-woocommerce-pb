<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Rules;

use Fluko\Gpsr\Domain\ConditionType;
use Fluko\Gpsr\Domain\Layer;
use Fluko\Gpsr\Domain\ProductSubject;
use Fluko\Gpsr\Domain\Rule;
use Fluko\Gpsr\Infrastructure\Catalog\ProductSafety;
use Fluko\Gpsr\Infrastructure\Catalog\TermChain;

defined('ABSPATH') || exit;

/**
 * Finds the rules a product meets. Conditions look at the parent product:
 * its categories and brands with their parents, tags, global attribute terms,
 * shipping class and SKU.
 */
final class RuleMatcher
{
    public function __construct(
        private readonly RuleRepository $rules,
        private readonly TermChain $terms,
    ) {}

    /**
     * @return list<Layer> Layers of the matching rules, in rule order.
     */
    public function layers(int $productId): array
    {
        $rules = $this->rules->all();

        if ($rules === []) {
            return [];
        }

        $subject = $this->subject($productId);

        return array_values(array_map(
            static fn(Rule $rule): Layer => $rule->layer,
            array_filter($rules, static fn(Rule $rule): bool => $rule->matches($subject)),
        ));
    }

    /**
     * @return list<Rule>
     */
    public function matching(int $productId): array
    {
        $subject = $this->subject($productId);

        return array_values(array_filter($this->rules->all(), static fn(Rule $rule): bool => $rule->matches($subject)));
    }

    public function subject(int $productId): ProductSubject
    {
        $attributes = [];

        foreach (function_exists('wc_get_attribute_taxonomy_names') ? wc_get_attribute_taxonomy_names() : [] as $taxonomy) {
            $attributes = [...$attributes, ...$this->ids($productId, $taxonomy)];
        }

        return new ProductSubject([
            ConditionType::Category->value => $this->terms->for($productId, ProductSafety::CATEGORY_TAXONOMY),
            ConditionType::Brand->value => $this->terms->for($productId, ProductSafety::BRAND_TAXONOMY),
            ConditionType::Tag->value => $this->ids($productId, 'product_tag'),
            ConditionType::Attribute->value => $attributes,
            ConditionType::ShippingClass->value => $this->ids($productId, 'product_shipping_class'),
        ], trim((string) get_post_meta($productId, '_sku', true)));
    }

    /**
     * @return list<int>
     */
    private function ids(int $productId, string $taxonomy): array
    {
        if (! taxonomy_exists($taxonomy)) {
            return [];
        }

        $ids = wp_get_object_terms($productId, $taxonomy, ['fields' => 'ids']);

        return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
    }
}
