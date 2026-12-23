<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Notifications;

use Fluko\Gpsr\Admin\Labels;
use Fluko\Gpsr\Admin\ProductList;
use Fluko\Gpsr\Admin\Settings;
use Fluko\Gpsr\Domain\Gap;
use Fluko\Gpsr\Infrastructure\Index\CatalogStats;
use Fluko\Gpsr\Infrastructure\Index\CompletenessIndex;
use Fluko\Gpsr\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Compares the index with what the last report covered and emails the
 * products that got new gaps. Each product remembers the gaps it was last
 * reported with, so a gap is reported once, and again only after it was
 * fixed and came back.
 */
final class GapNotice
{
    public const REPORTED_META = '_fluko_gpsr_reported';

    /** Products listed in the email; the rest are counted. */
    private const LISTED = 20;

    public function __construct(
        private readonly PluginInfo $info,
        private readonly CatalogStats $stats,
    ) {}

    /**
     * @return array{new: int, sent: bool}
     */
    public function send(): array
    {
        $new = $this->compare();

        if ($new === []) {
            return ['new' => 0, 'sent' => false];
        }

        $recipients = Settings::checkRecipients();

        if ($recipients === []) {
            return ['new' => count($new), 'sent' => false];
        }

        [$subject, $body] = $this->message($new);

        return ['new' => count($new), 'sent' => wp_mail($recipients, $subject, $body)];
    }

    /**
     * Products with gaps they were not reported with, and marks them as
     * reported.
     *
     * @return array<int, list<Gap>> Product ID => the new gaps.
     */
    public function compare(): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one pass over the index after a full recount.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.ID AS id, g.meta_value AS gaps, r.meta_value AS reported FROM {$wpdb->posts} p
            INNER JOIN {$wpdb->postmeta} g ON g.post_id = p.ID AND g.meta_key = %s
            LEFT JOIN {$wpdb->postmeta} r ON r.post_id = p.ID AND r.meta_key = %s
            WHERE p.post_type = 'product' AND p.post_status NOT IN ('trash', 'auto-draft')
            ORDER BY p.ID ASC",
            CompletenessIndex::GAPS_META,
            self::REPORTED_META,
        ), ARRAY_A);

        $new = [];
        $current = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $id = (int) $row['id'];
            $gaps = self::codes((string) $row['gaps']);
            $reported = self::codes((string) ($row['reported'] ?? ''));
            $current[$id] = true;
            $added = array_values(array_diff($gaps, $reported));

            if ($added !== []) {
                $new[$id] = array_values(array_filter(array_map(static fn(string $code): ?Gap => Gap::tryFrom($code), $added)));
            }

            if ($gaps !== $reported) {
                update_post_meta($id, self::REPORTED_META, implode(',', $gaps));
            }
        }

        // A product without gaps forgets them, so they count as new if they come back.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a short list of fixed products.
        $fixed = $wpdb->get_col($wpdb->prepare("SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", self::REPORTED_META));

        foreach (is_array($fixed) ? $fixed : [] as $id) {
            $id = (int) $id;

            if ($id > 0 && ! isset($current[$id])) {
                delete_post_meta($id, self::REPORTED_META);
            }
        }

        return $new;
    }

    /**
     * @param array<int, list<Gap>> $new
     *
     * @return array{0: string, 1: string}
     */
    public function message(array $new): array
    {
        $site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $count = count($new);
        $counts = $this->stats->counts();
        $subject = sprintf(
            /* translators: 1: site name, 2: number of products. */
            _n('[%1$s] Product safety: %2$d product with new gaps', '[%1$s] Product safety: %2$d products with new gaps', $count, 'fluko-gpsr-for-woocommerce'),
            $site,
            $count,
        );
        $lines = [];

        foreach (array_slice($new, 0, self::LISTED, true) as $id => $gaps) {
            $product = wc_get_product($id);
            $name = $product instanceof \WC_Product ? wp_specialchars_decode($product->get_name(), ENT_QUOTES) : '#' . $id;
            $sku = $product instanceof \WC_Product ? (string) $product->get_sku() : '';
            $lines[] = sprintf(
                "- %s%s: %s\n  %s",
                $name,
                $sku !== '' ? ' (' . $sku . ')' : '',
                implode(', ', array_map([Labels::class, 'gap'], $gaps)),
                admin_url('post.php?post=' . $id . '&action=edit'),
            );
        }

        if ($count > self::LISTED) {
            /* translators: %d: number of products not listed. */
            $lines[] = sprintf(_n('and %d more product', 'and %d more products', $count - self::LISTED, 'fluko-gpsr-for-woocommerce'), $count - self::LISTED);
        }

        $body = implode("\n\n", [
            sprintf(
                /* translators: %d: number of products. */
                _n('The scheduled product safety check found new gaps in %d product:', 'The scheduled product safety check found new gaps in %d products:', $count, 'fluko-gpsr-for-woocommerce'),
                $count,
            ),
            implode("\n", $lines),
            sprintf(
                /* translators: 1: products with gaps, 2: products in the catalogue. */
                __('Products with gaps in total: %1$d of %2$d.', 'fluko-gpsr-for-woocommerce'),
                $counts['incomplete'],
                $counts['total'],
            ),
            /* translators: %s: link to the list of products with gaps. */
            sprintf(__('All products with gaps: %s', 'fluko-gpsr-for-woocommerce'), ProductList::url()),
            /* translators: 1: plugin name, 2: link to the settings. */
            sprintf(__('Sent by %1$s. Change the schedule or the recipients: %2$s', 'fluko-gpsr-for-woocommerce'), $this->info->name, $this->info->settingsUrl('settings') . '#checks'),
        ]);

        return [$subject, $body];
    }

    /**
     * @return list<string> Sorted gap codes.
     */
    private static function codes(string $value): array
    {
        $codes = array_values(array_unique(array_filter(array_map('trim', explode(',', $value)))));
        sort($codes);

        return $codes;
    }
}
