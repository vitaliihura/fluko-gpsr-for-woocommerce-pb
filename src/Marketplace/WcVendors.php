<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Marketplace;

defined('ABSPATH') || exit;

/**
 * WC Vendors: a "Product safety" tab in the product form of the vendor
 * dashboard and a dashboard page with gaps, store defaults and contacts.
 */
final class WcVendors extends Dashboard
{
    public const SLUG = 'product-safety';
    private const TAB = 'fluko_gpsr';

    public static function active(): bool
    {
        return class_exists('WCV_Vendors');
    }

    protected function button(): string
    {
        return 'wcv-button wcv-button-secondary';
    }

    public function register(): void
    {
        $this->hooks->filter('wcv_product_meta_tabs', [$this, 'tabs']);
        $this->hooks->action('wcv_after_shipping_tab', [$this, 'renderProduct'], 20, 1);
        $this->hooks->action('wcv_save_product', [$this, 'saveProduct'], 20, 1);
        $this->hooks->filter('wcv_dashboard_custom_pages', [$this, 'pages']);
        $this->hooks->filter('wcv_dashboard_pages_nav', [$this, 'nav']);
        $this->hooks->action('wcvendors_dashboard_custom_page', [$this, 'renderPage'], 10, 1);
        $this->hooks->action('wp_enqueue_scripts', [$this, 'enqueue']);
    }

    public function enqueue(): void
    {
        $ids = array_map('intval', (array) get_option('wcvendors_vendor_dashboard_page_id', []));

        if ($ids !== [] && is_page($ids)) {
            $this->form->enqueue();
        }
    }

    /**
     * @param array<string, array<string, mixed>> $tabs
     *
     * @return array<string, array<string, mixed>>
     */
    public function tabs(array $tabs): array
    {
        $tabs[self::TAB] = [
            'label' => __('Product safety', 'fluko-gpsr-for-woocommerce'),
            'target' => self::TAB,
            'class' => [],
        ];

        return $tabs;
    }

    public function renderProduct(mixed $productId): void
    {
        ?>
        <div class="tabs-content hide-all" id="<?php echo esc_attr(self::TAB); ?>">
            <?php $this->renderFields((int) $productId); ?>
        </div>
        <?php
    }

    public function saveProduct(mixed $productId): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- SellerForm::submitted() checks the nonce.
        $this->saveFrom($_POST, (int) $productId);
    }

    /**
     * @param array<string, array<string, mixed>> $pages
     *
     * @return array<string, array<string, mixed>>
     */
    public function pages(array $pages): array
    {
        $pages[self::SLUG] = ['slug' => self::SLUG, 'label' => __('Product safety', 'fluko-gpsr-for-woocommerce')];

        return $pages;
    }

    /**
     * @param array<string, array<string, mixed>> $pages
     *
     * @return array<string, array<string, mixed>>
     */
    public function nav(array $pages): array
    {
        $item = [self::SLUG => [
            'label' => __('Product safety', 'fluko-gpsr-for-woocommerce'),
            'slug' => self::SLUG,
            'id' => self::SLUG,
            'icon' => 'wcv-icon-products',
        ]];

        // After the products, before settings and logout.
        $at = array_search('product', array_keys($pages), true);

        return $at === false ? $pages + $item : array_slice($pages, 0, $at + 1, true) + $item + array_slice($pages, $at + 1, null, true);
    }

    public function renderPage(mixed $object): void
    {
        if ($object !== self::SLUG) {
            return;
        }
        ?>
        <div class="wcv-gap-bottom">
            <h3 class="wcv-tab-page-heading"><?php esc_html_e('Product safety', 'fluko-gpsr-for-woocommerce'); ?></h3>
        </div>
        <?php
        $this->page->render(self::url(), [self::class, 'editUrl'], 'wcv-button', 'wcv-button wcv-button-secondary');
    }

    public static function url(): string
    {
        return class_exists('WCV_Vendor_Dashboard') ? (string) \WCV_Vendor_Dashboard::get_dashboard_page_url(self::SLUG) : '';
    }

    public static function editUrl(int $productId): string
    {
        return class_exists('WCV_Vendor_Dashboard') ? (string) \WCV_Vendor_Dashboard::get_dashboard_page_url('product/edit/' . $productId) : '';
    }
}
