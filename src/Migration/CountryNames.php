<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Migration;

defined('ABSPATH') || exit;

/**
 * Finds the ISO code for a country as people write it: a code, a name in the
 * site language or in English, an old car code in a postcode ("D-10115"), or
 * a common short form.
 */
final class CountryNames
{
    private const ALIASES = [
        'd' => 'DE', 'a' => 'AT', 'f' => 'FR', 'i' => 'IT', 'b' => 'BE', 'l' => 'LU', 'e' => 'ES', 'p' => 'PT', 's' => 'SE', 'n' => 'NO', 'h' => 'HU',
        'brd' => 'DE', 'holland' => 'NL', 'uk' => 'GB', 'england' => 'GB', 'great britain' => 'GB', 'usa' => 'US', 'u.s.a' => 'US',
        'united states of america' => 'US', 'prc' => 'CN', 'p.r. china' => 'CN', 'pr china' => 'CN', "people's republic of china" => 'CN',
        // German names: Germanized and German Market shops write addresses
        // in German whatever language the admin uses.
        'deutschland' => 'DE', 'österreich' => 'AT', 'oesterreich' => 'AT', 'schweiz' => 'CH', 'frankreich' => 'FR', 'italien' => 'IT',
        'spanien' => 'ES', 'niederlande' => 'NL', 'belgien' => 'BE', 'luxemburg' => 'LU', 'dänemark' => 'DK', 'daenemark' => 'DK',
        'schweden' => 'SE', 'norwegen' => 'NO', 'finnland' => 'FI', 'polen' => 'PL', 'tschechien' => 'CZ', 'slowakei' => 'SK',
        'ungarn' => 'HU', 'slowenien' => 'SI', 'kroatien' => 'HR', 'rumänien' => 'RO', 'rumaenien' => 'RO', 'bulgarien' => 'BG',
        'griechenland' => 'GR', 'zypern' => 'CY', 'irland' => 'IE', 'litauen' => 'LT', 'lettland' => 'LV', 'estland' => 'EE',
        'island' => 'IS', 'vereinigtes königreich' => 'GB', 'großbritannien' => 'GB', 'grossbritannien' => 'GB',
        'vereinigte staaten' => 'US', 'türkei' => 'TR', 'tuerkei' => 'TR', 'volksrepublik china' => 'CN', 'indien' => 'IN',
        'südkorea' => 'KR', 'suedkorea' => 'KR',
    ];

    /** @var array<string, string>|null */
    private ?array $names = null;

    public function __invoke(string $text): ?string
    {
        $key = mb_strtolower(trim($text, " \t\n\r\0\x0B.,;"));

        if ($key === '') {
            return null;
        }

        $names = $this->names();

        return $names[$key] ?? self::ALIASES[$key] ?? null;
    }

    /**
     * @return array<string, string> Lower-case code or name => code.
     */
    private function names(): array
    {
        if ($this->names !== null) {
            return $this->names;
        }

        $this->names = [];

        if (! function_exists('WC')) {
            return $this->names;
        }

        $lists = [WC()->countries->get_countries()];
        $file = WC()->plugin_path() . '/i18n/countries.php';

        if (is_readable($file) && switch_to_locale('en_US')) {
            $english = include $file;
            restore_previous_locale();
            $lists[] = is_array($english) ? $english : [];
        }

        foreach ($lists as $list) {
            foreach ($list as $code => $name) {
                $code = (string) $code;
                $this->names[mb_strtolower($code)] = $code;
                $this->names[mb_strtolower(html_entity_decode(wp_strip_all_tags((string) $name), ENT_QUOTES, 'UTF-8'))] = $code;
            }
        }

        return $this->names;
    }
}
