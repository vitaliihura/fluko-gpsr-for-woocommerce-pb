<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Migration\Sources;

use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\PartyRole;

defined('ABSPATH') || exit;

/**
 * GPSR for WooCommerce by WP Desk (gpsr-for-woocommerce): separate fields
 * for the manufacturer and the importer on every product, instructions as
 * text or as one file URL. Variations have no data of their own.
 */
final class WpDesk extends MetaSource
{
    public function id(): string
    {
        return 'wpdesk';
    }

    public function label(): string
    {
        return 'GPSR for WooCommerce (WP Desk)';
    }

    protected function keys(): array
    {
        return ['_gpsr_manufacturer_name', '_gpsr_importer_name', '_gpsr_instructions_text', '_gpsr_instructions_file'];
    }

    protected function values(array $meta): array
    {
        $values = [
            Field::Manufacturer->value => $this->contact(PartyRole::Manufacturer, '_gpsr_manufacturer_', $meta),
            Field::Importer->value => $this->contact(PartyRole::Importer, '_gpsr_importer_', $meta),
        ];

        // The plugin shows the text or the file, whichever type is chosen;
        // the other one may still be stored and is not shown.
        $type = self::get($meta, '_gpsr_instructions_type');

        if ($type === 'text') {
            $values[Field::Warnings->value] = self::get($meta, '_gpsr_instructions_text');
        } elseif ($type === 'file' && self::get($meta, '_gpsr_instructions_file') !== '') {
            $values[Field::Documents->value] = [self::get($meta, '_gpsr_instructions_file')];
        }

        return $values;
    }

    /**
     * @param array<string, string> $meta
     */
    private function contact(PartyRole $role, string $prefix, array $meta): ?\Fluko\Gpsr\Migration\SourceParty
    {
        return $this->party($role, [
            'name' => self::get($meta, $prefix . 'name'),
            'address_1' => self::get($meta, $prefix . 'address'),
            'postcode' => self::get($meta, $prefix . 'postcode'),
            'city' => self::get($meta, $prefix . 'city'),
            'country' => self::get($meta, $prefix . 'country'),
            'email' => self::get($meta, $prefix . 'email'),
            'phone' => self::get($meta, $prefix . 'phone'),
        ]);
    }

    public function leftovers(): array
    {
        return [
            __('Trademark and certificates: there are no such fields here. Add them to the warnings or as documents if they matter.', 'fluko-gpsr-for-woocommerce'),
            __('Show or hide switches of single fields: here every value that is filled in is shown.', 'fluko-gpsr-for-woocommerce'),
        ];
    }
}
