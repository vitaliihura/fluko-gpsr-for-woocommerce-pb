<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Marketplace;

use Fluko\Gpsr\Admin\FieldCatalog;
use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\Layer;
use Fluko\Gpsr\Domain\Level;
use Fluko\Gpsr\Infrastructure\Catalog\LayerStore;
use Fluko\Gpsr\Infrastructure\Directory\PartyRepository;
use Fluko\Gpsr\Infrastructure\Marketplace\Sellers;

defined('ABSPATH') || exit;

/**
 * Saves what a seller submits from a marketplace dashboard. The dashboards
 * check the product form itself, not the IDs inside the safety fields, so
 * the checks live here: the product is the seller's, the contacts are its
 * own or shared, the documents are files it uploaded. A value the shop set
 * before and the seller left as it was stays.
 */
final class SellerSave
{
    public function __construct(
        private readonly LayerStore $store,
        private readonly PartyRepository $parties,
    ) {}

    /**
     * Whether the user edits as a seller: shop managers keep the admin rules.
     */
    public static function restricted(int $userId): bool
    {
        return ! user_can($userId, 'manage_woocommerce') && Sellers::isSeller($userId);
    }

    /**
     * @param array<array-key, mixed> $raw Submitted values by field key, unslashed.
     *
     * @return bool False when the user may not edit the product.
     */
    public function saveProduct(int $productId, int $userId, array $raw): bool
    {
        $level = get_post_type($productId) === 'product_variation' ? Level::Variation : Level::Product;

        if (self::restricted($userId)) {
            if (! Sellers::owns($userId, $productId)) {
                return false;
            }
        } elseif (! user_can($userId, 'edit_product', $productId)) {
            return false;
        }

        $own = $this->store->post($productId, $level);
        $this->store->savePost($productId, $this->checked(FieldCatalog::fields($level), $raw, $userId, $own));

        return true;
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    public function saveDefaults(int $userId, array $raw): bool
    {
        if (! Sellers::isSeller($userId)) {
            return false;
        }

        $this->store->saveUser($userId, $this->checked(FieldCatalog::fields(Level::Seller), $raw, $userId, $this->store->user($userId)));

        return true;
    }

    /**
     * The submitted values, cleaned and limited to what the user may use.
     *
     * @param list<Field>             $fields
     * @param array<array-key, mixed> $raw
     *
     * @return array<string, int|string>
     */
    public function checked(array $fields, array $raw, int $userId, Layer $own): array
    {
        return $this->limit(FieldCatalog::values($fields, static fn(Field $field): mixed => $raw[$field->value] ?? ''), $userId, $own);
    }

    /**
     * Cleaned values with contacts and documents the user may not use
     * dropped. Shop managers keep everything.
     *
     * @param array<string, int|string> $values
     *
     * @return array<string, int|string>
     */
    public function limit(array $values, int $userId, Layer $own): array
    {
        if (! self::restricted($userId)) {
            return $values;
        }

        foreach ($values as $key => $value) {
            $field = Field::from($key);
            $kind = FieldCatalog::kind($field);

            if ($kind === FieldCatalog::PARTY) {
                $id = (int) $value;
                $kept = $id === (int) $own->get($field);

                if ($id > 0 && ! $kept && ! $this->parties->usableBy($id, $userId)) {
                    $values[$field->value] = 0;
                }
            } elseif ($kind === FieldCatalog::DOCUMENTS) {
                $before = (array) ($own->get($field) ?? []);
                $ids = array_filter(
                    array_map('intval', explode(',', (string) $value)),
                    static fn(int $id): bool => $id > 0 && (in_array($id, $before, true) || (int) get_post_field('post_author', $id) === $userId),
                );
                $values[$field->value] = implode(',', $ids);
            }
        }

        return $values;
    }
}
