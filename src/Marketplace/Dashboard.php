<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Marketplace;

use Fluko\Gpsr\Admin\FieldCatalog;
use Fluko\Gpsr\Domain\Layer;
use Fluko\Gpsr\Domain\Level;
use Fluko\Gpsr\Infrastructure\Catalog\LayerStore;
use Fluko\Gpsr\Infrastructure\Catalog\ProductSafety;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * What the three marketplace dashboards share: the safety fields of one
 * product and their save. Each dashboard wraps them in its own markup.
 */
abstract class Dashboard implements Module
{
    public function __construct(
        protected readonly Hooks $hooks,
        protected readonly LayerStore $store,
        protected readonly ProductSafety $safety,
        protected readonly SellerForm $form,
        protected readonly SellerSave $save,
        protected readonly SellerPage $page,
    ) {}

    abstract public static function active(): bool;

    /**
     * Classes of the dashboard's secondary buttons.
     */
    abstract protected function button(): string;

    protected function renderFields(int $productId): void
    {
        $product = $productId > 0 ? wc_get_product($productId) : null;
        $level = $product instanceof \WC_Product && $product->is_type('variation') ? Level::Variation : Level::Product;

        SellerForm::nonce();
        $this->form->useButton($this->button());

        if ($product instanceof \WC_Product) {
            $this->form->renderStatus($productId);
        }

        $this->form->render(
            FieldCatalog::fields($level),
            $product instanceof \WC_Product ? $this->store->post($productId, $level) : new Layer($level, 0, []),
            $product instanceof \WC_Product ? $this->safety->inherited($product) : null,
            get_current_user_id(),
        );
    }

    /**
     * @param array<array-key, mixed> $source $_POST or the parsed form of the dashboard.
     */
    protected function saveFrom(array $source, int $productId): void
    {
        $raw = SellerForm::submitted($source);

        if ($raw !== null && $productId > 0) {
            $this->save->saveProduct($productId, get_current_user_id(), $raw);
        }
    }
}
