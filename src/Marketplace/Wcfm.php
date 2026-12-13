<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Marketplace;

defined('ABSPATH') || exit;

/**
 * WCFM: a collapsible "Product safety" block in the product manager of the
 * frontend dashboard and a dashboard page with gaps, store defaults and
 * contacts. WCFM sends the product form serialised and saves it through
 * AJAX, so the values come from its parsed form, not from $_POST.
 */
final class Wcfm extends Dashboard
{
    public const ENDPOINT = 'wcfm-fluko-gpsr';
    private const SLUG = 'product-safety';

    public static function active(): bool
    {
        return function_exists('wcfm_is_vendor');
    }

    protected function button(): string
    {
        return 'wcfm_submit_button';
    }

    public function register(): void
    {
        $this->hooks->action('end_wcfm_products_manage', [$this, 'renderProduct'], 120, 1);
        $this->hooks->action('after_wcfm_products_manage_meta_save', [$this, 'saveProduct'], 30, 2);
        $this->hooks->filter('wcfm_query_vars', [$this, 'queryVars'], 30);
        $this->hooks->filter('wcfm_endpoint_title', [$this, 'title'], 30, 2);
        $this->hooks->filter('wcfm_menus', [$this, 'menus'], 30);
        $this->hooks->action('wcfm_load_views', [$this, 'renderPage'], 30, 1);
        $this->hooks->action('init', [$this, 'endpoints'], 30, 0);
        $this->hooks->action('wp_enqueue_scripts', [$this, 'enqueue']);
    }

    public function enqueue(): void
    {
        if (function_exists('is_wcfm_page') && is_wcfm_page()) {
            $this->form->enqueue();
        }
    }

    public function renderProduct(mixed $productId): void
    {
        ?>
        <div class="page_collapsible products_manage_fluko_gpsr simple variable external" id="wcfm_products_manage_form_fluko_gpsr_head"><label class="wcfmfa fa-shield-alt"></label><?php esc_html_e('Product safety', 'fluko-gpsr-for-woocommerce'); ?><span></span></div>
        <div class="wcfm-container simple variable external">
            <div id="wcfm_products_manage_form_fluko_gpsr_expander" class="wcfm-content">
                <?php $this->renderFields((int) $productId); ?>
            </div>
        </div>
        <div class="wcfm_clearfix"></div>
        <?php
    }

    /**
     * @param array<array-key, mixed> $form The product form as WCFM parsed it.
     */
    public function saveProduct(mixed $productId, mixed $form): void
    {
        $this->saveFrom(is_array($form) ? $form : [], (int) $productId);
    }

    /**
     * @param array<string, string> $vars
     *
     * @return array<string, string>
     */
    public function queryVars(array $vars): array
    {
        $vars[self::ENDPOINT] = self::SLUG;

        return $vars;
    }

    /**
     * WCFM reads its query vars on init before other plugins add theirs.
     */
    public function endpoints(): void
    {
        global $WCFM_Query; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- the global of WCFM.

        if (is_object($WCFM_Query) && method_exists($WCFM_Query, 'init_query_vars') && method_exists($WCFM_Query, 'add_endpoints')) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
            $WCFM_Query->init_query_vars(); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
            $WCFM_Query->add_endpoints(); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
        }
    }

    public function title(mixed $title, mixed $endpoint): mixed
    {
        return $endpoint === self::ENDPOINT ? __('Product safety', 'fluko-gpsr-for-woocommerce') : $title;
    }

    /**
     * @param array<string, array<string, mixed>> $menus
     *
     * @return array<string, array<string, mixed>>
     */
    public function menus(array $menus): array
    {
        $menus[self::ENDPOINT] = [
            'label' => __('Product safety', 'fluko-gpsr-for-woocommerce'),
            'url' => self::url(),
            'icon' => 'shield-alt',
            'priority' => 21,
        ];

        return $menus;
    }

    public function renderPage(mixed $endpoint): void
    {
        if ($endpoint !== self::ENDPOINT) {
            return;
        }
        ?>
        <div class="collapse wcfm-collapse">
            <div class="wcfm-page-headig">
                <span class="wcfmfa fa-shield-alt"></span>
                <span class="wcfm-page-heading-text"><?php esc_html_e('Product safety', 'fluko-gpsr-for-woocommerce'); ?></span>
                <?php do_action('wcfm_page_heading'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the page heading hook of WCFM, as its own views fire it.?>
            </div>
            <div class="wcfm-collapse-content">
                <div id="wcfm_page_load"></div>
                <div class="wcfm-container">
                    <div class="wcfm-content">
                        <?php $this->page->render(self::url(), [self::class, 'editUrl'], 'wcfm_submit_button', 'wcfm_submit_button'); ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    public static function url(): string
    {
        return function_exists('wcfm_get_endpoint_url') && function_exists('get_wcfm_page') ? (string) wcfm_get_endpoint_url(self::ENDPOINT, '', get_wcfm_page()) : '';
    }

    public static function editUrl(int $productId): string
    {
        return function_exists('get_wcfm_edit_product_url') ? (string) get_wcfm_edit_product_url($productId) : '';
    }
}
