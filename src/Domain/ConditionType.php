<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * What a rule condition looks at. Term conditions hold term IDs, the SKU
 * condition holds prefixes.
 */
enum ConditionType: string
{
    case Category = 'category';
    case Brand = 'brand';
    case Tag = 'tag';
    case Attribute = 'attribute';
    case ShippingClass = 'shipping_class';
    case SkuPrefix = 'sku_prefix';

    public function holdsTerms(): bool
    {
        return $this !== self::SkuPrefix;
    }
}
