<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Marketplace;

use Fluko\Gpsr\Admin\FieldCatalog;
use Fluko\Gpsr\Admin\PictogramPicker;
use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\Level;
use Fluko\Gpsr\Domain\Pictogram;
use Fluko\Gpsr\Frontend\Pictograms;

defined('ABSPATH') || exit;

/**
 * Dokan: a "Product safety" section in the product form of the vendor
 * dashboard, a dashboard page with gaps, store defaults and contacts, and
 * a gaps widget on the dashboard home. Dokan Lite edits simple products in
 * this form; the new editor gets the same fields through its schema.
 */
final class Dokan extends Dashboard
{
    public const ENDPOINT = 'product-safety';
    public const SCHEMA_PREFIX = 'fluko_gpsr_';
    private const SECTION = 'fluko_gpsr_section';

    public static function active(): bool
    {
        return function_exists('dokan_is_user_seller');
    }

    protected function button(): string
    {
        return 'dokan-btn dokan-btn-default';
    }

    public function register(): void
    {
        $this->hooks->action('dokan_product_edit_after_main', [$this, 'renderProduct'], 20, 2);
        $this->hooks->action('dokan_product_updated', [$this, 'saveProduct'], 10, 2);
        $this->hooks->action('dokan_new_product_added', [$this, 'saveProduct'], 10, 2);
        $this->hooks->filter('dokan_product_editor_layouts', [$this, 'layouts']);
        $this->hooks->filter('dokan_product_editor_schema', [$this, 'schema'], 10, 2);
        $this->hooks->filter('dokan_product_editor_schema_value', [$this, 'schemaValue'], 10, 3);
        $this->hooks->filter('dokan_query_var_filter', [$this, 'queryVars']);
        $this->hooks->filter('dokan_get_dashboard_nav', [$this, 'nav']);
        $this->hooks->action('dokan_load_custom_template', [$this, 'renderPage']);
        $this->hooks->action('dokan_dashboard_right_widgets', [$this, 'renderWidget'], 20, 0);
        $this->hooks->action('wp_enqueue_scripts', [$this, 'enqueue']);
    }

    public function enqueue(): void
    {
        if (function_exists('dokan_is_seller_dashboard') && dokan_is_seller_dashboard()) {
            $this->form->enqueue();
        }
    }

    public function renderProduct(mixed $post, mixed $postId): void
    {
        ?>
        <div class="dokan-edit-row dokan-clearfix fluko-gpsr-dokan">
            <div class="dokan-section-heading">
                <h2><i class="fas fa-shield-alt" aria-hidden="true"></i> <?php esc_html_e('Product safety', 'fluko-gpsr-for-woocommerce'); ?></h2>
                <p><?php esc_html_e('Manufacturer, warnings and documents the EU General Product Safety Regulation asks for.', 'fluko-gpsr-for-woocommerce'); ?></p>
                <a href="#" class="dokan-section-toggle"><i class="fas fa-sort-down fa-flip-vertical" aria-hidden="true"></i></a>
                <div class="dokan-clearfix"></div>
            </div>
            <div class="dokan-section-content">
                <?php $this->renderFields((int) $postId); ?>
            </div>
        </div>
        <?php
    }

    /**
     * The classic form posts the fields with a nonce; the new editor sends
     * them by schema ID through the REST API, which checked the user.
     */
    public function saveProduct(mixed $productId, mixed $data = null): void
    {
        $productId = (int) $productId;

        if (defined('REST_REQUEST') && REST_REQUEST && is_array($data)) {
            $raw = [];

            foreach (self::schemaFields() as $field) {
                if (array_key_exists(self::SCHEMA_PREFIX . $field->value, $data)) {
                    $value = $data[self::SCHEMA_PREFIX . $field->value];
                    // Selects arrive as one-item lists, pictograms as a list.
                    $raw[$field->value] = is_array($value) && FieldCatalog::kind($field) !== FieldCatalog::PICTOGRAMS ? (string) reset($value) : $value;
                }
            }

            if ($raw !== []) {
                $own = $this->store->post($productId, Level::Product);

                // Fields the editor does not show keep their values.
                foreach (FieldCatalog::fields(Level::Product) as $field) {
                    if (! array_key_exists($field->value, $raw)) {
                        $raw[$field->value] = FieldCatalog::kind($field) === FieldCatalog::DOCUMENTS ? implode(',', (array) ($own->get($field) ?? [])) : $own->formValue($field);
                    }
                }

                $this->save->saveProduct($productId, get_current_user_id(), $raw);
            }

            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- SellerForm::submitted() checks the nonce.
        $this->saveFrom($_POST, $productId);
    }

    /**
     * Fields of the new editor: all product fields but the documents, which
     * need the media library the editor does not offer to other plugins.
     *
     * @return list<Field>
     */
    private static function schemaFields(): array
    {
        return array_values(array_filter(FieldCatalog::fields(Level::Product), static fn(Field $field): bool => $field !== Field::Documents));
    }

    /**
     * @param array<int, array<string, mixed>> $layouts
     *
     * @return array<int, array<string, mixed>>
     */
    public function layouts(array $layouts): array
    {
        $layouts[] = [
            'id' => self::SECTION,
            'parent_id' => 'primary_column',
            'priority' => 35,
            'label' => __('Product safety', 'fluko-gpsr-for-woocommerce'),
            'description' => __('Manufacturer, warnings and documents the EU General Product Safety Regulation asks for.', 'fluko-gpsr-for-woocommerce'),
            'layout' => ['type' => 'card', 'withHeader' => true],
            'children' => array_map(static fn(Field $field): string => self::SCHEMA_PREFIX . $field->value, self::schemaFields()),
        ];

        return $layouts;
    }

    /**
     * @param array<int, array<string, mixed>> $items
     *
     * @return array<int, array<string, mixed>>
     */
    public function schema(array $items, mixed $productId = 0): array
    {
        $product = wc_get_product((int) $productId);
        $own = $this->store->post($product instanceof \WC_Product ? $product->get_id() : 0, Level::Product);
        $inherited = $product instanceof \WC_Product ? $this->safety->inherited($product) : null;
        $userId = get_current_user_id();
        $seller = SellerSave::restricted($userId) ? $userId : 0;

        $items[] = [
            'id' => self::SECTION,
            'section_id' => null,
            'type' => 'section',
            'label' => __('Product safety', 'fluko-gpsr-for-woocommerce'),
            'visibility' => true,
        ];

        foreach (self::schemaFields() as $field) {
            $kind = FieldCatalog::kind($field);
            $item = [
                'id' => self::SCHEMA_PREFIX . $field->value,
                'section_id' => self::SECTION,
                'type' => 'field',
                'label' => FieldCatalog::label($field),
                'description' => FieldCatalog::hint($field),
                'visibility' => true,
                'priority' => 30,
            ];

            switch ($kind) {
                case FieldCatalog::PARTY:
                case FieldCatalog::FLAG:
                case FieldCatalog::SELECT:
                    $item['variant'] = 'select';
                    $item['options'] = array_map('strval', $this->form->options($field, $own, $inherited, $seller));
                    break;
                case FieldCatalog::PICTOGRAMS:
                    $item['variant'] = 'multiselect';
                    $item['options'] = [];

                    foreach (Pictogram::cases() as $pictogram) {
                        $item['options'][(string) $pictogram->value] = $pictogram->code() . ' ' . Pictograms::label($pictogram);
                    }
                    break;
                case FieldCatalog::TEXTAREA:
                    $item['variant'] = 'textarea';
                    $item['placeholder'] = wp_strip_all_tags($inherited?->text($field) ?? '');
                    break;
                default:
                    $item['variant'] = 'text';
                    $item['placeholder'] = $inherited?->text($field) ?? '';
            }

            $items[] = $item;
        }

        return $items;
    }

    public function schemaValue(mixed $value, mixed $name, mixed $product): mixed
    {
        if (! is_string($name) || ! str_starts_with($name, self::SCHEMA_PREFIX) || ! $product instanceof \WC_Product) {
            return $value;
        }

        $field = Field::tryFrom(substr($name, strlen(self::SCHEMA_PREFIX)));

        if ($field === null) {
            return $value;
        }

        $own = $this->store->post($product->get_id(), Level::Product);

        return FieldCatalog::kind($field) === FieldCatalog::PICTOGRAMS
            ? array_map('strval', PictogramPicker::numbers($own->get($field)))
            : $own->formValue($field);
    }

    /**
     * @param array<int|string, string> $vars
     *
     * @return array<int|string, string>
     */
    public function queryVars(array $vars): array
    {
        $vars[] = self::ENDPOINT;

        return $vars;
    }

    /**
     * @param array<string, array<string, mixed>> $menus
     *
     * @return array<string, array<string, mixed>>
     */
    public function nav(array $menus): array
    {
        $menus['fluko-gpsr'] = [
            'title' => __('Product safety', 'fluko-gpsr-for-woocommerce'),
            'icon' => '<i class="fas fa-shield-alt"></i>',
            'icon_name' => 'ShieldCheck',
            'url' => function_exists('dokan_get_navigation_url') ? dokan_get_navigation_url(self::ENDPOINT) : '',
            'pos' => 35,
            'permission' => 'dokan_view_product_menu',
        ];

        return $menus;
    }

    /**
     * @param array<string, mixed> $vars
     */
    public function renderPage(mixed $vars): void
    {
        if (! is_array($vars) || ! isset($vars[self::ENDPOINT])) {
            return;
        }

        $url = function_exists('dokan_get_navigation_url') ? dokan_get_navigation_url(self::ENDPOINT) : '';
        // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the page wrapper of Dokan, as its own templates fire it.
        ?>
        <?php do_action('dokan_dashboard_wrap_start'); ?>
        <div class="dokan-dashboard-wrap">
            <?php do_action('dokan_dashboard_content_before'); ?>
            <div class="dokan-dashboard-content">
                <?php do_action('dokan_dashboard_content_inside_before'); ?>
                <article class="dashboard-content-area fluko-gpsr-dokan-page">
                    <h1 class="entry-title"><?php esc_html_e('Product safety', 'fluko-gpsr-for-woocommerce'); ?></h1>
                    <?php
                    if (current_user_can('dokan_view_product_menu')) {
                        $this->page->render($url, [self::class, 'editUrl'], 'dokan-btn dokan-btn-theme', 'dokan-btn dokan-btn-default');
                    } elseif (function_exists('dokan_get_template_part')) {
                        dokan_get_template_part('global/no-permission');
                    }
        ?>
                </article>
                <?php do_action('dokan_dashboard_content_inside_after'); ?>
            </div>
            <?php do_action('dokan_dashboard_content_after'); ?>
        </div>
        <?php do_action('dokan_dashboard_wrap_end'); ?>
        <?php
        // phpcs:enable
    }

    public function renderWidget(): void
    {
        $gaps = SellerPage::gaps(get_current_user_id(), 1);
        $url = function_exists('dokan_get_navigation_url') ? dokan_get_navigation_url(self::ENDPOINT) : '';
        ?>
        <div class="dashboard-widget fluko-gpsr-dokan-widget">
            <div class="widget-title"><i class="fas fa-shield-alt" aria-hidden="true"></i> <?php esc_html_e('Product safety', 'fluko-gpsr-for-woocommerce'); ?></div>
            <p>
                <?php
                echo esc_html(
                    $gaps['total'] === 0
                        ? __('All checked products have the safety data GPSR asks for.', 'fluko-gpsr-for-woocommerce')
                        /* translators: %d: number of products with missing safety data. */
                        : sprintf(_n('%d product misses safety data.', '%d products miss safety data.', $gaps['total'], 'fluko-gpsr-for-woocommerce'), $gaps['total']),
                );
        ?>
                <a href="<?php echo esc_url($url); ?>"><?php esc_html_e('Open product safety', 'fluko-gpsr-for-woocommerce'); ?></a>
            </p>
        </div>
        <?php
    }

    public static function editUrl(int $productId): string
    {
        $product = wc_get_product($productId);

        return function_exists('dokan_edit_product_url') && $product instanceof \WC_Product ? (string) dokan_edit_product_url($product) : '';
    }
}
