<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Infrastructure\Marketplace\Sellers;
use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\Gap;
use Fluko\Gpsr\Domain\Status;
use Fluko\Gpsr\Infrastructure\Catalog\LayerStore;
use Fluko\Gpsr\Infrastructure\Index\CompletenessIndex;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;
use Fluko\Gpsr\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Products list: a GPSR column, a filter by status or by missing item, and
 * directory fields in the core bulk edit. All three read the index, so the
 * list stays as fast as without the plugin.
 */
final class ProductList implements Module
{
    public const FILTER = 'fluko_gpsr';
    public const SELLER = 'fluko_gpsr_seller';
    private const BULK = 'fluko_gpsr_bulk';
    private const UNCHECKED = 'unchecked';
    private const CLEAR = 'clear';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly LayerStore $store,
        private readonly CompletenessIndex $index,
        private readonly Choices $choices,
    ) {}

    public static function url(string $filter = 'incomplete', int $seller = 0): string
    {
        $args = ['post_type' => 'product', self::FILTER => $filter];

        if ($seller > 0) {
            $args[self::SELLER] = $seller;
        }

        return add_query_arg($args, admin_url('edit.php'));
    }

    public function register(): void
    {
        $this->hooks->filter('manage_edit-product_columns', [$this, 'addColumn']);
        $this->hooks->action('manage_product_posts_custom_column', [$this, 'renderColumn'], 10, 2);
        $this->hooks->action('restrict_manage_posts', [$this, 'renderFilter'], 20, 1);
        $this->hooks->action('pre_get_posts', [$this, 'applyFilter']);
        $this->hooks->action('woocommerce_product_bulk_edit_end', [$this, 'renderBulk'], 10, 0);
        $this->hooks->action('woocommerce_product_bulk_edit_save', [$this, 'saveBulk']);
    }

    /**
     * @param array<string, string> $columns
     *
     * @return array<string, string>
     */
    public function addColumn(array $columns): array
    {
        $result = [];

        foreach ($columns as $key => $label) {
            if ($key === 'date') {
                $result[self::FILTER] = __('GPSR', 'fluko-gpsr-for-woocommerce');
            }

            $result[$key] = $label;
        }

        $result[self::FILTER] ??= __('GPSR', 'fluko-gpsr-for-woocommerce');

        return $result;
    }

    public function renderColumn(string $column, int|string $postId): void
    {
        if ($column !== self::FILTER) {
            return;
        }

        $entry = $this->index->read((int) $postId);
        $gaps = $entry['gaps'] ?? [];
        [$tone, $text] = Labels::status($entry['status'] ?? null, count($gaps));
        ?>
        <span class="fluko-gpsr-column<?php echo $tone !== '' ? ' fluko-gpsr-column--' . esc_attr($tone) : ''; ?>"><?php echo esc_html($text); ?></span>
        <?php if ($gaps !== []) : ?>
            <span class="fluko-gpsr-column__gaps"><?php echo esc_html(implode(', ', array_map([Labels::class, 'gap'], $gaps))); ?></span>
        <?php endif; ?>
        <?php
    }

    public function renderFilter(string $postType): void
    {
        if ($postType !== 'product') {
            return;
        }

        $current = self::current();
        $options = [
            '' => __('All GPSR statuses', 'fluko-gpsr-for-woocommerce'),
            Status::Incomplete->value => __('GPSR: something missing', 'fluko-gpsr-for-woocommerce'),
            Status::Complete->value => __('GPSR: complete', 'fluko-gpsr-for-woocommerce'),
            Status::Excluded->value => __('GPSR: outside the regulation', 'fluko-gpsr-for-woocommerce'),
            self::UNCHECKED => __('GPSR: not checked yet', 'fluko-gpsr-for-woocommerce'),
        ];

        foreach (Gap::cases() as $gap) {
            /* translators: %s: a missing item, for example "Manufacturer". */
            $options['gap-' . $gap->value] = sprintf(__('GPSR missing: %s', 'fluko-gpsr-for-woocommerce'), Labels::gap($gap));
        }
        ?>
        <label class="screen-reader-text" for="fluko-gpsr-filter"><?php esc_html_e('Filter by GPSR status', 'fluko-gpsr-for-woocommerce'); ?></label>
        <select name="<?php echo esc_attr(self::FILTER); ?>" id="fluko-gpsr-filter">
            <?php foreach ($options as $value => $label) : ?>
                <option value="<?php echo esc_attr($value); ?>" <?php selected($current, $value); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
        <?php
        $sellers = self::sellers();

        if ($sellers === []) {
            return;
        }
        ?>
        <label class="screen-reader-text" for="fluko-gpsr-seller-filter"><?php esc_html_e('Filter by seller', 'fluko-gpsr-for-woocommerce'); ?></label>
        <select name="<?php echo esc_attr(self::SELLER); ?>" id="fluko-gpsr-seller-filter">
            <option value=""><?php esc_html_e('All sellers', 'fluko-gpsr-for-woocommerce'); ?></option>
            <?php foreach ($sellers as $id => $name) : ?>
                <option value="<?php echo esc_attr((string) $id); ?>" <?php selected(self::seller(), $id); ?>><?php echo esc_html($name); ?></option>
            <?php endforeach; ?>
        </select>
        <?php
    }

    public function applyFilter(\WP_Query $query): void
    {
        if (! is_admin() || ! $query->is_main_query() || $query->get('post_type') !== 'product') {
            return;
        }

        if (self::seller() > 0) {
            $query->set('author', self::seller());
        }

        $current = self::current();

        if ($current === '') {
            return;
        }

        $clauses = (array) $query->get('meta_query');

        if ($current === self::UNCHECKED) {
            $clauses[] = ['key' => CompletenessIndex::STATUS_META, 'compare' => 'NOT EXISTS'];
        } elseif (str_starts_with($current, 'gap-') && Gap::tryFrom(substr($current, 4)) !== null) {
            // Gap codes are listed with commas; the pattern matches a whole code only.
            $clauses[] = ['key' => CompletenessIndex::GAPS_META, 'value' => '(^|,)' . substr($current, 4) . '(,|$)', 'compare' => 'REGEXP'];
        } elseif (Status::tryFrom($current) !== null) {
            $clauses[] = ['key' => CompletenessIndex::STATUS_META, 'value' => $current];
        } else {
            return;
        }

        $query->set('meta_query', $clauses); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query -- an explicit filter chosen by the shop manager.
    }

    public function renderBulk(): void
    {
        $fields = [
            Field::Manufacturer->value => __('Manufacturer', 'fluko-gpsr-for-woocommerce'),
            // Core gives bulk edit labels a narrow column, so the short form.
            Field::ResponsiblePerson->value => __('Responsible person', 'fluko-gpsr-for-woocommerce'),
            Field::Importer->value => __('Importer', 'fluko-gpsr-for-woocommerce'),
        ];
        ?>
        <br class="clear">
        <h4 class="fluko-gpsr-bulk-title"><?php esc_html_e('Product safety', 'fluko-gpsr-for-woocommerce'); ?></h4>
        <?php foreach ($fields as $key => $label) : ?>
            <?php
            $options = $this->choices->parties(Field::from($key));
            unset($options['']);
            ?>
            <label>
                <span class="title"><?php echo esc_html($label); ?></span>
                <span class="input-text-wrap">
                    <select name="<?php echo esc_attr(self::BULK . '[' . $key . ']'); ?>">
                        <option value=""><?php esc_html_e('No change', 'fluko-gpsr-for-woocommerce'); ?></option>
                        <option value="<?php echo esc_attr(self::CLEAR); ?>"><?php esc_html_e('Remove, use the brand, category or store value', 'fluko-gpsr-for-woocommerce'); ?></option>
                        <?php foreach ($options as $value => $text) : ?>
                            <option value="<?php echo esc_attr((string) $value); ?>"><?php echo esc_html($text); ?></option>
                        <?php endforeach; ?>
                    </select>
                </span>
            </label>
            <br class="clear">
        <?php endforeach; ?>
        <?php
    }

    public function saveBulk(\WC_Product $product): void
    {
        // Core bulk edit checked the bulk-posts nonce and edit_posts before this hook.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- values are reduced to IDs below.
        $input = isset($_REQUEST[self::BULK]) && is_array($_REQUEST[self::BULK]) ? wp_unslash($_REQUEST[self::BULK]) : [];

        if (! current_user_can($this->info->capability)) {
            return;
        }

        $values = [];

        foreach ([Field::Manufacturer, Field::ResponsiblePerson, Field::Importer] as $field) {
            $value = $input[$field->value] ?? '';

            if ($value === self::CLEAR) {
                $values[$field->value] = '';
            } elseif (FieldInput::id($value) > 0) {
                $values[$field->value] = FieldInput::id($value);
            }
        }

        if ($values !== []) {
            $this->store->savePost($product->get_id(), $values);
        }
    }

    /**
     * Marketplace sellers with published products, by store name.
     *
     * @return array<int, string>
     */
    private static function sellers(): array
    {
        if (! Sellers::active()) {
            return [];
        }

        $sellers = [];

        foreach (get_users(['has_published_posts' => ['product'], 'fields' => 'ID', 'number' => 500]) as $id) {
            if (Sellers::isSeller((int) $id)) {
                $sellers[(int) $id] = Sellers::name((int) $id);
            }
        }

        asort($sellers);

        return $sellers;
    }

    private static function seller(): int
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only list filter.
        return isset($_GET[self::SELLER]) ? absint($_GET[self::SELLER]) : 0;
    }

    private static function current(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only list filter.
        return isset($_GET[self::FILTER]) ? sanitize_key(wp_unslash($_GET[self::FILTER])) : '';
    }
}
