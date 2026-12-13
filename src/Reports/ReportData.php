<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Reports;

use Fluko\Gpsr\Infrastructure\Marketplace\Sellers;
use Fluko\Gpsr\Admin\Labels;
use Fluko\Gpsr\Domain\PartyRole;
use Fluko\Gpsr\Domain\Status;
use Fluko\Gpsr\Frontend\SafetySheet;
use Fluko\Gpsr\Infrastructure\Index\CompletenessIndex;

defined('ABSPATH') || exit;

/**
 * Rows of the report for market surveillance: one per offer, so a variable
 * product gives one row per variation, with what the product page shows and
 * the result of the check.
 *
 * @phpstan-type Contact array{name: string, address: string, email: string, contact_url: string, phone: string}
 * @phpstan-type Row array{id: int, parent_id: int, name: string, sku: string, seller: string, url: string, status: string, missing: list<string>, model: string, gtin: string, mpn: string, parties: array<string, Contact>, warnings: string, no_warnings: bool, pictograms: list<string>, documents: list<array{title: string, url: string}>}
 */
final class ReportData
{
    public const SCOPES = ['all', 'incomplete'];

    private const BATCH = 100;

    public function __construct(
        private readonly SafetySheet $sheets,
        private readonly CompletenessIndex $index,
    ) {}

    /**
     * @return \Generator<int, Row>
     */
    public function rows(string $scope = 'all'): \Generator
    {
        $after = 0;

        do {
            $ids = $this->nextIds($after, $scope);

            foreach ($ids as $id) {
                $product = wc_get_product($id);

                if (! $product instanceof \WC_Product) {
                    continue;
                }

                $offers = $product->is_type('variable') ? array_filter(array_map('wc_get_product', $product->get_children())) : [$product];

                foreach ($offers as $offer) {
                    // A switched off variation is not on sale.
                    if (! $offer instanceof \WC_Product || $offer->get_status() !== 'publish') {
                        continue;
                    }

                    $row = $this->row($offer);

                    if ($scope === 'incomplete' && $row['status'] !== Status::Incomplete->value) {
                        continue;
                    }

                    yield $row;
                }
            }

            $after = $ids === [] ? 0 : (int) end($ids);

            // Long reports would otherwise keep every product in memory.
            if (function_exists('wp_cache_flush_runtime')) {
                wp_cache_flush_runtime();
            }
        } while (count($ids) === self::BATCH);
    }

    /**
     * @return Row
     */
    public function row(\WC_Product $product): array
    {
        $indexed = $this->index->read($product->get_id());
        $sheet = $this->sheets->for($product);
        $ids = [];
        $parties = [];

        foreach ($sheet['identifiers'] ?? [] as $identifier) {
            $ids[(string) $identifier['key']] = (string) $identifier['value'];
        }

        foreach ($sheet['parties'] ?? [] as $party) {
            $parties[(string) $party['role']] = [
                'name' => trim((string) $party['name'] . ((string) ($party['trade_name'] ?? '') !== '' ? ' (' . $party['trade_name'] . ')' : '')),
                'address' => implode(', ', array_map('strval', (array) $party['address'])),
                'email' => (string) ($party['email'] ?? ''),
                'contact_url' => (string) ($party['contact_url'] ?? ''),
                'phone' => (string) ($party['phone'] ?? ''),
            ];
        }

        $status = $sheet === null ? Status::Excluded : $indexed['status'] ?? null;
        $seller = Sellers::of($product->get_id());

        return [
            'id' => $product->get_id(),
            'parent_id' => $product->get_parent_id(),
            'name' => wp_specialchars_decode($product->get_name(), ENT_QUOTES),
            'sku' => (string) $product->get_sku(),
            'seller' => $seller > 0 ? Sellers::name($seller) : '',
            'url' => (string) get_permalink($product->get_id()),
            'status' => $status->value ?? '',
            'missing' => array_map([Labels::class, 'gap'], $sheet === null ? [] : $indexed['gaps'] ?? []),
            'model' => $ids['model'] ?? '',
            'gtin' => $ids['gtin'] ?? '',
            'mpn' => $ids['mpn'] ?? '',
            'parties' => $parties,
            'warnings' => trim(html_entity_decode(wp_strip_all_tags(str_replace(['<br>', '<br />', '</p>', '</li>'], "\n", (string) ($sheet['warnings'] ?? ''))), ENT_QUOTES, 'UTF-8')),
            'no_warnings' => (bool) ($sheet['no_warnings'] ?? false),
            'pictograms' => array_map(static fn(array $p): string => (string) $p['code'], $sheet['pictograms'] ?? []),
            'documents' => array_map(static fn(array $d): array => ['title' => (string) $d['title'], 'url' => (string) $d['url']], $sheet['documents'] ?? []),
        ];
    }

    public static function statusLabel(string $status): string
    {
        return match (Status::tryFrom($status)) {
            Status::Complete => __('Complete', 'fluko-gpsr-for-woocommerce'),
            Status::Incomplete => __('Incomplete', 'fluko-gpsr-for-woocommerce'),
            Status::Excluded => __('Outside GPSR', 'fluko-gpsr-for-woocommerce'),
            null => __('Not checked yet', 'fluko-gpsr-for-woocommerce'),
        };
    }

    /**
     * @return list<PartyRole>
     */
    public static function roles(): array
    {
        return PartyRole::cases();
    }

    /**
     * @return list<int>
     */
    private function nextIds(int $after, string $scope): array
    {
        global $wpdb;

        $where = $scope === 'incomplete'
            ? $wpdb->prepare(" AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} s WHERE s.post_id = p.ID AND s.meta_key = %s AND s.meta_value = %s)", CompletenessIndex::STATUS_META, Status::Incomplete->value)
            : '';

        // Only published products are offers on the market. Drafts and
        // private products stay on the overview, where gaps get fixed
        // before they go live.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- paging by ID, $where is prepared above.
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type = 'product' AND p.post_status = 'publish' AND p.ID > %d{$where} ORDER BY p.ID ASC LIMIT %d",
            $after,
            self::BATCH,
        ));
        // phpcs:enable

        return array_values(array_map('intval', is_array($ids) ? $ids : []));
    }
}
