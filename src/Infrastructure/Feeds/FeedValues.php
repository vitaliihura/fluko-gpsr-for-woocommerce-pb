<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Feeds;

use Fluko\Gpsr\Frontend\SafetySheet;

defined('ABSPATH') || exit;

/**
 * The resolved product safety data as plain text for product feeds. Every
 * value comes from the inheritance resolver, so a product that takes its
 * manufacturer from the brand gets it in the feed as well.
 *
 * Google Merchant Center has no GPSR attributes of its own; the data goes
 * into product_detail under one section, and PDF documents into
 * document_link.
 *
 * @phpstan-import-type Sheet from SafetySheet
 * @phpstan-import-type PartyData from SafetySheet
 */
final class FeedValues
{
    /** Source names start with this, in every feed plugin. */
    public const SOURCE_PREFIX = 'fluko_gpsr_';

    /** Product meta of the computed values mode. */
    public const META_PREFIX = '_fluko_gpsr_feed_';

    public const HASH_META = '_fluko_gpsr_feed_hash';

    /** Google limits product_detail values to 1000 characters. */
    public const TEXT_LIMIT = 1000;

    /** Google takes up to five document links. */
    public const DOCUMENT_LIMIT = 5;

    public const KEYS = ['manufacturer', 'responsible_person', 'importer', 'model', 'pictograms', 'warnings', 'documents'];

    /**
     * Feed plugins ask for one value at a time, several per product in a
     * row; the last product is kept so its data is resolved once.
     *
     * @var array{id: int, values: array<string, string>|null}|null
     */
    private ?array $last = null;

    public function __construct(private readonly SafetySheet $sheets) {}

    /**
     * @return array<string, string>|null Null when the product is outside GPSR.
     */
    public function for(\WC_Product $product): ?array
    {
        $id = $product->get_id();

        if ($id > 0 && $this->last !== null && $this->last['id'] === $id) {
            return $this->last['values'];
        }

        $sheet = $this->sheets->for($product);
        $values = $sheet === null ? null : self::fromSheet($sheet, (string) $product->get_permalink());
        $this->last = ['id' => $id, 'values' => $values];

        return $values;
    }

    /**
     * One value, empty when the product is outside GPSR or has none.
     */
    public function value(\WC_Product $product, string $key): string
    {
        return $this->for($product)[$key] ?? '';
    }

    /**
     * Forgets the kept product, after its data changed in this request.
     */
    public function forget(): void
    {
        $this->last = null;
    }

    /**
     * @param Sheet $sheet
     *
     * @return array<string, string>
     */
    public static function fromSheet(array $sheet, string $url): array
    {
        $values = array_fill_keys(self::KEYS, '');

        foreach ($sheet['parties'] as $party) {
            if (array_key_exists($party['role'], $values)) {
                $values[$party['role']] = self::party($party);
            }
        }

        foreach ($sheet['identifiers'] as $row) {
            if ($row['key'] === 'model') {
                $values['model'] = $row['value'];
            }
        }

        $values['pictograms'] = implode(', ', array_column($sheet['pictograms'], 'code'));
        $values['warnings'] = self::limit(self::plain($sheet['warnings']), $url);
        $values['documents'] = implode(', ', array_column($sheet['documents'], 'url'));

        return $values;
    }

    /**
     * Name, postal address and contacts in one line.
     *
     * @param PartyData $party
     */
    public static function party(array $party): string
    {
        $parts = [$party['name']];

        if ($party['trade_name'] !== '' && $party['trade_name'] !== $party['name']) {
            $parts[] = $party['trade_name'];
        }

        $parts = [...$parts, ...$party['address'], $party['email'], $party['contact_url'], $party['phone']];

        return implode(', ', array_filter(array_map('trim', $parts), static fn(string $part): bool => $part !== ''));
    }

    /**
     * Rows of the Google product_detail attribute, one per filled value.
     *
     * @param array<string, string> $values
     *
     * @return list<array{sectionName: string, attributeName: string, attributeValue: string}>
     */
    public static function productDetails(array $values): array
    {
        $section = self::section();
        $rows = [];

        foreach (self::labels() as $key => $label) {
            // Document links go to their own attribute.
            if ($key === 'documents' || ($values[$key] ?? '') === '') {
                continue;
            }

            $rows[] = [
                'sectionName' => $section,
                'attributeName' => $label,
                'attributeValue' => self::cut($values[$key], self::TEXT_LIMIT),
            ];
        }

        return $rows;
    }

    /**
     * PDF documents for the Google document_link attribute: http or https,
     * ASCII only, at most five.
     *
     * @param array<string, string> $values
     *
     * @return list<string>
     */
    public static function documentLinks(array $values): array
    {
        $links = [];

        foreach (explode(', ', $values['documents'] ?? '') as $url) {
            $path = (string) wp_parse_url($url, PHP_URL_PATH);

            if (preg_match('#^https?://[\x21-\x7e]+$#i', $url) === 1 && str_ends_with(strtolower($path), '.pdf')) {
                $links[] = $url;
            }
        }

        return array_slice(array_values(array_unique($links)), 0, self::DOCUMENT_LIMIT);
    }

    /**
     * Source names and labels for the field mapping of feed plugins.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'manufacturer' => __('Manufacturer', 'fluko-gpsr-for-woocommerce'),
            'responsible_person' => __('EU responsible person', 'fluko-gpsr-for-woocommerce'),
            'importer' => __('Importer', 'fluko-gpsr-for-woocommerce'),
            'model' => __('Type or model', 'fluko-gpsr-for-woocommerce'),
            'pictograms' => __('Hazard pictograms', 'fluko-gpsr-for-woocommerce'),
            'warnings' => __('Warnings and safety information', 'fluko-gpsr-for-woocommerce'),
            'documents' => __('Safety documents', 'fluko-gpsr-for-woocommerce'),
        ];
    }

    public static function section(): string
    {
        return __('Product safety', 'fluko-gpsr-for-woocommerce');
    }

    /**
     * The key of a source name, or an empty string when the name is not ours.
     */
    public static function keyOf(string $source): string
    {
        $key = str_starts_with($source, self::SOURCE_PREFIX) ? substr($source, strlen(self::SOURCE_PREFIX)) : '';

        return in_array($key, self::KEYS, true) ? $key : '';
    }

    /**
     * The warnings as one line of text: block ends become a space, tags go.
     */
    public static function plain(string $html): string
    {
        $text = (string) preg_replace('#<(br|/p|/li|/ul|/ol)\b[^>]*>#i', ' ', $html);
        $text = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * A text over the Google limit ends with a link to the full text on
     * the product page.
     */
    public static function limit(string $text, string $url): string
    {
        if (mb_strlen($text) <= self::TEXT_LIMIT) {
            return $text;
        }

        /* translators: %s: product page URL. */
        $more = ' ' . sprintf(__('Full text: %s', 'fluko-gpsr-for-woocommerce'), $url);

        return self::cut($text, self::TEXT_LIMIT - mb_strlen($more)) . $more;
    }

    /**
     * Shortens at a word boundary and marks the cut with three dots.
     */
    public static function cut(string $text, int $limit): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        $short = mb_substr($text, 0, max(0, $limit - 3));
        $space = mb_strrpos($short, ' ');

        if ($space !== false && $space > $limit / 2) {
            $short = mb_substr($short, 0, $space);
        }

        return rtrim($short, " ,.;:") . '...';
    }
}
