<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Index;

use Fluko\Gpsr\Domain\Assessment;
use Fluko\Gpsr\Domain\Gap;
use Fluko\Gpsr\Domain\Status;
use Fluko\Gpsr\Infrastructure\Catalog\ProductSafety;

defined('ABSPATH') || exit;

/**
 * Stores the assessment of every product, so the product list, its filter
 * and the overview read two meta values instead of resolving inheritance for
 * each row.
 */
final class CompletenessIndex
{
    public const STATUS_META = '_fluko_gpsr_status';
    public const GAPS_META = '_fluko_gpsr_gaps';

    public function __construct(private readonly ProductSafety $safety) {}

    /**
     * Recomputes a product. A variation refreshes its parent, which also
     * stores the result of each variation.
     */
    public function refresh(int $productId): ?Assessment
    {
        $product = wc_get_product($productId);

        if (! $product instanceof \WC_Product) {
            return null;
        }

        if ($product instanceof \WC_Product_Variation) {
            return $this->refresh($product->get_parent_id());
        }

        if ($product->is_type('variable')) {
            foreach ($product->get_children() as $childId) {
                $child = wc_get_product($childId);

                if ($child instanceof \WC_Product_Variation) {
                    $this->write($childId, $this->safety->assessOne($child));
                }
            }
        }

        $assessment = $this->safety->assess($product);
        $this->write($productId, $assessment);

        return $assessment;
    }

    /**
     * @return array{status: Status, gaps: list<Gap>}|null Null when the product was never assessed.
     */
    public function read(int $productId): ?array
    {
        $status = Status::tryFrom((string) get_post_meta($productId, self::STATUS_META, true));

        if ($status === null) {
            return null;
        }

        $gaps = [];

        foreach (explode(',', (string) get_post_meta($productId, self::GAPS_META, true)) as $code) {
            $gap = Gap::tryFrom($code);

            if ($gap !== null) {
                $gaps[] = $gap;
            }
        }

        return ['status' => $status, 'gaps' => $gaps];
    }

    private function write(int $postId, Assessment $assessment): void
    {
        // WordPress keeps no meta for id 0 and ignores such calls anyway.
        if ($postId < 1) {
            return;
        }

        update_post_meta($postId, self::STATUS_META, $assessment->status->value);

        if ($assessment->gaps === []) {
            delete_post_meta($postId, self::GAPS_META);
        } else {
            update_post_meta($postId, self::GAPS_META, implode(',', $assessment->gapCodes()));
        }

        /**
         * A product or variation was checked again, after its data or the
         * data it inherits changed.
         *
         * @param int $postId
         */
        do_action('fluko_gpsr_product_refreshed', $postId);
    }
}
