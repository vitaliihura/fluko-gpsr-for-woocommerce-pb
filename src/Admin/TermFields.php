<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\Level;
use Fluko\Gpsr\Infrastructure\Catalog\LayerStore;
use Fluko\Gpsr\Infrastructure\Catalog\ProductSafety;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;
use Fluko\Gpsr\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Product safety fields on the add and edit screens of product categories
 * and brands. Every product of the term inherits them unless the product or
 * a more specific term sets its own value. Core markup only.
 */
final class TermFields implements Module
{
    private const NONCE = 'fluko_gpsr_term';
    private const INPUT = 'fluko_gpsr_term';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly LayerStore $store,
        private readonly Choices $choices,
        private readonly PictogramPicker $pictograms,
    ) {}

    public function register(): void
    {
        foreach ([ProductSafety::CATEGORY_TAXONOMY, ProductSafety::BRAND_TAXONOMY] as $taxonomy) {
            // After the thumbnail and display fields WooCommerce adds at the default priority.
            $this->hooks->action($taxonomy . '_add_form_fields', [$this, 'renderAdd'], 20);
            $this->hooks->action($taxonomy . '_edit_form_fields', [$this, 'renderEdit'], 20, 2);
            $this->hooks->action('created_' . $taxonomy, [$this, 'save']);
            $this->hooks->action('edited_' . $taxonomy, [$this, 'save']);
        }
    }

    public function renderAdd(string $taxonomy): void
    {
        ?>
        <div class="form-field fluko-gpsr-term-title">
            <h3><?php esc_html_e('Product safety (GPSR)', 'fluko-gpsr-for-woocommerce'); ?></h3>
            <p class="description"><?php echo esc_html($this->intro($taxonomy)); ?></p>
            <?php wp_nonce_field(self::NONCE, self::NONCE . '_nonce'); ?>
        </div>
        <?php
        foreach ($this->fields($taxonomy) as $key => [$label, $options, $hint]) {
            $id = 'fluko-gpsr-term-' . str_replace('_', '-', $key);
            ?>
            <div class="form-field">
                <label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
                <?php $this->control($key, $id, $options, ''); ?>
                <?php if ($hint !== '') : ?>
                    <p class="description"><?php echo esc_html($hint); ?></p>
                <?php endif; ?>
            </div>
            <?php
        }
    }

    public function renderEdit(\WP_Term $term, string $taxonomy): void
    {
        $layer = $this->store->term($term->term_id, $taxonomy === ProductSafety::BRAND_TAXONOMY ? Level::Brand : Level::Category);
        ?>
        <tr class="form-field fluko-gpsr-term-title">
            <th scope="row" colspan="2">
                <h2><?php esc_html_e('Product safety (GPSR)', 'fluko-gpsr-for-woocommerce'); ?></h2>
                <p class="description"><?php echo esc_html($this->intro($taxonomy)); ?></p>
                <?php wp_nonce_field(self::NONCE, self::NONCE . '_nonce'); ?>
            </th>
        </tr>
        <?php
        foreach ($this->fields($taxonomy) as $key => [$label, $options, $hint]) {
            $id = 'fluko-gpsr-term-' . str_replace('_', '-', $key);
            $value = $layer->formValue(Field::from($key));
            ?>
            <tr class="form-field">
                <th scope="row"><label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label></th>
                <td>
                    <?php $this->control($key, $id, $options, $value); ?>
                    <?php if ($hint !== '') : ?>
                        <p class="description"><?php echo esc_html($hint); ?></p>
                    <?php endif; ?>
                </td>
            </tr>
            <?php
        }
    }

    public function save(int|string $termId): void
    {
        $nonce = isset($_POST[self::NONCE . '_nonce']) ? sanitize_text_field(wp_unslash($_POST[self::NONCE . '_nonce'])) : '';

        // Terms created by imports or code carry no form: nothing to save.
        if ($nonce === '' || ! isset($_POST[self::INPUT]) || ! is_array($_POST[self::INPUT])) {
            return;
        }

        if (wp_verify_nonce($nonce, self::NONCE) === false || ! current_user_can($this->info->capability)) {
            return;
        }

        $input = wp_unslash($_POST[self::INPUT]); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field below.

        $this->store->saveTerm((int) $termId, [
            Field::Manufacturer->value => FieldInput::id($input[Field::Manufacturer->value] ?? 0),
            Field::ResponsiblePerson->value => FieldInput::id($input[Field::ResponsiblePerson->value] ?? 0),
            Field::Importer->value => FieldInput::id($input[Field::Importer->value] ?? 0),
            Field::Warnings->value => FieldInput::warnings($input[Field::Warnings->value] ?? ''),
            Field::Pictograms->value => FieldInput::pictograms($input[Field::Pictograms->value] ?? ''),
            Field::NoWarnings->value => FieldInput::flag($input[Field::NoWarnings->value] ?? ''),
            Field::Excluded->value => FieldInput::flag($input[Field::Excluded->value] ?? ''),
            Field::GuaranteeYears->value => FieldInput::text($input[Field::GuaranteeYears->value] ?? ''),
            Field::SoftwareUpdates->value => FieldInput::text($input[Field::SoftwareUpdates->value] ?? ''),
            Field::RepairInfo->value => FieldInput::warnings($input[Field::RepairInfo->value] ?? ''),
            Field::Battery->value => FieldInput::text($input[Field::Battery->value] ?? ''),
        ]);
    }

    /**
     * @return array<string, array{0: string, 1: array<int|string, string>|false|null, 2: string}> Label, select options, false for a text input or null for a textarea, hint.
     */
    private function fields(string $taxonomy): array
    {
        // A brand falls back to the product category, a category to its parent.
        $notSet = $taxonomy === ProductSafety::BRAND_TAXONOMY
            ? __('Use the category or store value', 'fluko-gpsr-for-woocommerce')
            : __('Use the parent or store value', 'fluko-gpsr-for-woocommerce');
        $parties = function (Field $field) use ($notSet): array {
            $options = $this->choices->parties($field);
            $options[''] = $notSet;

            return $options;
        };

        return [
            Field::Manufacturer->value => [__('Manufacturer', 'fluko-gpsr-for-woocommerce'), $parties(Field::Manufacturer), ''],
            Field::ResponsiblePerson->value => [__('EU responsible person', 'fluko-gpsr-for-woocommerce'), $parties(Field::ResponsiblePerson), __('Needed when the manufacturer is outside the EU.', 'fluko-gpsr-for-woocommerce')],
            Field::Importer->value => [__('Importer', 'fluko-gpsr-for-woocommerce'), $parties(Field::Importer), ''],
            Field::Warnings->value => [__('Warnings and safety information', 'fluko-gpsr-for-woocommerce'), null, __('Shown on every product of this group that has no text of its own.', 'fluko-gpsr-for-woocommerce')],
            Field::Pictograms->value => [__('Hazard pictograms', 'fluko-gpsr-for-woocommerce'), [], __('GHS pictograms for chemical products of this group, shown next to the warnings.', 'fluko-gpsr-for-woocommerce')],
            Field::NoWarnings->value => [__('Warnings needed', 'fluko-gpsr-for-woocommerce'), Choices::flag($notSet, __('No warnings needed', 'fluko-gpsr-for-woocommerce'), __('Yes', 'fluko-gpsr-for-woocommerce')), ''],
            Field::Excluded->value => [__('GPSR applies', 'fluko-gpsr-for-woocommerce'), Choices::flag($notSet, __('No, outside GPSR', 'fluko-gpsr-for-woocommerce'), __('Yes', 'fluko-gpsr-for-woocommerce')), __('For groups the regulation does not cover, such as food or medicines.', 'fluko-gpsr-for-woocommerce')],
            Field::GuaranteeYears->value => [__('Producer durability guarantee, years', 'fluko-gpsr-for-woocommerce'), false, __('Only when the producer guarantees its products for more than two years at no extra cost. Whole or half years, for example 3 or 2.5.', 'fluko-gpsr-for-woocommerce')],
            Field::SoftwareUpdates->value => [__('Software updates', 'fluko-gpsr-for-woocommerce'), false, __('For goods with software: for how long the producer provides updates.', 'fluko-gpsr-for-woocommerce')],
            Field::RepairInfo->value => [__('Spare parts and repair', 'fluko-gpsr-for-woocommerce'), null, __('Spare parts and their estimated price, how to order them, repair instructions and limits.', 'fluko-gpsr-for-woocommerce')],
            Field::Battery->value => [__('Battery', 'fluko-gpsr-for-woocommerce'), ['' => $notSet] + Labels::batteries(), ''],
        ];
    }

    /**
     * @param array<int|string, string>|false|null $options
     */
    private function control(string $key, string $id, array|false|null $options, string $value): void
    {
        $name = self::INPUT . '[' . $key . ']';

        if ($key === Field::Pictograms->value) {
            $this->pictograms->render($name, PictogramPicker::numbers(Field::Pictograms->normalize($value)), $id);

            return;
        }

        if ($options === null) {
            printf('<textarea id="%s" name="%s" rows="4">%s</textarea>', esc_attr($id), esc_attr($name), esc_textarea($value));

            return;
        }

        if ($options === false) {
            printf('<input type="text" id="%s" name="%s" value="%s" style="width: 100%%; max-width: 25em;">', esc_attr($id), esc_attr($name), esc_attr($value));

            return;
        }

        // One width for all selects; core sizes them by their longest option.
        printf('<select id="%s" name="%s" style="width: 100%%; max-width: 25em;">', esc_attr($id), esc_attr($name));

        foreach ($options as $option => $label) {
            printf('<option value="%s" %s>%s</option>', esc_attr((string) $option), selected($value, (string) $option, false), esc_html($label));
        }

        echo '</select>';
    }

    private function intro(string $taxonomy): string
    {
        return $taxonomy === ProductSafety::BRAND_TAXONOMY
            ? __('Products of this brand use these values unless they set their own. A brand set here wins over the category.', 'fluko-gpsr-for-woocommerce')
            : __('Products in this category and its subcategories use these values unless the product or its brand sets its own.', 'fluko-gpsr-for-woocommerce');
    }
}
