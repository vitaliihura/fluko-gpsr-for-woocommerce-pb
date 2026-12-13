<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Migration\Sources;

use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\PartyRole;
use Fluko\Gpsr\Migration\SourceParty;

defined('ABSPATH') || exit;

/**
 * Euverify (gpsr-ce-ukca-for-woocommerce): separate fields for the
 * manufacturer and the responsible person on every product, the country as
 * free text, up to ten document URLs.
 */
final class Euverify extends MetaSource
{
    private const FILES = 10;

    public function id(): string
    {
        return 'euverify';
    }

    public function label(): string
    {
        return 'Euverify';
    }

    protected function keys(): array
    {
        $keys = ['_euverify_manufacturer_name', '_euverify_responsible_person_name'];

        for ($i = 1; $i <= self::FILES; $i++) {
            $keys[] = 'euverify_file_' . $i;
        }

        return $keys;
    }

    protected function values(array $meta): array
    {
        $documents = [];

        for ($i = 1; $i <= self::FILES; $i++) {
            $url = self::get($meta, 'euverify_file_' . $i);

            if ($url !== '') {
                $documents[] = $url;
            }
        }

        return [
            Field::Manufacturer->value => $this->contact(PartyRole::Manufacturer, '_euverify_manufacturer_', $meta),
            Field::ResponsiblePerson->value => $this->contact(PartyRole::ResponsiblePerson, '_euverify_responsible_person_', $meta),
            Field::Documents->value => $documents,
        ];
    }

    /**
     * @param array<string, string> $meta
     */
    private function contact(PartyRole $role, string $prefix, array $meta): ?SourceParty
    {
        $phone = self::get($meta, $prefix . 'phone');

        return $this->party($role, [
            'name' => self::get($meta, $prefix . 'name'),
            'address_1' => self::get($meta, $prefix . 'address'),
            'address_2' => self::get($meta, $prefix . 'address2'),
            'postcode' => self::get($meta, $prefix . 'postcode'),
            'city' => self::get($meta, $prefix . 'city'),
            'state' => self::get($meta, $prefix . 'state'),
            'country' => self::get($meta, $prefix . 'country'),
            'email' => self::get($meta, $prefix . 'email'),
            'phone' => $phone !== '' ? $phone : self::get($meta, $prefix . 'phone2'),
        ]);
    }

    public function leftovers(): array
    {
        return [
            __('Document labels such as "Declaration of Conformity": here a document shows its title from the media library.', 'fluko-gpsr-for-woocommerce'),
            __('The second phone number when both are filled in.', 'fluko-gpsr-for-woocommerce'),
        ];
    }
}
