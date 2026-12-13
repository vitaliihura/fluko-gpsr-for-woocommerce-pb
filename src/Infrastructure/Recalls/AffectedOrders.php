<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Recalls;

use Fluko\Gpsr\Domain\Recall;
use Fluko\Gpsr\Infrastructure\WooCommerce\OrderBatch;

defined('ABSPATH') || exit;

/**
 * Order lines a recall reaches: paid orders in the sales period with a
 * recalled product, and a recalled batch or none recorded. Article 35(1)
 * asks to notify every affected buyer the shop can identify.
 *
 * @phpstan-type Line array{order_id: int, number: string, date: string, email: string, name: string, phone: string, country: string, product: string, batch: string, quantity: int, certain: bool}
 */
final class AffectedOrders
{
    /** Orders whose goods went or are going out to the buyer. */
    public const STATUSES = ['wc-processing', 'wc-completed', 'wc-on-hold'];

    /**
     * @return list<Line>
     */
    public function lines(Recall $recall): array
    {
        $lines = [];

        foreach ($this->orderIds($recall) as $id) {
            $order = wc_get_order($id);

            if ($order instanceof \WC_Order) {
                array_push($lines, ...self::linesOf($recall, $order));
            }
        }

        return $lines;
    }

    /**
     * Paid orders in the sales period with a line of a recalled product,
     * found in the order item tables, so only those orders are loaded.
     * Both order storages keep line items in the same tables.
     *
     * @return list<int>
     */
    public function orderIds(Recall $recall): array
    {
        global $wpdb;

        if ($recall->products === []) {
            return [];
        }

        $hpos = class_exists(\Automattic\WooCommerce\Utilities\OrderUtil::class) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        [$table, $idColumn, $statusColumn, $dateColumn, $typeColumn] = $hpos
            ? [$wpdb->prefix . 'wc_orders', 'id', 'status', 'date_created_gmt', 'type']
            : [$wpdb->posts, 'ID', 'post_status', 'post_date_gmt', 'post_type'];
        $products = implode(',', array_map('intval', $recall->products));
        $statuses = "'" . implode("','", array_map('esc_sql', self::STATUSES)) . "'";
        $where = '';

        if ($recall->soldFrom !== '') {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the column name comes from the code.
            $where .= $wpdb->prepare(" AND o.{$dateColumn} >= %s", gmdate('Y-m-d H:i:s', self::at($recall->soldFrom, '00:00:00')));
        }

        if ($recall->soldTo !== '') {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the column name comes from the code.
            $where .= $wpdb->prepare(" AND o.{$dateColumn} <= %s", gmdate('Y-m-d H:i:s', self::at($recall->soldTo, '23:59:59')));
        }

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- table and column names come from the code, IDs are cast to int, dates are prepared above.
        $ids = $wpdb->get_col(
            "SELECT DISTINCT oi.order_id FROM {$wpdb->prefix}woocommerce_order_items oi
            INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta im ON im.order_item_id = oi.order_item_id
            INNER JOIN {$table} o ON o.{$idColumn} = oi.order_id
            WHERE oi.order_item_type = 'line_item'
            AND im.meta_key IN ('_product_id', '_variation_id') AND im.meta_value IN ({$products})
            AND o.{$typeColumn} = 'shop_order' AND o.{$statusColumn} IN ({$statuses}){$where}
            ORDER BY oi.order_id ASC",
        );
        // phpcs:enable

        return array_values(array_map('intval', is_array($ids) ? $ids : []));
    }

    /**
     * Lines grouped by order: one notice per order.
     *
     * @param list<Line> $lines
     *
     * @return array<int, list<Line>>
     */
    public static function byOrder(array $lines): array
    {
        $orders = [];

        foreach ($lines as $line) {
            $orders[$line['order_id']][] = $line;
        }

        return $orders;
    }

    /**
     * Units sold per country, for the report to the authorities.
     *
     * @param list<Line> $lines
     *
     * @return array<string, int> Country code => units, most first.
     */
    public static function byCountry(array $lines): array
    {
        $countries = [];

        foreach ($lines as $line) {
            $code = $line['country'] !== '' ? $line['country'] : '--';
            $countries[$code] = ($countries[$code] ?? 0) + $line['quantity'];
        }

        arsort($countries);

        return $countries;
    }

    /**
     * The recalled lines of one order.
     *
     * @return list<Line>
     */
    public static function linesOf(Recall $recall, \WC_Order $order): array
    {
        $lines = [];

        foreach ($order->get_items() as $item) {
            if (! $item instanceof \WC_Order_Item_Product) {
                continue;
            }

            $variation = $item->get_variation_id();
            $product = $item->get_product_id();
            $covered = $variation > 0 ? $recall->covers($variation, $product) : $recall->covers($product);
            $batch = (string) $item->get_meta(OrderBatch::META);

            if (! $covered || ! $recall->coversBatch($batch)) {
                continue;
            }

            $created = $order->get_date_created();
            $lines[] = [
                'order_id' => $order->get_id(),
                'number' => (string) $order->get_order_number(),
                'date' => $created !== null ? $created->date('Y-m-d') : '',
                'email' => (string) $order->get_billing_email(),
                'name' => trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
                'phone' => (string) $order->get_billing_phone(),
                'country' => (string) ($order->get_shipping_country() !== '' ? $order->get_shipping_country() : $order->get_billing_country()),
                'product' => $item->get_name(),
                'batch' => $batch,
                'quantity' => (int) $item->get_quantity(),
                'certain' => $recall->batches === [] || $batch !== '',
            ];
        }

        return $lines;
    }

    private static function at(string $date, string $time): int
    {
        return (new \DateTimeImmutable($date . ' ' . $time, wp_timezone()))->getTimestamp();
    }
}
