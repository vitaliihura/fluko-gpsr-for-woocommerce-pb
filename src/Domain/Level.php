<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * Where a value can be set. A product takes each value from the first level
 * that has it, in the order the resolver receives the layers. Rules sit
 * between the product and its brand: a product value still wins, and a rule
 * beats the brand and category it may be narrowing down. On a marketplace
 * the seller's defaults come after the brand and before the category:
 * categories are shared by every seller, the seller knows its goods better.
 */
enum Level: string
{
    case Variation = 'variation';
    case Product = 'product';
    case Rule = 'rule';
    case Brand = 'brand';
    case Seller = 'seller';
    case Category = 'category';
    case Store = 'store';
}
