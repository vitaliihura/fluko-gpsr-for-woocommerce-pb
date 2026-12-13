<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\Level;

defined('ABSPATH') || exit;

/**
 * One description of every product safety field: its kind, label, hint and
 * choices, and how a submitted value is cleaned. The product tab in the
 * admin, the seller form in the marketplace dashboards and the schema of
 * the new Dokan editor are all built from it.
 */
final class FieldCatalog
{
    public const PARTY = 'party';
    public const TEXT = 'text';
    public const TEXTAREA = 'textarea';
    public const FLAG = 'flag';
    public const SELECT = 'select';
    public const PICTOGRAMS = 'pictograms';
    public const DOCUMENTS = 'documents';

    /**
     * The fields a form at the level offers, in the order of the product tab.
     *
     * @return list<Field>
     */
    public static function fields(Level $level): array
    {
        $all = [
            Field::Manufacturer, Field::ResponsiblePerson, Field::Importer,
            Field::Model, Field::Mpn, Field::Batch,
            Field::Warnings, Field::NoWarnings, Field::Pictograms, Field::Documents,
            Field::GuaranteeYears, Field::SoftwareUpdates, Field::RepairClass, Field::RepairInfo, Field::Battery,
            Field::Excluded,
        ];

        // Directory contacts other than the manufacturer, the flag of no
        // warnings and repair texts come from the product on variations.
        $variation = array_filter($all, static fn(Field $field): bool => ! in_array($field, [Field::ResponsiblePerson, Field::Importer, Field::NoWarnings, Field::RepairInfo], true));

        // Product-only fields have no meaning as defaults of many products.
        return array_values(array_filter(
            $level === Level::Variation ? $variation : $all,
            static fn(Field $field): bool => $field->inheritsFrom($level) && ! ($field === Field::Mpn && ProductPanel::coreHasMpn()),
        ));
    }

    public static function kind(Field $field): string
    {
        return match ($field) {
            Field::Manufacturer, Field::ResponsiblePerson, Field::Importer => self::PARTY,
            Field::Warnings, Field::RepairInfo => self::TEXTAREA,
            Field::NoWarnings, Field::Excluded => self::FLAG,
            Field::RepairClass, Field::Battery => self::SELECT,
            Field::Pictograms => self::PICTOGRAMS,
            Field::Documents => self::DOCUMENTS,
            default => self::TEXT,
        };
    }

    public static function label(Field $field): string
    {
        return match ($field) {
            Field::Manufacturer, Field::ResponsiblePerson, Field::Importer => Labels::role(Choices::roleOf($field)),
            Field::Model => __('Type or model', 'fluko-gpsr-for-woocommerce'),
            Field::Mpn => __('MPN', 'fluko-gpsr-for-woocommerce'),
            Field::Batch => __('Batch in stock', 'fluko-gpsr-for-woocommerce'),
            Field::Warnings => __('Warnings and safety information', 'fluko-gpsr-for-woocommerce'),
            Field::NoWarnings => __('Warnings needed', 'fluko-gpsr-for-woocommerce'),
            Field::Pictograms => __('Hazard pictograms', 'fluko-gpsr-for-woocommerce'),
            Field::Documents => __('Safety documents', 'fluko-gpsr-for-woocommerce'),
            Field::GuaranteeYears => __('Durability guarantee', 'fluko-gpsr-for-woocommerce'),
            Field::SoftwareUpdates => __('Software updates', 'fluko-gpsr-for-woocommerce'),
            Field::RepairClass => __('Repairability class', 'fluko-gpsr-for-woocommerce'),
            Field::RepairInfo => __('Spare parts and repair', 'fluko-gpsr-for-woocommerce'),
            Field::Battery => __('Battery', 'fluko-gpsr-for-woocommerce'),
            Field::Excluded => __('GPSR applies', 'fluko-gpsr-for-woocommerce'),
        };
    }

    public static function hint(Field $field): string
    {
        return match ($field) {
            Field::Manufacturer => __('Name and addresses come from the directory.', 'fluko-gpsr-for-woocommerce'),
            Field::ResponsiblePerson => __('Needed when the manufacturer is outside the EU. An importer covers it.', 'fluko-gpsr-for-woocommerce'),
            Field::Importer => __('The company that brings the product into the EU.', 'fluko-gpsr-for-woocommerce'),
            Field::Model => __('The type, model name or number that identifies the product, as printed on it or its packaging.', 'fluko-gpsr-for-woocommerce'),
            Field::Mpn => __('Manufacturer part number. The GTIN, EAN or ISBN goes into the field on the Inventory tab.', 'fluko-gpsr-for-woocommerce'),
            Field::Batch => __('The batch or serial number of the units you ship now. Each order line keeps the batch it was sold with and can be corrected in the order; a recall then reaches the buyers of one batch only.', 'fluko-gpsr-for-woocommerce'),
            Field::Warnings => __('In the language of the country where the product is sold. Leave empty to use the text of the brand, the category or the store.', 'fluko-gpsr-for-woocommerce'),
            Field::NoWarnings => __('Choose "No warnings needed" for goods that can be used safely without any warning.', 'fluko-gpsr-for-woocommerce'),
            Field::Pictograms => __('GHS pictograms for chemical products, shown next to the warnings. Leave empty for goods without such hazards.', 'fluko-gpsr-for-woocommerce'),
            Field::Documents => __('Instructions, declarations of conformity, safety data sheets. Shown as links under the warnings.', 'fluko-gpsr-for-woocommerce'),
            Field::GuaranteeYears => __('Only when the producer guarantees the whole product for more than two years at no extra cost. Whole or half years, for example 3 or 2.5. The EU durability label then shows next to the product and in the cart.', 'fluko-gpsr-for-woocommerce'),
            Field::SoftwareUpdates => __('For goods with software: for how long the producer provides updates, for example "5 years from purchase" or "until 31.12.2031".', 'fluko-gpsr-for-woocommerce'),
            Field::RepairClass => __('From the EU energy label of smartphones and tablets. Leave empty for other goods.', 'fluko-gpsr-for-woocommerce'),
            Field::RepairInfo => __('When the producer provides it: whether spare parts are available and their estimated price, how to order them, repair instructions and repair limits.', 'fluko-gpsr-for-woocommerce'),
            Field::Battery => __('Products with a battery show how to return waste batteries free of charge. The text is set in the plugin settings.', 'fluko-gpsr-for-woocommerce'),
            Field::Excluded => __('Food, medicines, live plants and animals, antiques and some other goods are outside the regulation (Article 2). Products sold only to businesses can be marked here too.', 'fluko-gpsr-for-woocommerce'),
        };
    }

    /**
     * Labels of a flag: the stored "no" first, then "yes".
     *
     * @return array{0: string, 1: string}
     */
    public static function flagLabels(Field $field): array
    {
        return match ($field) {
            Field::NoWarnings => [__('Yes', 'fluko-gpsr-for-woocommerce'), __('No warnings needed', 'fluko-gpsr-for-woocommerce')],
            default => [__('Yes', 'fluko-gpsr-for-woocommerce'), __('No, outside GPSR', 'fluko-gpsr-for-woocommerce')],
        };
    }

    /**
     * Choices of a select field, without the inheriting first entry.
     *
     * @return array<string, string>
     */
    public static function options(Field $field): array
    {
        return match ($field) {
            Field::RepairClass => Choices::repairClasses(),
            Field::Battery => Labels::batteries(),
            default => [],
        };
    }

    /**
     * What an empty select shows when nothing is inherited.
     */
    public static function notSet(Field $field): string
    {
        return $field === Field::RepairClass ? __('Not shown', 'fluko-gpsr-for-woocommerce') : __('Not set', 'fluko-gpsr-for-woocommerce');
    }

    public static function clean(Field $field, mixed $value): int|string
    {
        return match ($field) {
            Field::Manufacturer, Field::ResponsiblePerson, Field::Importer => FieldInput::id($value),
            Field::Warnings, Field::RepairInfo => FieldInput::warnings($value),
            Field::NoWarnings, Field::Excluded => FieldInput::flag($value),
            Field::Documents => FieldInput::ids($value),
            Field::Pictograms => FieldInput::pictograms($value),
            Field::RepairClass => isset(Choices::repairClasses()[FieldInput::text($value)]) ? FieldInput::text($value) : '',
            Field::Battery => isset(Labels::batteries()[FieldInput::text($value)]) ? FieldInput::text($value) : '',
            default => FieldInput::text($value),
        };
    }

    /**
     * The submitted values of the fields, cleaned.
     *
     * @param list<Field>            $fields
     * @param callable(Field): mixed $read
     *
     * @return array<string, int|string>
     */
    public static function values(array $fields, callable $read): array
    {
        $values = [];

        foreach ($fields as $field) {
            $values[$field->value] = self::clean($field, $read($field));
        }

        return $values;
    }
}
