<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Migration\Sources;

use Fluko\Gpsr\Domain\AddressText;
use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\PartyRole;
use Fluko\Gpsr\Migration\SourceParty;

defined('ABSPATH') || exit;

/**
 * German Market by MarketPress: the manufacturer and the responsible person
 * as one block of text each on the product, warnings as HTML, store-wide
 * defaults in options.
 */
final class GermanMarket extends MetaSource
{
    private const MANUFACTURER = '_german_market_gpsr_manufacturer';
    private const PERSON = '_german_market_gpsr_responsible_person';
    private const WARNINGS = '_german_market_gpsr_warnings_and_safety_information';

    public function id(): string
    {
        return 'german-market';
    }

    public function label(): string
    {
        return 'German Market';
    }

    protected function keys(): array
    {
        return [self::MANUFACTURER, self::PERSON, self::WARNINGS];
    }

    protected function values(array $meta): array
    {
        return [
            Field::Manufacturer->value => $this->text(PartyRole::Manufacturer, self::get($meta, self::MANUFACTURER)),
            Field::ResponsiblePerson->value => $this->text(PartyRole::ResponsiblePerson, self::get($meta, self::PERSON)),
            Field::Warnings->value => strip_shortcodes(self::get($meta, self::WARNINGS)),
        ];
    }

    /**
     * The defaults set under General > Product safety. The option names are
     * read when present; a site without them simply has no defaults to move.
     */
    public function defaults(): array
    {
        $option = static function (string $name): string {
            $value = get_option($name, '');

            return is_string($value) ? trim($value) : '';
        };

        return array_filter([
            Field::Manufacturer->value => $this->text(PartyRole::Manufacturer, $option('german_market_gpsr_default_manufacturer')),
            Field::ResponsiblePerson->value => $this->text(PartyRole::ResponsiblePerson, $option('german_market_gpsr_default_responsible_person')),
            Field::Warnings->value => strip_shortcodes($option('german_market_gpsr_default_warnings_and_safety_information')),
        ], static fn(mixed $value): bool => $value !== null && $value !== '');
    }

    private function text(PartyRole $role, string $text): ?SourceParty
    {
        if ($text === '') {
            return null;
        }

        $data = AddressText::parse(strip_shortcodes($text), $this->countries);

        return $data['name'] === '' ? null : new SourceParty($role, $data, true);
    }

    public function leftovers(): array
    {
        return [
            __('The setting that hides the store defaults on single products: here a product without its own value always shows the store default.', 'fluko-gpsr-for-woocommerce'),
            __('Fields of the warranty label (GARAN).', 'fluko-gpsr-for-woocommerce'),
        ];
    }
}
