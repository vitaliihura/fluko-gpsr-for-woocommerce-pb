<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Frontend;

use Fluko\Gpsr\Admin\Labels;
use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\Party;
use Fluko\Gpsr\Domain\Resolution;
use Fluko\Gpsr\Infrastructure\Catalog\ProductSafety;
use Fluko\Gpsr\Infrastructure\Directory\PartyRepository;

defined('ABSPATH') || exit;

/**
 * What a product page shows under Article 19: the resolved contacts,
 * identifiers, warnings, pictograms and documents of one product or
 * variation, as plain data for the template, the APIs and schema.org.
 *
 * @phpstan-type PartyData array{role: string, label: string, name: string, trade_name: string, address: list<string>, postal: array{street: string, postcode: string, city: string, region: string, country: string}, email: string, contact_url: string, phone: string}
 * @phpstan-type GuaranteeData array{years: string, years_text: string, producer: string, model: string, url: string, software_updates: string, repair_class: string, repair_info: string, battery: string, battery_label: string, battery_text: string, notice_url: string}
 * @phpstan-type Sheet array{product_id: int, parties: list<PartyData>, identifiers: list<array{key: string, label: string, value: string}>, warnings: string, no_warnings: bool, pictograms: list<array{code: string, label: string, url: string}>, documents: list<array{title: string, url: string}>, guarantee: GuaranteeData}
 */
final class SafetySheet
{
    public function __construct(
        private readonly ProductSafety $safety,
        private readonly PartyRepository $parties,
        private readonly Pictograms $pictograms,
    ) {}

    /**
     * @return Sheet|null Null when the product is outside GPSR.
     */
    public function for(\WC_Product $product): ?array
    {
        $resolution = $this->safety->resolve($product);

        if ($resolution->flag(Field::Excluded)) {
            return null;
        }

        return [
            'product_id' => $product->get_id(),
            'parties' => $this->parties($resolution),
            'identifiers' => $this->identifiers($product, $resolution),
            'warnings' => wp_kses($resolution->text(Field::Warnings), self::warningTags()),
            'no_warnings' => $resolution->flag(Field::NoWarnings),
            'pictograms' => array_map(fn($p): array => [
                'code' => $p->code(),
                'label' => Pictograms::label($p),
                'url' => $this->pictograms->url($p),
            ], Pictograms::from($resolution->ids(Field::Pictograms))),
            'documents' => $this->documents($resolution->ids(Field::Documents)),
            'guarantee' => $this->guarantee($product, $resolution),
        ];
    }

    /**
     * Only the guarantee part, for the cart, the order and its emails.
     *
     * @return GuaranteeData|null Null when the product is outside GPSR.
     */
    public function guaranteeFor(\WC_Product $product): ?array
    {
        $resolution = $this->safety->resolve($product);

        return $resolution->flag(Field::Excluded) ? null : $this->guarantee($product, $resolution);
    }

    /**
     * Durability guarantee, software updates, repair and battery, with the
     * producer and model the EU durability label names.
     *
     * @return GuaranteeData
     */
    private function guarantee(\WC_Product $product, Resolution $resolution): array
    {
        $years = $resolution->text(Field::GuaranteeYears);
        $battery = $resolution->text(Field::Battery);
        $hasBattery = in_array($battery, ['included', 'built_in'], true);
        $producer = $this->parties->find($resolution->partyId(Field::Manufacturer));
        $facts = $this->safety->facts($product);
        $model = $resolution->text(Field::Model);

        if ($model === '') {
            $model = $resolution->text(Field::Mpn) !== '' ? $resolution->text(Field::Mpn) : ($facts->mpn !== '' ? $facts->mpn : $facts->sku);
        }

        return [
            'years' => $years,
            'years_text' => $years !== '' ? Labels::years($years) : '',
            'producer' => $producer !== null ? $producer->name : '',
            'model' => $model,
            'url' => Guarantee::DURABILITY_URL,
            'software_updates' => $resolution->text(Field::SoftwareUpdates),
            'repair_class' => $resolution->text(Field::RepairClass),
            // The EU class replaces the free text where it exists (Directive
            // 2011/83, Article 6(1)(u) and (v)).
            'repair_info' => $resolution->text(Field::RepairClass) === '' ? wp_kses($resolution->text(Field::RepairInfo), self::warningTags()) : '',
            'battery' => $hasBattery ? $battery : '',
            'battery_label' => $hasBattery ? Labels::batteries()[$battery] : '',
            'battery_text' => $hasBattery ? wp_kses(Guarantee::batteryText(), self::warningTags()) : '',
            'notice_url' => Guarantee::noticeUrl(),
        ];
    }

    /**
     * @param GuaranteeData $guarantee
     */
    public static function hasGuarantee(array $guarantee): bool
    {
        return $guarantee['years'] !== '' || $guarantee['software_updates'] !== '' || $guarantee['repair_class'] !== '' || $guarantee['repair_info'] !== '' || $guarantee['battery'] !== '';
    }

    /**
     * Tags the warnings text may keep, the same set the admin fields allow.
     *
     * @return array<string, array<string, bool>>
     */
    public static function warningTags(): array
    {
        return array_fill_keys(['strong', 'b', 'em', 'i', 'br', 'p', 'ul', 'ol', 'li'], []);
    }

    /**
     * @return list<PartyData>
     */
    private function parties(Resolution $resolution): array
    {
        $out = [];

        foreach ([Field::Manufacturer, Field::ResponsiblePerson, Field::Importer] as $field) {
            $party = $this->parties->find($resolution->partyId($field));

            if ($party !== null && $party->name !== '') {
                $out[] = $this->party($party);
            }
        }

        return $out;
    }

    /**
     * @return PartyData
     */
    private function party(Party $party): array
    {
        return [
            'role' => $party->role->value,
            'label' => Labels::role($party->role),
            'name' => $party->name,
            'trade_name' => $party->tradeName,
            'address' => self::addressLines($party),
            'postal' => [
                'street' => trim($party->address1 . ' ' . $party->address2),
                'postcode' => $party->postcode,
                'city' => $party->city,
                'region' => $party->state,
                'country' => $party->country,
            ],
            'email' => is_email($party->email) !== false ? $party->email : '',
            'contact_url' => preg_match('#^https?://#i', $party->contactUrl) === 1 ? $party->contactUrl : '',
            'phone' => $party->phone,
        ];
    }

    /**
     * The postal address in the order of the country, country included even
     * when it is the store's own: authorities and buyers abroad need it.
     *
     * @return list<string>
     */
    private static function addressLines(Party $party): array
    {
        $force = static fn(): bool => true;
        add_filter('woocommerce_formatted_address_force_country_display', $force);
        $text = WC()->countries->get_formatted_address([
            'address_1' => $party->address1,
            'address_2' => $party->address2,
            'city' => $party->city,
            'state' => $party->state,
            'postcode' => $party->postcode,
            'country' => $party->country,
        ], "\n");
        remove_filter('woocommerce_formatted_address_force_country_display', $force);

        // Formats like the Chinese one join parts with commas; empty parts
        // would leave ", ," behind.
        $clean = static fn(string $line): string => trim((string) preg_replace('/\s*,(?:\s*,)+/', ',', trim(wp_strip_all_tags($line))), " ,\t");

        return array_values(array_filter(array_map($clean, explode("\n", $text)), static fn(string $line): bool => $line !== ''));
    }

    /**
     * Type or model, then the numbers that tell the product apart. The SKU
     * shows only when there is no GTIN and no MPN.
     *
     * @return list<array{key: string, label: string, value: string}>
     */
    private function identifiers(\WC_Product $product, Resolution $resolution): array
    {
        $facts = $this->safety->facts($product);
        $mpn = $resolution->text(Field::Mpn) !== '' ? $resolution->text(Field::Mpn) : $facts->mpn;
        $rows = [];

        if ($resolution->text(Field::Model) !== '') {
            $rows[] = ['key' => 'model', 'label' => __('Type or model', 'fluko-gpsr-for-woocommerce'), 'value' => $resolution->text(Field::Model)];
        }

        if ($facts->gtin !== '') {
            $rows[] = ['key' => 'gtin', 'label' => __('GTIN', 'fluko-gpsr-for-woocommerce'), 'value' => $facts->gtin];
        }

        if ($mpn !== '') {
            $rows[] = ['key' => 'mpn', 'label' => __('MPN', 'fluko-gpsr-for-woocommerce'), 'value' => $mpn];
        }

        if ($facts->gtin === '' && $mpn === '' && $facts->sku !== '' && $facts->sku !== $resolution->text(Field::Model)) {
            $rows[] = ['key' => 'sku', 'label' => __('SKU', 'fluko-gpsr-for-woocommerce'), 'value' => $facts->sku];
        }

        return $rows;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<array{title: string, url: string}>
     */
    private function documents(array $ids): array
    {
        $out = [];

        foreach ($ids as $id) {
            $url = wp_get_attachment_url($id);

            if ($url === false || get_post_type($id) !== 'attachment') {
                continue;
            }

            $title = get_the_title($id);
            $out[] = ['title' => $title !== '' ? $title : basename((string) get_attached_file($id)), 'url' => $url];
        }

        return $out;
    }

    /**
     * @param Sheet|null $sheet
     */
    public static function isEmpty(?array $sheet): bool
    {
        return $sheet === null || ($sheet['parties'] === [] && $sheet['identifiers'] === [] && $sheet['warnings'] === '' && $sheet['pictograms'] === [] && $sheet['documents'] === [] && ! self::hasGuarantee($sheet['guarantee']));
    }

}
