<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Migration\Sources;

use Fluko\Gpsr\Domain\AddressText;
use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\PartyRole;
use Fluko\Gpsr\Infrastructure\Catalog\ProductSafety;
use Fluko\Gpsr\Migration\SourceParty;

defined('ABSPATH') || exit;

/**
 * Germanized: manufacturers as terms of product_manufacturer with the
 * address and the EU responsible person as free text in term meta, linked
 * from products and variations by slug, and from brands as a fallback.
 * Safety instructions as HTML, safety documents as a list of attachment IDs.
 *
 * Terms are read straight from the tables, so the data moves even after
 * Germanized is deactivated and its taxonomy is gone.
 */
final class Germanized extends MetaSource
{
    private const TAXONOMY = 'product_manufacturer';

    /** @var array<string, array{0: ?SourceParty, 1: ?SourceParty}> */
    private array $manufacturers = [];

    public function id(): string
    {
        return 'germanized';
    }

    public function label(): string
    {
        return 'Germanized';
    }

    protected function keys(): array
    {
        return ['_manufacturer_slug', '_safety_instructions', '_safety_attachment_ids'];
    }

    protected function values(array $meta): array
    {
        [$manufacturer, $person] = $this->manufacturer(self::get($meta, '_manufacturer_slug'));
        $documents = maybe_unserialize($meta['_safety_attachment_ids'] ?? '');

        return [
            Field::Manufacturer->value => $manufacturer,
            Field::ResponsiblePerson->value => $person,
            // Stored with encoded entities, shown after decoding.
            Field::Warnings->value => strip_shortcodes(htmlspecialchars_decode(self::get($meta, '_safety_instructions'))),
            Field::Documents->value => is_array($documents) ? array_values(array_filter(array_map('absint', $documents))) : [],
        ];
    }

    public function terms(): array
    {
        $terms = [];
        $ids = get_terms(['taxonomy' => ProductSafety::BRAND_TAXONOMY, 'hide_empty' => false, 'fields' => 'ids', 'meta_key' => 'manufacturer']); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key -- brands are few, read once.

        foreach (is_array($ids) ? $ids : [] as $id) {
            [$manufacturer, $person] = $this->manufacturer(trim((string) get_term_meta((int) $id, 'manufacturer', true)));
            $values = array_filter([Field::Manufacturer->value => $manufacturer, Field::ResponsiblePerson->value => $person]);

            if ($values !== []) {
                $terms[] = ['taxonomy' => ProductSafety::BRAND_TAXONOMY, 'term' => (int) $id, 'values' => $values];
            }
        }

        return $terms;
    }

    /**
     * @return array{0: ?SourceParty, 1: ?SourceParty} The manufacturer and its EU responsible person.
     */
    private function manufacturer(string $slug): array
    {
        if ($slug === '') {
            return [null, null];
        }

        if (isset($this->manufacturers[$slug])) {
            return $this->manufacturers[$slug];
        }

        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the taxonomy may be unregistered; cached per run above.
        $term = $wpdb->get_row($wpdb->prepare(
            "SELECT t.term_id, t.name FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE tt.taxonomy = %s AND t.slug = %s LIMIT 1",
            self::TAXONOMY,
            $slug,
        ), ARRAY_A);

        if (! is_array($term)) {
            return $this->manufacturers[$slug] = [null, null];
        }

        $id = (int) $term['term_id'];
        $name = html_entity_decode((string) $term['name'], ENT_QUOTES, 'UTF-8');
        $address = AddressText::parse((string) get_term_meta($id, 'formatted_address', true), $this->countries, $name);
        $eu = trim((string) get_term_meta($id, 'formatted_eu_address', true));
        $person = null;

        if ($eu !== '') {
            $data = AddressText::parse($eu, $this->countries);
            $person = $data['name'] === '' ? null : new SourceParty(PartyRole::ResponsiblePerson, $data, true);
        }

        return $this->manufacturers[$slug] = [new SourceParty(PartyRole::Manufacturer, $address, true), $person];
    }

    public function leftovers(): array
    {
        return [
            __('GTIN and MPN of Germanized: WooCommerce has its own fields for them, which this plugin reads.', 'fluko-gpsr-for-woocommerce'),
            __('Fields of the warranty label (GARAN).', 'fluko-gpsr-for-woocommerce'),
        ];
    }
}
