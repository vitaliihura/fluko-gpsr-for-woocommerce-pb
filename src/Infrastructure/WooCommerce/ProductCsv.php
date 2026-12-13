<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\WooCommerce;

use Fluko\Gpsr\Admin\FieldInput;
use Fluko\Gpsr\Admin\Labels;
use Fluko\Gpsr\Admin\ProductPanel;
use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\PartyRole;
use Fluko\Gpsr\Domain\Pictogram;
use Fluko\Gpsr\Infrastructure\Catalog\LayerStore;
use Fluko\Gpsr\Infrastructure\Directory\PartyRepository;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * GPSR columns in the product CSV exporter and importer of WooCommerce.
 *
 * Only the product's own values travel: an empty cell means the product
 * inherits, so exporting and importing the same file changes nothing.
 * Contacts are written by name and found by name or ID; documents are
 * written as URLs and found by URL or attachment ID. A value that cannot be
 * resolved fails the row with a message instead of being dropped.
 */
final class ProductCsv implements Module
{
    public const PREFIX = 'fluko_gpsr_';

    public function __construct(
        private readonly Hooks $hooks,
        private readonly PartyRepository $parties,
    ) {}

    public function register(): void
    {
        $this->hooks->filter('woocommerce_product_export_column_names', [$this, 'addColumns']);
        $this->hooks->filter('woocommerce_product_export_product_default_columns', [$this, 'addColumns']);

        foreach (self::fields() as $field) {
            $this->hooks->filter(
                'woocommerce_product_export_product_column_' . self::PREFIX . $field->value,
                fn(mixed $value, mixed $product): string => $product instanceof \WC_Product ? $this->exportValue($product, $field) : '',
                10,
                2,
            );
        }

        $this->hooks->filter('woocommerce_csv_product_import_mapping_options', [$this, 'addMappingOptions']);
        $this->hooks->filter('woocommerce_csv_product_import_mapping_default_columns', [$this, 'addDefaultMapping']);
        // Not guarded: the exception is how a row fails with a message. The
        // importer catches it and lists the row as failed, the guard would
        // swallow it and save the product half imported.
        add_filter('woocommerce_product_import_pre_insert_product_object', [$this, 'import'], 10, 2);
    }

    /**
     * The fields that have a column. MPN only while WooCommerce has no MPN
     * field of its own, as on the product panel.
     *
     * @return list<Field>
     */
    public static function fields(): array
    {
        $fields = [
            Field::Manufacturer,
            Field::ResponsiblePerson,
            Field::Importer,
            Field::Model,
            Field::Warnings,
            Field::NoWarnings,
            Field::Pictograms,
            Field::Documents,
            Field::Excluded,
            Field::GuaranteeYears,
            Field::SoftwareUpdates,
            Field::RepairClass,
            Field::RepairInfo,
            Field::Battery,
            Field::Batch,
        ];

        if (! ProductPanel::coreHasMpn()) {
            $fields[] = Field::Mpn;
        }

        return $fields;
    }

    /**
     * Column headers. The English ones are also recognised on import, so a
     * file moves between sites in different languages.
     *
     * @return array<string, string> Field value => header.
     */
    public static function headers(bool $translated = true): array
    {
        $headers = [
            Field::Manufacturer->value => $translated ? __('GPSR: manufacturer', 'fluko-gpsr-for-woocommerce') : 'GPSR: manufacturer',
            Field::ResponsiblePerson->value => $translated ? __('GPSR: EU responsible person', 'fluko-gpsr-for-woocommerce') : 'GPSR: EU responsible person',
            Field::Importer->value => $translated ? __('GPSR: importer', 'fluko-gpsr-for-woocommerce') : 'GPSR: importer',
            Field::Model->value => $translated ? __('GPSR: type or model', 'fluko-gpsr-for-woocommerce') : 'GPSR: type or model',
            Field::Warnings->value => $translated ? __('GPSR: warnings', 'fluko-gpsr-for-woocommerce') : 'GPSR: warnings',
            Field::NoWarnings->value => $translated ? __('GPSR: no warnings needed', 'fluko-gpsr-for-woocommerce') : 'GPSR: no warnings needed',
            Field::Pictograms->value => $translated ? __('GPSR: hazard pictograms', 'fluko-gpsr-for-woocommerce') : 'GPSR: hazard pictograms',
            Field::Documents->value => $translated ? __('GPSR: documents', 'fluko-gpsr-for-woocommerce') : 'GPSR: documents',
            Field::Excluded->value => $translated ? __('GPSR: outside GPSR', 'fluko-gpsr-for-woocommerce') : 'GPSR: outside GPSR',
            Field::Mpn->value => $translated ? __('GPSR: MPN', 'fluko-gpsr-for-woocommerce') : 'GPSR: MPN',
            Field::GuaranteeYears->value => $translated ? __('GPSR: durability guarantee years', 'fluko-gpsr-for-woocommerce') : 'GPSR: durability guarantee years',
            Field::SoftwareUpdates->value => $translated ? __('GPSR: software updates', 'fluko-gpsr-for-woocommerce') : 'GPSR: software updates',
            Field::RepairClass->value => $translated ? __('GPSR: repairability class', 'fluko-gpsr-for-woocommerce') : 'GPSR: repairability class',
            Field::RepairInfo->value => $translated ? __('GPSR: spare parts and repair', 'fluko-gpsr-for-woocommerce') : 'GPSR: spare parts and repair',
            Field::Battery->value => $translated ? __('GPSR: battery (none, included, built_in)', 'fluko-gpsr-for-woocommerce') : 'GPSR: battery (none, included, built_in)',
            Field::Batch->value => $translated ? __('GPSR: batch in stock', 'fluko-gpsr-for-woocommerce') : 'GPSR: batch in stock',
        ];
        $wanted = array_map(static fn(Field $field): string => $field->value, self::fields());

        return array_intersect_key($headers, array_flip($wanted));
    }

    /**
     * @param array<string, mixed> $columns
     *
     * @return array<string, mixed>
     */
    public function addColumns(array $columns): array
    {
        foreach (self::headers() as $key => $label) {
            $columns[self::PREFIX . $key] = $label;
        }

        return $columns;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    public function addMappingOptions(array $options): array
    {
        $group = [];

        foreach (self::headers() as $key => $label) {
            $group[self::PREFIX . $key] = $label;
        }

        $options[self::PREFIX . 'group'] = ['name' => __('Product safety (GPSR)', 'fluko-gpsr-for-woocommerce'), 'options' => $group];

        return $options;
    }

    /**
     * @param array<string, string> $columns Header => column key.
     *
     * @return array<string, string>
     */
    public function addDefaultMapping(array $columns): array
    {
        foreach ([self::headers(), self::headers(false)] as $headers) {
            foreach ($headers as $key => $label) {
                $columns[$label] = self::PREFIX . $key;
            }
        }

        return $columns;
    }

    public function exportValue(\WC_Product $product, Field $field): string
    {
        $stored = $product->get_meta(LayerStore::metaKey($field), true, 'edit');
        $stored = is_scalar($stored) ? (string) $stored : '';

        if ($stored === '') {
            return '';
        }

        return match ($field) {
            Field::Manufacturer, Field::ResponsiblePerson, Field::Importer => $this->partyCell((int) $stored),
            Field::Documents => implode(', ', array_filter(array_map(
                static fn(string $id): string => (string) wp_get_attachment_url((int) $id),
                explode(',', $stored),
            ))),
            Field::Pictograms => implode(', ', array_filter(array_map(
                static fn(string $number): string => Pictogram::parse($number)?->code() ?? '',
                explode(',', $stored),
            ))),
            default => $stored,
        };
    }

    /**
     * @param array<string, mixed> $data Row values keyed by mapped column.
     *
     * @throws \Exception When a value cannot be resolved; WooCommerce reports the row as failed.
     */
    public function import(mixed $product, array $data): mixed
    {
        if (! $product instanceof \WC_Product) {
            return $product;
        }

        foreach (self::fields() as $field) {
            $column = self::PREFIX . $field->value;

            if (! array_key_exists($column, $data)) {
                continue;
            }

            $cell = is_scalar($data[$column]) ? trim((string) $data[$column]) : '';
            $value = $cell === '' ? '' : $this->parse($field, $cell);
            $key = LayerStore::metaKey($field);

            if ($value === '') {
                $product->delete_meta_data($key);
            } else {
                $product->update_meta_data($key, $value);
            }
        }

        return $product;
    }

    /**
     * The stored form of a non-empty cell.
     *
     * @throws \Exception
     */
    private function parse(Field $field, string $cell): string
    {
        $value = match ($field) {
            Field::Manufacturer => (string) $this->partyId(PartyRole::Manufacturer, $cell),
            Field::ResponsiblePerson => (string) $this->partyId(PartyRole::ResponsiblePerson, $cell),
            Field::Importer => (string) $this->partyId(PartyRole::Importer, $cell),
            Field::Warnings, Field::RepairInfo => FieldInput::warnings($cell),
            Field::NoWarnings, Field::Excluded => self::flag($field, $cell),
            Field::Pictograms => self::pictograms($cell),
            Field::Documents => self::documents($cell),
            default => FieldInput::text($cell),
        };

        return (string) LayerStore::encode($field, $value);
    }

    private function partyCell(int $id): string
    {
        $party = $this->parties->find($id);

        if ($party === null) {
            return (string) $id;
        }

        // A name shared by two records would not find its way back.
        return count($this->parties->byName($party->role, $party->name)) === 1 ? $party->name : (string) $party->id;
    }

    /**
     * @throws \Exception
     */
    private function partyId(PartyRole $role, string $cell): int
    {
        if (ctype_digit($cell)) {
            $party = $this->parties->find((int) $cell);

            if ($party !== null && $party->role === $role) {
                return $party->id;
            }
        }

        $found = $this->parties->byName($role, $cell);

        if (count($found) === 1) {
            return $found[0]->id;
        }

        $message = $found === []
            /* translators: 1: contact role, for example "Manufacturer", 2: name from the file. */
            ? __('%1$s "%2$s" is not in the GPSR directory. Add it under WooCommerce > Fluko GPSR > Directory or import the directory first.', 'fluko-gpsr-for-woocommerce')
            /* translators: 1: contact role, 2: name from the file. */
            : __('%1$s "%2$s" matches more than one contact in the GPSR directory. Use the contact ID instead.', 'fluko-gpsr-for-woocommerce');

        throw new \Exception(esc_html(sprintf($message, Labels::role($role), $cell)));
    }

    /**
     * @throws \Exception
     */
    private static function flag(Field $field, string $cell): string
    {
        $value = strtolower($cell);

        if (in_array($value, ['yes', '1', 'true'], true)) {
            return 'yes';
        }

        if (in_array($value, ['no', '0', 'false'], true)) {
            return 'no';
        }

        /* translators: 1: column header, 2: value from the file. */
        throw new \Exception(esc_html(sprintf(__('%1$s: "%2$s" is not yes or no.', 'fluko-gpsr-for-woocommerce'), self::headers()[$field->value] ?? $field->value, $cell)));
    }

    /**
     * @throws \Exception
     */
    private static function pictograms(string $cell): string
    {
        $numbers = [];

        foreach (self::split($cell) as $item) {
            $pictogram = Pictogram::parse($item);

            if ($pictogram === null) {
                /* translators: %s: value from the file. */
                throw new \Exception(esc_html(sprintf(__('Hazard pictograms: "%s" is not a GHS code, use GHS01 to GHS09.', 'fluko-gpsr-for-woocommerce'), $item)));
            }

            $numbers[] = $pictogram->value;
        }

        return implode(',', $numbers);
    }

    /**
     * @throws \Exception
     */
    private static function documents(string $cell): string
    {
        $ids = [];

        foreach (self::split($cell) as $item) {
            $id = ctype_digit($item) ? (int) $item : attachment_url_to_postid($item);

            if ($id <= 0 || get_post_type($id) !== 'attachment') {
                /* translators: %s: value from the file. */
                throw new \Exception(esc_html(sprintf(__('Documents: "%s" is not a file in the media library. Upload it first, then use its URL or ID.', 'fluko-gpsr-for-woocommerce'), $item)));
            }

            $ids[] = $id;
        }

        return implode(',', $ids);
    }

    /**
     * @return list<string>
     */
    private static function split(string $cell): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,|]/', $cell) ?: []), static fn(string $item): bool => $item !== ''));
    }
}
