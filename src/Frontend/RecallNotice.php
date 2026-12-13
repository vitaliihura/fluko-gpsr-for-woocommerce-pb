<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Frontend;

use Fluko\Gpsr\Domain\Recall;
use Fluko\Gpsr\Infrastructure\Catalog\ProductSafety;

defined('ABSPATH') || exit;

/**
 * The recall notice in the structure of the template in the Annex to
 * Implementing Regulation (EU) 2024/1435: headline, what is recalled, why
 * it is dangerous, what to do, remedies, contact. One template serves the
 * recalls page, the product page and the email.
 *
 * @phpstan-type NoticeData array{id: int, headline: string, lead: string, date: string, image: string, products: list<string>, brands: list<string>, batches: list<string>, id_location: string, sold: string, hazard: string, stop: string, action: string, remedies: list<string>, remedy_note: string, free: string, contact: string, contact_url: string, ordered: bool, share: string}
 */
final class RecallNotice
{
    public function __construct(private readonly TemplateLoader $templates) {}

    /**
     * @param string $context page, product or email.
     * @param string $intro   Text above the notice, for the email.
     */
    public function render(Recall $recall, string $context = 'page', string $intro = ''): string
    {
        return $this->templates->render('recall-notice', [
            'notice' => self::data($recall),
            'context' => $context,
            'intro' => $intro,
        ]);
    }

    /**
     * @return NoticeData
     */
    public static function data(Recall $recall): array
    {
        $products = array_values(array_filter(array_map('wc_get_product', $recall->products)));
        $names = [];
        $brands = [];
        $image = '';

        foreach ($products as $product) {
            if (! $product instanceof \WC_Product) {
                continue;
            }

            $names[] = wp_strip_all_tags($product->get_name());
            $parent = $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id();
            $terms = taxonomy_exists(ProductSafety::BRAND_TAXONOMY) ? get_the_terms($parent, ProductSafety::BRAND_TAXONOMY) : false;

            foreach (is_array($terms) ? $terms : [] as $term) {
                $brands[$term->term_id] = $term->name;
            }

            if ($image === '' && $product->get_image_id() !== '' && (int) $product->get_image_id() > 0) {
                $image = (string) wp_get_attachment_image_url((int) $product->get_image_id(), 'woocommerce_thumbnail');
            }
        }

        $remedies = [
            'repair' => __('Repair', 'fluko-gpsr-for-woocommerce'),
            'replacement' => __('Replacement', 'fluko-gpsr-for-woocommerce'),
            'refund' => __('Refund of at least the price you paid', 'fluko-gpsr-for-woocommerce'),
        ];
        $contact = $recall->contact;
        $contactUrl = match (true) {
            is_email($contact) !== false => 'mailto:' . $contact,
            preg_match('#^https?://#i', $contact) === 1 => $contact,
            preg_match('/^\+?[\d\s\-()]{6,}$/', $contact) === 1 => 'tel:' . preg_replace('/[^\d+]/', '', $contact),
            default => '',
        };

        return [
            'id' => $recall->id,
            'headline' => __('Product safety recall', 'fluko-gpsr-for-woocommerce'),
            /* translators: 1: company name, 2: product name. */
            'lead' => sprintf(__('%1$s recalls %2$s', 'fluko-gpsr-for-woocommerce'), $recall->company, $recall->title),
            'date' => $recall->date !== '' ? (string) wp_date((string) get_option('date_format'), (int) strtotime($recall->date . ' 12:00:00')) : '',
            'image' => $image,
            'products' => array_values(array_unique($names)),
            'brands' => array_values($brands),
            'batches' => $recall->batches,
            'id_location' => $recall->idLocation,
            'sold' => self::sold($recall),
            'hazard' => $recall->hazard,
            'stop' => __('Stop using the product immediately.', 'fluko-gpsr-for-woocommerce'),
            'action' => $recall->action,
            'remedies' => array_values(array_map(static fn(string $key): string => $remedies[$key], $recall->remedies)),
            'remedy_note' => $recall->remedyNote,
            'free' => __('The remedy costs you nothing, shipping included. Bulky products are collected from you.', 'fluko-gpsr-for-woocommerce'),
            'contact' => $contact,
            'contact_url' => $contactUrl,
            'ordered' => $recall->ordered,
            'share' => __('Spread the news: tell your friends and family about this recall.', 'fluko-gpsr-for-woocommerce'),
        ];
    }

    /**
     * When, where and by whom the product was sold (Article 36(2)(b)(iii)).
     */
    private static function sold(Recall $recall): string
    {
        $format = (string) get_option('date_format');
        $day = static fn(string $date): string => (string) wp_date($format, (int) strtotime($date . ' 12:00:00'));
        $site = wp_parse_url(home_url(), PHP_URL_HOST);
        $where = is_string($site) && $site !== '' ? $site : home_url();

        return match (true) {
            /* translators: 1: first day, 2: last day, 3: company, 4: shop address. */
            $recall->soldFrom !== '' && $recall->soldTo !== '' => sprintf(__('Sold from %1$s to %2$s by %3$s at %4$s.', 'fluko-gpsr-for-woocommerce'), $day($recall->soldFrom), $day($recall->soldTo), $recall->company, $where),
            /* translators: 1: first day, 2: company, 3: shop address. */
            $recall->soldFrom !== '' => sprintf(__('Sold since %1$s by %2$s at %3$s.', 'fluko-gpsr-for-woocommerce'), $day($recall->soldFrom), $recall->company, $where),
            /* translators: 1: last day, 2: company, 3: shop address. */
            $recall->soldTo !== '' => sprintf(__('Sold until %1$s by %2$s at %3$s.', 'fluko-gpsr-for-woocommerce'), $day($recall->soldTo), $recall->company, $where),
            /* translators: 1: company, 2: shop address. */
            default => sprintf(__('Sold by %1$s at %2$s.', 'fluko-gpsr-for-woocommerce'), $recall->company, $where),
        };
    }
}
