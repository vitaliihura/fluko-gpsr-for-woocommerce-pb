<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Marketplace;

use Fluko\Gpsr\Admin\Choices;
use Fluko\Gpsr\Admin\FieldCatalog;
use Fluko\Gpsr\Admin\Labels;
use Fluko\Gpsr\Admin\PictogramPicker;
use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\Layer;
use Fluko\Gpsr\Domain\Resolution;
use Fluko\Gpsr\Domain\Status;
use Fluko\Gpsr\Infrastructure\Index\CompletenessIndex;
use Fluko\Gpsr\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * The safety fields as plain HTML for the marketplace dashboards. Dokan,
 * WCFM and WC Vendors style the inputs with their own themes, so the form
 * uses no admin helpers. Values arrive under one array name.
 */
final class SellerForm
{
    public const NAME = 'fluko_gpsr_seller';
    public const NONCE = 'fluko_gpsr_seller_nonce';
    public const PRODUCT_ACTION = 'fluko_gpsr_seller_product';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Choices $choices,
        private readonly PictogramPicker $pictograms,
        private readonly CompletenessIndex $index,
    ) {}

    /** Classes of the secondary buttons of the dashboard the form is in. */
    private string $button = 'button';

    public function useButton(string $classes): void
    {
        $this->button = $classes;
    }

    /**
     * @param list<Field> $fields
     */
    public function render(array $fields, Layer $own, ?Resolution $inherited, int $userId, string $idPrefix = 'fluko-gpsr-seller'): void
    {
        $seller = SellerSave::restricted($userId) ? $userId : 0;
        ?>
        <div class="fluko-gpsr-seller">
            <?php foreach ($fields as $field) : ?>
                <?php $this->renderField($field, $own, $inherited, $seller, $idPrefix); ?>
            <?php endforeach; ?>
        </div>
        <?php
    }

    /**
     * The nonce of the product fields. The dashboards check their own nonce
     * for the whole form; this one ties the safety values to it.
     */
    public static function nonce(): void
    {
        wp_nonce_field(self::PRODUCT_ACTION, self::NONCE, false);
    }

    /**
     * The safety values of a product form, or null when the form did not
     * carry them or the nonce does not match.
     *
     * @param array<array-key, mixed> $source $_POST or the parsed form of WCFM.
     *
     * @return array<array-key, mixed>|null
     */
    public static function submitted(array $source): ?array
    {
        $nonce = isset($source[self::NONCE]) && is_string($source[self::NONCE]) ? sanitize_text_field(wp_unslash($source[self::NONCE])) : '';

        if ($nonce === '' || wp_verify_nonce($nonce, self::PRODUCT_ACTION) === false) {
            return null;
        }

        $raw = $source[self::NAME] ?? [];

        // Values are sanitised per field by FieldCatalog::clean().
        return is_array($raw) ? wp_unslash($raw) : [];
    }

    public function renderStatus(int $productId): void
    {
        $entry = $productId > 0 ? $this->index->read($productId) : null;
        [$tone, $text] = Labels::status($entry['status'] ?? null, count($entry['gaps'] ?? []));
        ?>
        <div class="fluko-gpsr-seller__status fluko-gpsr-seller__status--<?php echo esc_attr($tone !== '' ? $tone : 'none'); ?>">
            <strong><?php esc_html_e('GPSR check', 'fluko-gpsr-for-woocommerce'); ?>:</strong> <?php echo esc_html($text); ?>
            <?php if (($entry['status'] ?? null) === Status::Incomplete) : ?>
                <ul>
                    <?php foreach ($entry['gaps'] as $gap) : ?>
                        <li><?php echo esc_html(Labels::gap($gap)); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <p class="fluko-gpsr-seller__hint"><?php esc_html_e('Fields left empty take the value of your store defaults, the brand, the category or the shop. The check helps find missing data and is not legal advice.', 'fluko-gpsr-for-woocommerce'); ?></p>
        <?php
    }

    public function enqueue(): void
    {
        $path = $this->info->dir() . 'assets/dist/seller.asset.php';
        $asset = is_readable($path) ? require $path : ['dependencies' => [], 'version' => $this->info->version];

        wp_enqueue_media();

        if (is_readable($this->info->dir() . 'assets/dist/seller.css')) {
            wp_enqueue_style('fluko-gpsr-seller', $this->info->url() . 'assets/dist/seller.css', [], $asset['version']);
        }

        wp_enqueue_script('fluko-gpsr-seller', $this->info->url() . 'assets/dist/seller.js', $asset['dependencies'], $asset['version'], ['in_footer' => true]);
        wp_localize_script('fluko-gpsr-seller', 'flukoGpsrSeller', [
            'title' => __('Safety documents', 'fluko-gpsr-for-woocommerce'),
            'button' => __('Use these files', 'fluko-gpsr-for-woocommerce'),
            'remove' => __('Remove', 'fluko-gpsr-for-woocommerce'),
        ]);
    }

    private function renderField(Field $field, Layer $own, ?Resolution $inherited, int $seller, string $idPrefix): void
    {
        $id = $idPrefix . '-' . str_replace('_', '-', $field->value);
        $name = self::NAME . '[' . $field->value . ']';
        $hint = $field === Field::Warnings && ($inherited?->text($field) ?? '') !== ''
            /* translators: %s: where the text comes from, for example "category Toys". */
            ? sprintf(__('In the language of the country where the product is sold. Leave empty to use the text of %s, shown in grey.', 'fluko-gpsr-for-woocommerce'), Labels::source($inherited->source($field)))
            : FieldCatalog::hint($field);
        $kind = FieldCatalog::kind($field);
        $group = in_array($kind, [FieldCatalog::PICTOGRAMS, FieldCatalog::DOCUMENTS], true);
        $tag = $group ? 'fieldset' : 'div';
        ?>
        <<?php echo tag_escape($tag); ?> class="fluko-gpsr-seller__field<?php echo $kind === FieldCatalog::DOCUMENTS ? ' fluko-gpsr-documents' : ''; ?>" <?php echo $kind === FieldCatalog::DOCUMENTS ? 'data-fluko-gpsr-documents' : ''; ?>>
            <?php if ($group) : ?>
                <legend><?php echo esc_html(FieldCatalog::label($field)); ?></legend>
            <?php else : ?>
                <label for="<?php echo esc_attr($id); ?>"><?php echo esc_html(FieldCatalog::label($field)); ?></label>
            <?php endif; ?>
            <?php
            switch ($kind) {
                case FieldCatalog::PARTY:
                case FieldCatalog::FLAG:
                case FieldCatalog::SELECT:
                    $this->select($id, $name, $this->options($field, $own, $inherited, $seller), $own->formValue($field));
                    break;
                case FieldCatalog::TEXTAREA:
                    $this->textarea($id, $name, $own->formValue($field), $inherited?->text($field) ?? '');
                    break;
                case FieldCatalog::PICTOGRAMS:
                    $this->pictograms->render($name, PictogramPicker::numbers($own->get($field)), $id, false, $inherited?->ids($field) ?? [], true);
                    break;
                case FieldCatalog::DOCUMENTS:
                    $this->documents($name, $own->get($field));
                    break;
                default:
                    $this->text($id, $name, $own->formValue($field), $inherited?->text($field) ?? '');
            }
        ?>
            <p class="fluko-gpsr-seller__hint"><?php echo esc_html($hint); ?></p>
        </<?php echo tag_escape($tag); ?>>
        <?php
    }

    /**
     * Choices of a select field, the inheriting entry first.
     *
     * @param int $seller Limit contacts to those of the seller, 0 for all.
     *
     * @return array<int|string, string>
     */
    public function options(Field $field, Layer $own, ?Resolution $inherited, int $seller): array
    {
        return match (FieldCatalog::kind($field)) {
            FieldCatalog::PARTY => $this->choices->parties($field, $inherited, $seller, (int) $own->get($field)),
            FieldCatalog::FLAG => $this->flagOptions($field, $inherited),
            default => Choices::inheriting($field, $inherited, FieldCatalog::options($field), FieldCatalog::notSet($field)),
        };
    }

    /**
     * @return array<string, string>
     */
    private function flagOptions(Field $field, ?Resolution $inherited): array
    {
        [$whenFalse, $whenTrue] = FieldCatalog::flagLabels($field);

        return Choices::flag(Choices::flagInherit($field, $inherited, $whenFalse, $whenTrue), $whenTrue, $whenFalse);
    }

    /**
     * @param array<int|string, string> $options
     */
    private function select(string $id, string $name, array $options, string $value): void
    {
        ?>
        <select id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>">
            <?php foreach ($options as $key => $label) : ?>
                <option value="<?php echo esc_attr((string) $key); ?>" <?php selected($value, (string) $key); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select>
        <?php
    }

    private function text(string $id, string $name, string $value, string $placeholder): void
    {
        ?>
        <input type="text" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr($value); ?>" placeholder="<?php echo esc_attr($placeholder); ?>">
        <?php
    }

    private function textarea(string $id, string $name, string $value, string $placeholder): void
    {
        ?>
        <textarea id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>" rows="5" placeholder="<?php echo esc_attr(wp_strip_all_tags($placeholder)); ?>"><?php echo esc_textarea($value); ?></textarea>
        <?php
    }

    /**
     * @param int|string|bool|list<int>|null $value
     */
    private function documents(string $name, int|string|bool|array|null $value): void
    {
        $ids = is_array($value) ? $value : [];
        ?>
        <input type="hidden" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr(implode(',', $ids)); ?>" data-fluko-gpsr-documents-value>
        <ul class="fluko-gpsr-documents__list" data-fluko-gpsr-documents-list>
            <?php foreach ($ids as $id) : ?>
                <?php $file = get_post($id); ?>
                <?php if ($file instanceof \WP_Post) : ?>
                    <li data-id="<?php echo esc_attr((string) $id); ?>">
                        <a href="<?php echo esc_url((string) wp_get_attachment_url($id)); ?>" target="_blank"><?php echo esc_html($file->post_title !== '' ? $file->post_title : basename((string) get_attached_file($id))); ?></a>
                        <button type="button" class="fluko-gpsr-documents__remove" data-fluko-gpsr-documents-remove><?php esc_html_e('Remove', 'fluko-gpsr-for-woocommerce'); ?></button>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
        <div><button type="button" class="<?php echo esc_attr($this->button); ?>" data-fluko-gpsr-documents-add><?php esc_html_e('Add documents', 'fluko-gpsr-for-woocommerce'); ?></button></div>
        <?php
    }
}
