<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Frontend;

use Fluko\Gpsr\Admin\Settings;

defined('ABSPATH') || exit;

/**
 * Links and texts that go with the durability, repair and battery data:
 * the EU pages on guarantees and the waste battery notice.
 */
final class Guarantee
{
    /** The EU page the durability label points to, one address for all languages. */
    public const DURABILITY_URL = 'https://europa.eu/youreurope/commercial-guarantee-durability/index.htm';

    /** Official EU languages with their own Your Europe page. */
    private const LANGUAGES = ['bg', 'cs', 'da', 'de', 'el', 'en', 'es', 'et', 'fi', 'fr', 'ga', 'hr', 'hu', 'it', 'lt', 'lv', 'mt', 'nl', 'pl', 'pt', 'ro', 'sk', 'sl', 'sv'];

    /**
     * The Your Europe page on the legal guarantee in the language of the
     * site, English for languages the EU does not publish in. Empty when the
     * store turned the notice off.
     */
    public static function noticeUrl(): string
    {
        if (empty(Settings::all()['guarantee_notice'])) {
            return '';
        }

        $language = strtolower(substr(determine_locale(), 0, 2));
        $language = in_array($language, self::LANGUAGES, true) ? $language : 'en';

        /**
         * Filters the address of the legal guarantee notice.
         *
         * @param string $url      Your Europe page in the site language.
         * @param string $language Two letter language code used.
         */
        return (string) apply_filters('fluko_gpsr_guarantee_notice_url', 'https://europa.eu/youreurope/citizens/consumers/shopping/guarantees/index_' . $language . '.htm', $language);
    }

    /**
     * How a buyer returns waste batteries: the store's own text or the
     * plugin's default (Regulation 2023/1542, Articles 62 and 74).
     */
    public static function batteryText(): string
    {
        $text = (string) Settings::all()['battery_text'];

        return $text !== '' ? $text : __('Waste batteries do not belong in household waste. You can return them free of charge to a collection point or to us.', 'fluko-gpsr-for-woocommerce');
    }
}
