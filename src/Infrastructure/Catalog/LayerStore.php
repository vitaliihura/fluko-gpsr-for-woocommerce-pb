<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Catalog;

use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\Layer;
use Fluko\Gpsr\Domain\Level;

defined('ABSPATH') || exit;

/**
 * Where each level keeps its values: post meta on products and variations,
 * term meta on categories and brands, user meta on marketplace sellers, one
 * option for the store.
 *
 * Every field is a separate meta key with a plain value, so the WooCommerce
 * CSV importer, multilingual plugins and other tools can read and write it.
 * A missing key means "inherit".
 */
final class LayerStore
{
    public const PREFIX = '_fluko_gpsr_';
    public const STORE_OPTION = 'fluko_gpsr_defaults';

    public static function metaKey(Field $field): string
    {
        return self::PREFIX . $field->value;
    }

    public function post(int $postId, Level $level): Layer
    {
        return new Layer($level, $postId, $this->read(static fn(string $key) => get_post_meta($postId, $key, true)));
    }

    public function term(int $termId, Level $level): Layer
    {
        return new Layer($level, $termId, $this->read(static fn(string $key) => get_term_meta($termId, $key, true)));
    }

    /**
     * Defaults a marketplace seller sets for all of its products.
     */
    public function user(int $userId): Layer
    {
        return new Layer(Level::Seller, $userId, $this->read(static fn(string $key) => get_user_meta($userId, $key, true)));
    }

    /**
     * @param array<string, mixed> $values
     */
    public function saveUser(int $userId, array $values): void
    {
        // WordPress keeps no meta for id 0 and ignores such calls anyway.
        if ($userId < 1) {
            return;
        }

        $this->write($values, static function (string $key, ?string $value) use ($userId): void {
            $value === null ? delete_user_meta($userId, $key) : update_user_meta($userId, $key, wp_slash($value));
        });
    }

    public function store(): Layer
    {
        $stored = get_option(self::STORE_OPTION, []);

        return new Layer(Level::Store, 0, is_array($stored) ? $stored : []);
    }

    /**
     * @param array<string, mixed> $values Keyed by Field value; an empty value removes the field.
     */
    public function savePost(int $postId, array $values): void
    {
        // WordPress keeps no meta for id 0 and ignores such calls anyway.
        if ($postId < 1) {
            return;
        }

        $this->write($values, static function (string $key, ?string $value) use ($postId): void {
            $value === null ? delete_post_meta($postId, $key) : update_post_meta($postId, $key, wp_slash($value));
        });
    }

    /**
     * @param array<string, mixed> $values
     */
    public function saveTerm(int $termId, array $values): void
    {
        // WordPress keeps no meta for id 0 and ignores such calls anyway.
        if ($termId < 1) {
            return;
        }

        $this->write($values, static function (string $key, ?string $value) use ($termId): void {
            $value === null ? delete_term_meta($termId, $key) : update_term_meta($termId, $key, wp_slash($value));
        });
    }

    /**
     * @param array<string, mixed> $values
     */
    public function saveStore(array $values): void
    {
        $stored = $this->store()->values();

        foreach (Field::cases() as $field) {
            if (! array_key_exists($field->value, $values)) {
                continue;
            }

            $value = self::encode($field, $values[$field->value]);

            if ($value === null) {
                unset($stored[$field->value]);
            } else {
                $stored[$field->value] = $value;
            }
        }

        update_option(self::STORE_OPTION, $stored, true);
    }

    /**
     * @param callable(string): mixed $get
     *
     * @return array<string, mixed>
     */
    private function read(callable $get): array
    {
        $values = [];

        foreach (Field::cases() as $field) {
            $values[$field->value] = $get(self::metaKey($field));
        }

        return $values;
    }

    /**
     * @param array<string, mixed>                $values
     * @param callable(string, string|null): void $put
     */
    private function write(array $values, callable $put): void
    {
        foreach (Field::cases() as $field) {
            if (array_key_exists($field->value, $values)) {
                $put(self::metaKey($field), self::encode($field, $values[$field->value]));
            }
        }
    }

    /**
     * The stored form: IDs as digits, flags as yes or no, documents as a
     * comma separated list of attachment IDs.
     */
    public static function encode(Field $field, mixed $value): ?string
    {
        $normalized = $field->normalize($value);

        return match (true) {
            $normalized === null => null,
            is_bool($normalized) => $normalized ? 'yes' : 'no',
            is_array($normalized) => implode(',', $normalized),
            default => (string) $normalized,
        };
    }
}
