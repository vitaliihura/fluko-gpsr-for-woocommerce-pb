<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Domain\Gap;
use Fluko\Gpsr\Domain\Layer;
use Fluko\Gpsr\Domain\Level;
use Fluko\Gpsr\Domain\Party;
use Fluko\Gpsr\Domain\PartyIssue;
use Fluko\Gpsr\Domain\PartyRole;
use Fluko\Gpsr\Domain\Status;
use Fluko\Gpsr\Infrastructure\Rules\RuleRepository;
use Fluko\Gpsr\Plugin;

defined('ABSPATH') || exit;

/**
 * Human words for the domain values. Kept out of the Domain layer: it stays
 * free of WordPress and translations.
 */
final class Labels
{
    public static function role(PartyRole $role): string
    {
        return match ($role) {
            PartyRole::Manufacturer => __('Manufacturer', 'fluko-gpsr-for-woocommerce'),
            PartyRole::ResponsiblePerson => __('EU responsible person', 'fluko-gpsr-for-woocommerce'),
            PartyRole::Importer => __('Importer', 'fluko-gpsr-for-woocommerce'),
        };
    }

    public static function gap(Gap $gap): string
    {
        return match ($gap) {
            Gap::Manufacturer => __('Manufacturer', 'fluko-gpsr-for-woocommerce'),
            Gap::ManufacturerIncomplete => __('Manufacturer details incomplete', 'fluko-gpsr-for-woocommerce'),
            Gap::ResponsiblePerson => __('EU responsible person', 'fluko-gpsr-for-woocommerce'),
            Gap::ResponsiblePersonIncomplete => __('Responsible person details incomplete', 'fluko-gpsr-for-woocommerce'),
            Gap::Image => __('Product image', 'fluko-gpsr-for-woocommerce'),
            Gap::Model => __('Type or model', 'fluko-gpsr-for-woocommerce'),
            Gap::Identifier => __('GTIN, MPN or SKU', 'fluko-gpsr-for-woocommerce'),
            Gap::Warnings => __('Warnings', 'fluko-gpsr-for-woocommerce'),
        };
    }

    public static function issue(PartyIssue $issue): string
    {
        return match ($issue) {
            PartyIssue::NameMissing => __('The name is missing.', 'fluko-gpsr-for-woocommerce'),
            PartyIssue::AddressMissing => __('The postal address needs at least a street and a city.', 'fluko-gpsr-for-woocommerce'),
            PartyIssue::CountryMissing => __('The country is missing.', 'fluko-gpsr-for-woocommerce'),
            PartyIssue::OutsideEea => __('A responsible person or importer must be established in the EU, Iceland, Liechtenstein or Norway.', 'fluko-gpsr-for-woocommerce'),
            PartyIssue::EmailInvalid => __('The email address is not valid.', 'fluko-gpsr-for-woocommerce'),
            PartyIssue::ContactUrlInvalid => __('The contact form address must start with https:// or http://.', 'fluko-gpsr-for-woocommerce'),
            PartyIssue::ElectronicAddressMissing => __('Add an email address or a contact form. A phone number or a plain website does not count as an electronic address.', 'fluko-gpsr-for-woocommerce'),
        };
    }

    /**
     * @return array{0: string, 1: string} Badge tone and text.
     */
    public static function status(?Status $status, int $gaps = 0): array
    {
        return match ($status) {
            Status::Complete => ['ok', __('Complete', 'fluko-gpsr-for-woocommerce')],
            Status::Excluded => ['', __('Outside GPSR', 'fluko-gpsr-for-woocommerce')],
            /* translators: %d: number of missing items. */
            Status::Incomplete => ['warning', sprintf(_n('%d item missing', '%d items missing', $gaps, 'fluko-gpsr-for-woocommerce'), $gaps)],
            null => ['', __('Not checked yet', 'fluko-gpsr-for-woocommerce')],
        };
    }

    /**
     * Where an inherited value comes from, for example "brand Acme".
     */
    public static function source(?Layer $layer): string
    {
        if ($layer === null) {
            return '';
        }

        $term = static function (int $id): string {
            $term = get_term($id);

            return $term instanceof \WP_Term ? $term->name : '#' . $id;
        };

        return match ($layer->level) {
            /* translators: %s: brand name. */
            Level::Brand => sprintf(__('brand %s', 'fluko-gpsr-for-woocommerce'), $term($layer->ref)),
            /* translators: %s: category name. */
            Level::Category => sprintf(__('category %s', 'fluko-gpsr-for-woocommerce'), $term($layer->ref)),
            Level::Store => __('store defaults', 'fluko-gpsr-for-woocommerce'),
            /* translators: %s: seller store name. */
            Level::Seller => sprintf(__('seller %s', 'fluko-gpsr-for-woocommerce'), \Fluko\Gpsr\Infrastructure\Marketplace\Sellers::name($layer->ref)),
            /* translators: %s: rule name. */
            Level::Rule => sprintf(__('rule %s', 'fluko-gpsr-for-woocommerce'), self::ruleName($layer->ref)),
            Level::Product => __('parent product', 'fluko-gpsr-for-woocommerce'),
            Level::Variation => __('variation', 'fluko-gpsr-for-woocommerce'),
        };
    }

    public static function ruleName(int $id): string
    {
        $rule = Plugin::instance()->container()->get(RuleRepository::class)->get($id);

        return $rule !== null && $rule->name !== '' ? $rule->name : '#' . $id;
    }

    /**
     * Battery choices, value => label.
     *
     * @return array<string, string>
     */
    public static function batteries(): array
    {
        return [
            'none' => __('No battery', 'fluko-gpsr-for-woocommerce'),
            'included' => __('Battery supplied with the product', 'fluko-gpsr-for-woocommerce'),
            'built_in' => __('Battery built into the product', 'fluko-gpsr-for-woocommerce'),
        ];
    }

    /**
     * A guarantee length such as "3" or "2.5" in words of the site language.
     */
    public static function years(string $years): string
    {
        $number = (float) $years;
        $shown = number_format_i18n($number, $number === floor($number) ? 0 : 1);

        /* translators: %s: number of years, for example "3" or "2.5". */
        return sprintf(_n('%s year', '%s years', (int) ceil($number), 'fluko-gpsr-for-woocommerce'), $shown);
    }

    public static function party(Party $party): string
    {
        $country = WC()->countries->get_countries()[$party->country] ?? $party->country;

        return $country === '' ? $party->name : sprintf('%s, %s', $party->name, $country);
    }
}
