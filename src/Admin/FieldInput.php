<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

defined('ABSPATH') || exit;

/**
 * Sanitising of the submitted product safety values, shared by the product,
 * variation, term and settings forms.
 */
final class FieldInput
{
    /**
     * Warnings keep line breaks and simple formatting: lists and bold text
     * are common on safety labels.
     */
    public static function warnings(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        return trim(wp_kses($value, [
            'strong' => [],
            'b' => [],
            'em' => [],
            'i' => [],
            'br' => [],
            'p' => [],
            'ul' => [],
            'ol' => [],
            'li' => [],
        ]));
    }

    public static function text(mixed $value): string
    {
        return is_string($value) ? sanitize_text_field($value) : '';
    }

    /**
     * A yes, no or inherit select.
     */
    public static function flag(mixed $value): string
    {
        return $value === 'yes' || $value === 'no' ? $value : '';
    }

    public static function id(mixed $value): int
    {
        return is_scalar($value) ? absint($value) : 0;
    }

    /**
     * Attachment IDs as the picker submits them: "12,15".
     */
    public static function ids(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $ids = array_filter(array_map('absint', explode(',', $value)), static fn(int $id): bool => $id > 0 && get_post_type($id) === 'attachment');

        return implode(',', array_unique($ids));
    }

    /**
     * Pictogram checkboxes as submitted: ["2", "7"] becomes "2,7".
     */
    public static function pictograms(mixed $value): string
    {
        $numbers = \Fluko\Gpsr\Domain\Field::Pictograms->normalize(is_array($value) ? array_map(static fn($v): string => is_scalar($v) ? (string) $v : '', $value) : $value);

        return $numbers === null ? '' : implode(',', (array) $numbers);
    }
}
