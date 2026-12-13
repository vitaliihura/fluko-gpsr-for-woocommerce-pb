<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\Level;
use Fluko\Gpsr\Domain\Resolution;
use Fluko\Gpsr\Domain\Status;
use Fluko\Gpsr\Infrastructure\Catalog\LayerStore;
use Fluko\Gpsr\Infrastructure\Catalog\ProductSafety;
use Fluko\Gpsr\Infrastructure\Index\CompletenessIndex;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;
use Fluko\Gpsr\Kernel\PluginInfo;
use Fluko\Gpsr\Marketplace\SellerSave;

defined('ABSPATH') || exit;

/**
 * The "Product safety" tab of the product data box and the same fields on
 * each variation. Built with the WooCommerce field helpers, so the tab looks
 * like the rest of the product screen.
 */
final class ProductPanel implements Module
{
    private const TAB = 'fluko_gpsr';
    private const VARIATION = 'fluko_gpsr_variation';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly LayerStore $store,
        private readonly ProductSafety $safety,
        private readonly CompletenessIndex $index,
        private readonly Choices $choices,
        private readonly PictogramPicker $pictograms,
        private readonly SellerSave $sellers,
    ) {}

    /**
     * A marketplace seller in wp-admin picks only its own and shared
     * contacts; 0 for shop managers.
     */
    private static function seller(): int
    {
        $userId = get_current_user_id();

        return SellerSave::restricted($userId) ? $userId : 0;
    }

    public function register(): void
    {
        $this->hooks->filter('woocommerce_product_data_tabs', [$this, 'addTab']);
        $this->hooks->action('woocommerce_product_data_panels', [$this, 'renderPanel'], 10, 0);
        $this->hooks->action('woocommerce_process_product_meta', [$this, 'saveProduct']);
        $this->hooks->action('woocommerce_product_after_variable_attributes', [$this, 'renderVariation'], 10, 3);
        $this->hooks->action('woocommerce_save_product_variation', [$this, 'saveVariation'], 10, 2);
        $this->hooks->action('admin_enqueue_scripts', [$this, 'enqueue']);
    }

    public function enqueue(string $hook): void
    {
        $screen = get_current_screen();

        $productScreen = $screen !== null && $screen->post_type === 'product' && in_array($hook, ['post.php', 'post-new.php', 'edit.php'], true);
        $termScreen = $screen !== null && in_array($screen->taxonomy, [ProductSafety::CATEGORY_TAXONOMY, ProductSafety::BRAND_TAXONOMY], true);

        if ($productScreen || $termScreen) {
            AdminAssets::enqueueProduct($this->info);
        }
    }

    /**
     * @param array<string, array<string, mixed>> $tabs
     *
     * @return array<string, array<string, mixed>>
     */
    public function addTab(array $tabs): array
    {
        $tabs[self::TAB] = [
            'label' => __('Product safety', 'fluko-gpsr-for-woocommerce'),
            'target' => 'fluko_gpsr_product_data',
            'class' => [],
            'priority' => 75,
        ];

        return $tabs;
    }

    public function renderPanel(): void
    {
        global $post;

        $product = $post instanceof \WP_Post ? wc_get_product($post->ID) : null;
        $productId = $product instanceof \WC_Product ? $product->get_id() : 0;
        $inherited = $product instanceof \WC_Product ? $this->safety->inherited($product) : null;
        $own = $this->store->post($productId, Level::Product);
        ?>
        <div id="fluko_gpsr_product_data" class="panel woocommerce_options_panel hidden">
            <div class="options_group">
                <?php $this->renderStatus($productId); ?>
            </div>
            <div class="options_group">
                <?php
                foreach ([Field::Manufacturer, Field::ResponsiblePerson, Field::Importer] as $field) {
                    woocommerce_wp_select([
                        'id' => LayerStore::metaKey($field),
                        'label' => FieldCatalog::label($field),
                        'class' => 'wc-enhanced-select',
                        // The inherited choice names the contact and its source, wider than core's 50%.
                        'style' => 'width: 90%;',
                        'options' => $this->choices->parties($field, $inherited, self::seller(), (int) $own->get($field)),
                        'value' => $own->formValue($field),
                        'desc_tip' => true,
                        'description' => FieldCatalog::hint($field),
                    ]);
                }
        ?>
                <p class="form-field fluko-gpsr-directory-link">
                    <span class="description">
                        <a href="<?php echo esc_url($this->info->settingsUrl('directory')); ?>" target="_blank"><?php esc_html_e('Manage the directory', 'fluko-gpsr-for-woocommerce'); ?></a>
                    </span>
                </p>
            </div>
            <div class="options_group">
                <?php
        woocommerce_wp_text_input([
            'id' => LayerStore::metaKey(Field::Model),
            'label' => FieldCatalog::label(Field::Model),
            'value' => $own->formValue(Field::Model),
            'desc_tip' => true,
            'description' => FieldCatalog::hint(Field::Model),
        ]);

        if (! self::coreHasMpn()) {
            woocommerce_wp_text_input([
                'id' => LayerStore::metaKey(Field::Mpn),
                'label' => FieldCatalog::label(Field::Mpn),
                'value' => $own->formValue(Field::Mpn),
                'desc_tip' => true,
                'description' => FieldCatalog::hint(Field::Mpn),
            ]);
        }

        woocommerce_wp_text_input([
            'id' => LayerStore::metaKey(Field::Batch),
            'label' => FieldCatalog::label(Field::Batch),
            'value' => $own->formValue(Field::Batch),
            'desc_tip' => true,
            'description' => FieldCatalog::hint(Field::Batch),
        ]);
        ?>
            </div>
            <div class="options_group">
                <?php
        woocommerce_wp_textarea_input([
            'id' => LayerStore::metaKey(Field::Warnings),
            'label' => FieldCatalog::label(Field::Warnings),
            'value' => $own->formValue(Field::Warnings),
            'placeholder' => $inherited?->text(Field::Warnings) ?? '',
            'rows' => 5,
            'style' => 'height: auto;',
            'desc_tip' => true,
            'description' => $this->warningsHint($inherited),
        ]);
        woocommerce_wp_select([
            'id' => LayerStore::metaKey(Field::NoWarnings),
            'label' => FieldCatalog::label(Field::NoWarnings),
            'options' => Choices::flag(
                Choices::flagInherit(Field::NoWarnings, $inherited, __('Yes', 'fluko-gpsr-for-woocommerce'), __('No warnings needed', 'fluko-gpsr-for-woocommerce')),
                __('No warnings needed', 'fluko-gpsr-for-woocommerce'),
                __('Yes', 'fluko-gpsr-for-woocommerce'),
            ),
            'value' => $own->formValue(Field::NoWarnings),
            'desc_tip' => true,
            'description' => FieldCatalog::hint(Field::NoWarnings),
        ]);
        $this->renderPictograms(LayerStore::metaKey(Field::Pictograms), $own, $inherited, 'fluko-gpsr-pictogram');
        $this->renderDocuments(LayerStore::metaKey(Field::Documents), $own->get(Field::Documents));
        ?>
            </div>
            <div class="options_group fluko-gpsr-guarantee">
                <?php $this->renderGuarantee($own, $inherited); ?>
            </div>
            <div class="options_group">
                <?php
        woocommerce_wp_select([
            'id' => LayerStore::metaKey(Field::Excluded),
            'label' => FieldCatalog::label(Field::Excluded),
            'options' => Choices::flag(
                Choices::flagInherit(Field::Excluded, $inherited, __('Yes', 'fluko-gpsr-for-woocommerce'), __('No, outside GPSR', 'fluko-gpsr-for-woocommerce')),
                __('No, outside GPSR', 'fluko-gpsr-for-woocommerce'),
                __('Yes', 'fluko-gpsr-for-woocommerce'),
            ),
            'value' => $own->formValue(Field::Excluded),
            'desc_tip' => true,
            'description' => FieldCatalog::hint(Field::Excluded),
        ]);
        ?>
            </div>
        </div>
        <?php
    }

    /**
     * Durability guarantee, software updates, repair and battery: what a
     * buyer must learn before the order under Directive 2024/825 and the
     * Batteries Regulation.
     */
    private function renderGuarantee(\Fluko\Gpsr\Domain\Layer $own, ?Resolution $inherited): void
    {
        woocommerce_wp_text_input([
            'id' => LayerStore::metaKey(Field::GuaranteeYears),
            // The panel label column is narrow; the unit sits in the placeholder.
            'label' => FieldCatalog::label(Field::GuaranteeYears),
            'value' => $own->formValue(Field::GuaranteeYears),
            'placeholder' => ($inherited?->text(Field::GuaranteeYears) ?? '') !== '' ? $inherited->text(Field::GuaranteeYears) : __('years', 'fluko-gpsr-for-woocommerce'),
            'style' => 'width: 6em;',
            'desc_tip' => true,
            'description' => FieldCatalog::hint(Field::GuaranteeYears),
        ]);
        woocommerce_wp_text_input([
            'id' => LayerStore::metaKey(Field::SoftwareUpdates),
            'label' => FieldCatalog::label(Field::SoftwareUpdates),
            'value' => $own->formValue(Field::SoftwareUpdates),
            'placeholder' => $inherited?->text(Field::SoftwareUpdates) ?? '',
            'desc_tip' => true,
            'description' => FieldCatalog::hint(Field::SoftwareUpdates),
        ]);
        woocommerce_wp_select([
            'id' => LayerStore::metaKey(Field::RepairClass),
            'label' => FieldCatalog::label(Field::RepairClass),
            'options' => Choices::inheriting(Field::RepairClass, $inherited, Choices::repairClasses(), __('Not shown', 'fluko-gpsr-for-woocommerce')),
            'value' => $own->formValue(Field::RepairClass),
            'desc_tip' => true,
            'description' => FieldCatalog::hint(Field::RepairClass),
        ]);
        woocommerce_wp_textarea_input([
            'id' => LayerStore::metaKey(Field::RepairInfo),
            'label' => FieldCatalog::label(Field::RepairInfo),
            'value' => $own->formValue(Field::RepairInfo),
            'placeholder' => $inherited?->text(Field::RepairInfo) ?? '',
            'rows' => 3,
            'style' => 'height: auto;',
            'desc_tip' => true,
            'description' => FieldCatalog::hint(Field::RepairInfo),
        ]);
        woocommerce_wp_select([
            'id' => LayerStore::metaKey(Field::Battery),
            'label' => FieldCatalog::label(Field::Battery),
            'options' => Choices::inheriting(Field::Battery, $inherited, Labels::batteries(), __('Not set', 'fluko-gpsr-for-woocommerce')),
            'value' => $own->formValue(Field::Battery),
            'desc_tip' => true,
            'description' => FieldCatalog::hint(Field::Battery),
        ]);
    }

    /**
     * @param int                  $loop      Index of the variation in the form.
     * @param array<string, mixed> $data      Variation data, unused.
     * @param \WP_Post             $variation Variation post.
     */
    public function renderVariation(int $loop, array $data, \WP_Post $variation): void
    {
        $product = wc_get_product($variation->ID);

        if (! $product instanceof \WC_Product_Variation) {
            return;
        }

        $own = $this->store->post($variation->ID, Level::Variation);
        $inherited = $this->safety->inherited($product);
        $name = static fn(Field $field): string => self::VARIATION . '[' . $loop . '][' . $field->value . ']';
        $id = static fn(Field $field): string => 'fluko_gpsr_variation_' . $field->value . '_' . $loop;
        ?>
        <div class="fluko-gpsr-variation">
            <p class="form-row form-row-full fluko-gpsr-variation__title"><strong><?php esc_html_e('Product safety', 'fluko-gpsr-for-woocommerce'); ?></strong></p>
            <?php
            woocommerce_wp_select([
                'id' => $id(Field::Manufacturer),
                'name' => $name(Field::Manufacturer),
                'label' => __('Manufacturer', 'fluko-gpsr-for-woocommerce'),
                'options' => $this->choices->parties(Field::Manufacturer, $inherited, self::seller(), (int) $own->get(Field::Manufacturer)),
                'value' => $own->formValue(Field::Manufacturer),
                'wrapper_class' => 'form-row form-row-first',
            ]);
        woocommerce_wp_text_input([
            'id' => $id(Field::Model),
            'name' => $name(Field::Model),
            'label' => FieldCatalog::label(Field::Model),
            'value' => $own->formValue(Field::Model),
            'placeholder' => $inherited->text(Field::Model),
            'wrapper_class' => 'form-row form-row-last',
        ]);

        if (! self::coreHasMpn()) {
            woocommerce_wp_text_input([
                'id' => $id(Field::Mpn),
                'name' => $name(Field::Mpn),
                'label' => FieldCatalog::label(Field::Mpn),
                'value' => $own->formValue(Field::Mpn),
                'placeholder' => $inherited->text(Field::Mpn),
                'wrapper_class' => 'form-row form-row-first',
            ]);
        }

        woocommerce_wp_text_input([
            'id' => $id(Field::Batch),
            'name' => $name(Field::Batch),
            'label' => FieldCatalog::label(Field::Batch),
            'value' => $own->formValue(Field::Batch),
            'placeholder' => $inherited->text(Field::Batch),
            'wrapper_class' => 'form-row ' . (self::coreHasMpn() ? 'form-row-first' : 'form-row-last'),
        ]);
        woocommerce_wp_select([
            'id' => $id(Field::Excluded),
            'name' => $name(Field::Excluded),
            'label' => FieldCatalog::label(Field::Excluded),
            'options' => Choices::flag(
                Choices::flagInherit(Field::Excluded, $inherited, __('Yes', 'fluko-gpsr-for-woocommerce'), __('No, outside GPSR', 'fluko-gpsr-for-woocommerce')),
                __('No, outside GPSR', 'fluko-gpsr-for-woocommerce'),
                __('Yes', 'fluko-gpsr-for-woocommerce'),
            ),
            'value' => $own->formValue(Field::Excluded),
            'wrapper_class' => 'form-row ' . (self::coreHasMpn() ? 'form-row-last' : 'form-row-first'),
        ]);
        woocommerce_wp_textarea_input([
            'id' => $id(Field::Warnings),
            'name' => $name(Field::Warnings),
            'label' => FieldCatalog::label(Field::Warnings),
            'value' => $own->formValue(Field::Warnings),
            'placeholder' => $inherited->text(Field::Warnings),
            'rows' => 3,
            'wrapper_class' => 'form-row form-row-full',
            'description' => __('Leave empty to use the text of the product.', 'fluko-gpsr-for-woocommerce'),
        ]);
        woocommerce_wp_text_input([
            'id' => $id(Field::GuaranteeYears),
            'name' => $name(Field::GuaranteeYears),
            'label' => __('Producer durability guarantee, years', 'fluko-gpsr-for-woocommerce'),
            'value' => $own->formValue(Field::GuaranteeYears),
            'placeholder' => $inherited->text(Field::GuaranteeYears),
            'wrapper_class' => 'form-row form-row-first',
        ]);
        woocommerce_wp_text_input([
            'id' => $id(Field::SoftwareUpdates),
            'name' => $name(Field::SoftwareUpdates),
            'label' => FieldCatalog::label(Field::SoftwareUpdates),
            'value' => $own->formValue(Field::SoftwareUpdates),
            'placeholder' => $inherited->text(Field::SoftwareUpdates),
            'wrapper_class' => 'form-row form-row-last',
        ]);
        woocommerce_wp_select([
            'id' => $id(Field::RepairClass),
            'name' => $name(Field::RepairClass),
            'label' => FieldCatalog::label(Field::RepairClass),
            'options' => Choices::inheriting(Field::RepairClass, $inherited, Choices::repairClasses(), __('Not shown', 'fluko-gpsr-for-woocommerce')),
            'value' => $own->formValue(Field::RepairClass),
            'wrapper_class' => 'form-row form-row-first',
        ]);
        woocommerce_wp_select([
            'id' => $id(Field::Battery),
            'name' => $name(Field::Battery),
            'label' => FieldCatalog::label(Field::Battery),
            'options' => Choices::inheriting(Field::Battery, $inherited, Labels::batteries(), __('Not set', 'fluko-gpsr-for-woocommerce')),
            'value' => $own->formValue(Field::Battery),
            'wrapper_class' => 'form-row form-row-last',
        ]);
        $this->renderPictograms($name(Field::Pictograms), $own, $inherited, 'fluko-gpsr-pictogram-' . $loop, 'form-row form-row-full');
        $this->renderDocuments($name(Field::Documents), $own->get(Field::Documents), 'form-row form-row-full');
        ?>
        </div>
        <?php
    }

    public function saveProduct(int|string $postId): void
    {
        // WooCommerce checked the nonce and the capability before this hook.
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $read = static fn(Field $field): mixed => isset($_POST[LayerStore::metaKey($field)]) ? wp_unslash($_POST[LayerStore::metaKey($field)]) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field in values().
        // phpcs:enable

        $this->store->savePost((int) $postId, $this->sellers->limit($this->values($read), get_current_user_id(), $this->store->post((int) $postId, Level::Product)));
    }

    public function saveVariation(int|string $variationId, int|string $loop): void
    {
        // WooCommerce checked the save-variations nonce before this hook.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field in values().
        $submitted = isset($_POST[self::VARIATION][$loop]) && is_array($_POST[self::VARIATION][$loop]) ? wp_unslash($_POST[self::VARIATION][$loop]) : null;

        if ($submitted === null) {
            return;
        }

        $values = $this->values(static fn(Field $field): mixed => $submitted[$field->value] ?? '', Level::Variation);

        $this->store->savePost((int) $variationId, $this->sellers->limit($values, get_current_user_id(), $this->store->post((int) $variationId, Level::Variation)));
    }

    /**
     * @param callable(Field): mixed $read
     *
     * @return array<string, int|string>
     */
    private function values(callable $read, \Fluko\Gpsr\Domain\Level $level = Level::Product): array
    {
        return FieldCatalog::values(FieldCatalog::fields($level), $read);
    }

    private function renderStatus(int $productId): void
    {
        $entry = $productId > 0 ? $this->index->read($productId) : null;
        [$tone, $text] = Labels::status($entry['status'] ?? null, count($entry['gaps'] ?? []));
        ?>
        <div class="fluko-gpsr-status fluko-gpsr-status--<?php echo esc_attr($tone !== '' ? $tone : 'none'); ?>">
            <p class="fluko-gpsr-status__line"><strong><?php esc_html_e('GPSR check', 'fluko-gpsr-for-woocommerce'); ?>:</strong> <?php echo esc_html($text); ?></p>
            <?php if (($entry['status'] ?? null) === Status::Incomplete) : ?>
                <ul class="fluko-gpsr-status__gaps">
                    <?php foreach ($entry['gaps'] as $gap) : ?>
                        <li><?php echo esc_html(Labels::gap($gap)); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php elseif ($entry === null) : ?>
                <p class="fluko-gpsr-status__note"><?php esc_html_e('Save the product to check it.', 'fluko-gpsr-for-woocommerce'); ?></p>
            <?php endif; ?>
            <p class="fluko-gpsr-status__note"><?php esc_html_e('Fields left empty take the value of the brand, the category or the store defaults. The check helps find missing data and is not legal advice.', 'fluko-gpsr-for-woocommerce'); ?></p>
        </div>
        <?php
    }

    private function renderPictograms(string $name, \Fluko\Gpsr\Domain\Layer $own, ?Resolution $inherited, string $idPrefix, string $wrapper = 'form-field'): void
    {
        $tag = $wrapper === 'form-field' ? 'fieldset' : 'div';
        $caption = $wrapper === 'form-field' ? 'legend' : 'label';
        $from = $inherited?->ids(Field::Pictograms) ?? [];
        ?>
        <<?php echo tag_escape($tag); ?> class="<?php echo esc_attr($wrapper); ?> fluko-gpsr-pictograms-field">
            <<?php echo tag_escape($caption); ?>><?php echo esc_html(FieldCatalog::label(Field::Pictograms)); ?></<?php echo tag_escape($caption); ?>>
            <?php $this->pictograms->render($name, PictogramPicker::numbers($own->get(Field::Pictograms)), $idPrefix, false, $from); ?>
            <span class="description">
                <?php
                echo esc_html(
                    $from !== []
                        /* translators: %s: pictograms taken when none is ticked, for example "GHS02 Flammable". */
                        ? sprintf(__('With nothing ticked, inherited: %s.', 'fluko-gpsr-for-woocommerce'), PictogramPicker::summary($from))
                        : FieldCatalog::hint(Field::Pictograms),
                );
        ?>
            </span>
        </<?php echo tag_escape($tag); ?>>
        <?php
    }

    /**
     * @param int|string|bool|list<int>|null $value
     */
    private function renderDocuments(string $name, int|string|bool|array|null $value, string $wrapper = 'form-field'): void
    {
        $ids = is_array($value) ? $value : [];
        ?>
        <?php
        // Core pads fieldset.form-field and floats its legend into the label column;
        // a variation row lays out a plain block with a label on top.
        $tag = $wrapper === 'form-field' ? 'fieldset' : 'div';
        $caption = $wrapper === 'form-field' ? 'legend' : 'label';
        ?>
        <<?php echo tag_escape($tag); ?> class="<?php echo esc_attr($wrapper); ?> fluko-gpsr-documents" data-fluko-gpsr-documents>
            <<?php echo tag_escape($caption); ?>><?php echo esc_html(FieldCatalog::label(Field::Documents)); ?></<?php echo tag_escape($caption); ?>>
            <input type="hidden" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr(implode(',', $ids)); ?>" data-fluko-gpsr-documents-value>
            <ul class="fluko-gpsr-documents__list" data-fluko-gpsr-documents-list>
                <?php foreach ($ids as $id) : ?>
                    <?php $file = get_post($id); ?>
                    <?php if ($file instanceof \WP_Post) : ?>
                        <li data-id="<?php echo esc_attr((string) $id); ?>">
                            <a href="<?php echo esc_url((string) wp_get_attachment_url($id)); ?>" target="_blank"><?php echo esc_html($file->post_title !== '' ? $file->post_title : basename((string) get_attached_file($id))); ?></a>
                            <button type="button" class="button-link fluko-gpsr-documents__remove" data-fluko-gpsr-documents-remove><?php esc_html_e('Remove', 'fluko-gpsr-for-woocommerce'); ?></button>
                        </li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ul>
            <button type="button" class="button" data-fluko-gpsr-documents-add><?php esc_html_e('Add documents', 'fluko-gpsr-for-woocommerce'); ?></button>
            <span class="description"><?php echo esc_html(FieldCatalog::hint(Field::Documents)); ?></span>
        </<?php echo tag_escape($tag); ?>>
        <?php
    }

    private function warningsHint(?Resolution $inherited): string
    {
        $source = $inherited?->source(Field::Warnings);

        if ($source !== null && $inherited?->text(Field::Warnings) !== '') {
            /* translators: %s: where the text comes from, for example "category Toys". */
            return sprintf(__('In the language of the country where the product is sold. Leave empty to use the text of %s, shown in grey.', 'fluko-gpsr-for-woocommerce'), Labels::source($source));
        }

        return FieldCatalog::hint(Field::Warnings);
    }

    /**
     * WooCommerce 11.4 brings a core MPN field; the plugin then uses it and
     * hides its own.
     */
    public static function coreHasMpn(): bool
    {
        return method_exists(\WC_Product::class, 'get_mpn');
    }
}
