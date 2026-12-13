<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Reports;

use Fluko\Gpsr\Infrastructure\Marketplace\Sellers;
use Fluko\Gpsr\Admin\Labels;
use Fluko\Gpsr\Domain\PartyRole;

defined('ABSPATH') || exit;

/**
 * The report as CSV: UTF-8 with a byte order mark, so spreadsheet programs
 * read accented names right, one row per offer and every contact in full.
 */
final class CsvReport
{
    public function __construct(private readonly ReportData $data) {}

    /**
     * @param resource $out
     */
    public function write($out, string $scope = 'all'): int
    {
        fwrite($out, "\xEF\xBB\xBF"); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- a stream to the browser, not a file.
        fputcsv($out, $this->header(), ',', '"', '');
        $count = 0;

        foreach ($this->data->rows($scope) as $row) {
            fputcsv($out, array_map([self::class, 'cell'], $this->line($row)), ',', '"', '');
            ++$count;
        }

        return $count;
    }

    /**
     * @return list<string>
     */
    private function header(): array
    {
        $header = [
            __('Product ID', 'fluko-gpsr-for-woocommerce'),
            __('Parent ID', 'fluko-gpsr-for-woocommerce'),
            __('Product', 'fluko-gpsr-for-woocommerce'),
            __('SKU', 'fluko-gpsr-for-woocommerce'),
            __('Status', 'fluko-gpsr-for-woocommerce'),
            __('Missing', 'fluko-gpsr-for-woocommerce'),
            __('Type or model', 'fluko-gpsr-for-woocommerce'),
            __('GTIN', 'fluko-gpsr-for-woocommerce'),
            __('MPN', 'fluko-gpsr-for-woocommerce'),
        ];

        foreach (PartyRole::cases() as $role) {
            $label = Labels::role($role);
            /* translators: %s: role, for example Manufacturer. */
            $header[] = sprintf(__('%s: name', 'fluko-gpsr-for-woocommerce'), $label);
            /* translators: %s: role, for example Manufacturer. */
            $header[] = sprintf(__('%s: postal address', 'fluko-gpsr-for-woocommerce'), $label);
            /* translators: %s: role, for example Manufacturer. */
            $header[] = sprintf(__('%s: email', 'fluko-gpsr-for-woocommerce'), $label);
            /* translators: %s: role, for example Manufacturer. */
            $header[] = sprintf(__('%s: contact form', 'fluko-gpsr-for-woocommerce'), $label);
            /* translators: %s: role, for example Manufacturer. */
            $header[] = sprintf(__('%s: phone', 'fluko-gpsr-for-woocommerce'), $label);
        }

        return [
            ...$header,
            __('Warnings and safety information', 'fluko-gpsr-for-woocommerce'),
            __('Warnings not needed', 'fluko-gpsr-for-woocommerce'),
            __('Hazard pictograms', 'fluko-gpsr-for-woocommerce'),
            __('Documents', 'fluko-gpsr-for-woocommerce'),
            __('Product page', 'fluko-gpsr-for-woocommerce'),
            ...(Sellers::active() ? [__('Seller', 'fluko-gpsr-for-woocommerce')] : []),
        ];
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return list<string>
     */
    private function line(array $row): array
    {
        $line = [
            (string) $row['id'],
            $row['parent_id'] > 0 ? (string) $row['parent_id'] : '',
            (string) $row['name'],
            (string) $row['sku'],
            ReportData::statusLabel((string) $row['status']),
            implode(', ', (array) $row['missing']),
            (string) $row['model'],
            (string) $row['gtin'],
            (string) $row['mpn'],
        ];

        foreach (PartyRole::cases() as $role) {
            $party = $row['parties'][$role->value] ?? null;

            foreach (['name', 'address', 'email', 'contact_url', 'phone'] as $key) {
                $line[] = is_array($party) ? (string) $party[$key] : '';
            }
        }

        $line[] = (string) $row['warnings'];
        $line[] = $row['no_warnings'] ? __('Yes', 'fluko-gpsr-for-woocommerce') : '';
        $line[] = implode(', ', (array) $row['pictograms']);
        $line[] = implode("\n", array_map(static fn(array $d): string => $d['title'] . ' ' . $d['url'], (array) $row['documents']));
        $line[] = (string) $row['url'];

        if (Sellers::active()) {
            $line[] = (string) ($row['seller'] ?? '');
        }

        return $line;
    }

    /**
     * Spreadsheets run cells that start with these characters as formulas;
     * a leading apostrophe keeps them text.
     */
    public static function cell(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $value : $value;
    }
}
