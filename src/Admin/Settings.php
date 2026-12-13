<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

defined('ABSPATH') || exit;

/**
 * Single source of truth for stored options: defaults live here, and every
 * value passes through sanitize before it reaches the database.
 */
final class Settings
{
    public const OPTION = 'fluko_gpsr_options';

    public const PLACEMENTS = ['block', 'summary', 'tab', 'none'];

    public const STYLES = ['theme', 'brand', 'none'];

    public const SCHEDULES = ['weekly', 'daily', 'off'];

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            // The product name stands for the type of Article 19(c), for
            // shops that put the model into the name.
            'name_as_type' => false,
            // Where the product page shows the safety block: block under the
            // summary, summary after the cart button, tab, or none for
            // shops that place the block or shortcode themselves.
            'placement' => 'block',
            // theme follows the theme, brand is the Fluko look, none loads no CSS.
            'style' => 'theme',
            // Keeps the block out of search result snippets.
            'nosnippet' => false,
            // How often the whole catalogue is checked again and new gaps
            // are reported by email: weekly, daily or off.
            'check_schedule' => 'weekly',
            // Where the report goes, comma separated; empty means the site
            // admin email.
            'check_email' => '',
            'delete_data' => false,
            // A link to the EU page on the legal guarantee of conformity on
            // product pages, before the order button and in order emails
            // (Directive 2011/83, Article 6(1)(l) as amended by 2024/825).
            'guarantee_notice' => true,
            // How waste batteries come back, shown with products that have
            // a battery; empty uses the plugin's own text.
            'battery_text' => '',
            // Google for WooCommerce sends the safety data as product_detail
            // and document_link when it syncs a product.
            'feeds_google' => true,
            // The type or model goes to Google as MPN when the product has none.
            'feeds_mpn' => false,
            // Final values in product meta, for feed plugins that read
            // custom fields only.
            'feeds_meta' => false,
        ];
    }

    /**
     * @param mixed $input Raw submitted value.
     *
     * @return array<string, mixed>
     */
    public static function sanitize($input): array
    {
        $input = is_array($input) ? $input : [];
        $clean = self::defaults();

        $clean['name_as_type'] = ! empty($input['name_as_type']);
        $clean['placement'] = in_array($input['placement'] ?? null, self::PLACEMENTS, true) ? $input['placement'] : 'block';
        $clean['style'] = in_array($input['style'] ?? null, self::STYLES, true) ? $input['style'] : 'theme';
        $clean['nosnippet'] = ! empty($input['nosnippet']);
        $clean['check_schedule'] = in_array($input['check_schedule'] ?? null, self::SCHEDULES, true) ? $input['check_schedule'] : 'weekly';
        $clean['check_email'] = implode(', ', self::emails((string) ($input['check_email'] ?? '')));
        $clean['delete_data'] = ! empty($input['delete_data']);
        $clean['guarantee_notice'] = ! empty($input['guarantee_notice']);
        $clean['battery_text'] = \Fluko\Gpsr\Admin\FieldInput::warnings($input['battery_text'] ?? '');
        $clean['feeds_google'] = ! empty($input['feeds_google']);
        $clean['feeds_mpn'] = ! empty($input['feeds_mpn']);
        $clean['feeds_meta'] = ! empty($input['feeds_meta']);

        return $clean;
    }

    /**
     * Valid addresses out of a comma separated list; invalid ones are dropped.
     *
     * @return list<string>
     */
    public static function emails(string $list): array
    {
        $emails = array_filter(array_map(static fn(string $email): string => sanitize_email(trim($email)), explode(',', $list)), static fn(string $email): bool => is_email($email) !== false);

        return array_values(array_unique($emails));
    }

    /**
     * Who gets the gap report.
     *
     * @return list<string>
     */
    public static function checkRecipients(): array
    {
        $emails = self::emails((string) self::all()['check_email']);

        return $emails !== [] ? $emails : self::emails((string) get_option('admin_email'));
    }

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        $stored = get_option(self::OPTION, []);

        return array_merge(self::defaults(), is_array($stored) ? $stored : []);
    }
}
