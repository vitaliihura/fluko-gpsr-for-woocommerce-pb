<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * Splits a contact written as one block of text into the directory fields.
 *
 * Other plugins keep the manufacturer as free text: a name, a street, a
 * postcode with the city, a country, an email, a website, a phone, one per
 * line or separated by commas. The split is a best guess. Whatever does not
 * fit a field goes to the second address line, so nothing is lost, and the
 * migration report asks to check every contact made this way.
 */
final class AddressText
{
    private const LABEL = '/^(?:e-?mail|mail|tel\.?|telefon|telephone|phone|fon|mobil|mobile|web|website|webseite|internet|url|www)\s*[:.]?\s*/iu';

    /**
     * @param callable(string): ?string $country Returns the ISO code for a country name or code, null when the text is not a country.
     * @param string                    $name    The name when the source keeps it apart; the text then holds the address only.
     *
     * @return array{name: string, address_1: string, address_2: string, postcode: string, city: string, country: string, email: string, contact_url: string, phone: string}
     */
    public static function parse(string $text, callable $country, string $name = ''): array
    {
        $data = ['name' => '', 'address_1' => '', 'address_2' => '', 'postcode' => '', 'city' => '', 'country' => '', 'email' => '', 'contact_url' => '', 'phone' => ''];
        $rest = [];

        foreach (self::lines($text, $country) as $line) {
            if ($data['email'] === '' && preg_match('/[^\s<>@,;:]+@[^\s<>@,;]+\.[a-z]{2,}/iu', $line, $match) === 1) {
                $data['email'] = $match[0];
                $line = self::leftover(str_replace($match[0], '', $line));
            } elseif ($data['contact_url'] === '' && preg_match('#(?:https?://|www\.)[^\s<>,;]+#iu', $line, $match) === 1) {
                $data['contact_url'] = preg_match('#^https?://#i', $match[0]) === 1 ? $match[0] : 'https://' . $match[0];
                $line = self::leftover(str_replace($match[0], '', $line));
            } elseif ($data['phone'] === '' && preg_match('/^(?:(?:tel|telefon|telephone|phone|fon|mobil|mobile|t)\.?\s*[:.]?\s*)?(\+?[\d][\d\s()\/.-]{5,}\d)$/iu', $line, $match) === 1) {
                $data['phone'] = trim($match[1]);
                $line = '';
            } elseif (($code = $country($line)) !== null && ($data['country'] === '' || $data['country'] === $code)) {
                $data['country'] = $code;
                $line = '';
            } elseif ($data['postcode'] === '' && ($place = self::place($line)) !== null) {
                [$data['postcode'], $data['city'], $code] = $place;
                $data['country'] = $data['country'] !== '' ? $data['country'] : ($code !== '' ? ($country($code) ?? '') : '');
                $line = '';
            }

            if ($line !== '') {
                $rest[] = $line;
            }
        }

        if ($name !== '') {
            $data['name'] = trim($name);

            if ($rest !== [] && self::same($rest[0], $name)) {
                array_shift($rest);
            }
        } elseif ($rest !== []) {
            $data['name'] = (string) array_shift($rest);
        }

        $data['address_1'] = (string) array_shift($rest);
        $data['address_2'] = implode(', ', $rest);

        return $data;
    }

    /**
     * Lines of plain text. One long line with commas is split at them, and a
     * trailing country after a comma becomes a line of its own.
     *
     * @param callable(string): ?string $country
     *
     * @return list<string>
     */
    private static function lines(string $text, callable $country): array
    {
        $text = (string) preg_replace('#<br\s*/?>|</p>|</div>|</li>#i', "\n", $text);
        // The Domain layer stays free of WordPress, so no wp_strip_all_tags().
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- see above; script and style blocks do not occur in an address.
        $lines = [];

        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            $line = self::leftover($line);

            if ($line !== '') {
                $lines[] = $line;
            }
        }

        if (count($lines) === 1 && substr_count($lines[0], ',') >= 2) {
            $lines = array_map(self::leftover(...), explode(',', $lines[0]));
        }

        $split = [];

        foreach ($lines as $line) {
            $comma = strrpos($line, ',');

            if ($comma !== false && $country(trim(substr($line, $comma + 1))) !== null) {
                $split[] = self::leftover(substr($line, 0, $comma));
                $split[] = trim(substr($line, $comma + 1));
            } else {
                $split[] = $line;
            }
        }

        return array_values(array_filter($split, static fn(string $line): bool => $line !== ''));
    }

    /**
     * A postcode with the city: "10115 Berlin", "D-10115 Berlin",
     * "1015 AA Amsterdam", "SW1A 1AA London", "00-950 Warszawa".
     *
     * @return array{string, string, string}|null Postcode, city and the country prefix if any.
     */
    private static function place(string $line): ?array
    {
        $pattern = '/^(?:([A-Z]{1,2})[- ])?(\d{2}-\d{3}|\d{3}\s?\d{2}|\d{4}\s?[A-Z]{2}|[A-Z]{1,2}\d[A-Z\d]?\s?\d[A-Z]{2}|\d{4,5})\s+(\D.*)$/u';

        if (preg_match($pattern, $line, $match) !== 1) {
            return null;
        }

        return [$match[2], self::leftover($match[3]), $match[1]];
    }

    private static function leftover(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text), " \t\n\r\0\x0B,;:|");

        return trim((string) preg_replace(self::LABEL, '', $text)) === '' ? '' : $text;
    }

    private static function same(string $a, string $b): bool
    {
        $clean = static fn(string $text): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $text)));

        return $clean($a) === $clean($b);
    }
}
