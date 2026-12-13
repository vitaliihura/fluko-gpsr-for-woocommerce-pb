<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Marketplace;

defined('ABSPATH') || exit;

/**
 * Marketplace sellers of Dokan, WCFM and WC Vendors. All three keep the
 * seller as the author of the product post.
 */
final class Sellers
{
    /** @var array<int, bool> */
    private static array $sellers = [];

    public static function active(): bool
    {
        /**
         * Whether a marketplace runs on the shop. Other marketplaces turn
         * the seller level on here and name their sellers with
         * fluko_gpsr_is_seller.
         *
         * @param bool $active
         */
        return (bool) apply_filters('fluko_gpsr_marketplace_active', function_exists('dokan_is_user_seller') || function_exists('wcfm_is_vendor') || class_exists('WCV_Vendors'));
    }

    public static function isSeller(int $userId): bool
    {
        if ($userId <= 0 || ! self::active()) {
            return false;
        }

        if (! array_key_exists($userId, self::$sellers)) {
            $seller = (function_exists('dokan_is_user_seller') && dokan_is_user_seller($userId))
                || (function_exists('wcfm_is_vendor') && wcfm_is_vendor($userId))
                || (class_exists('WCV_Vendors') && \WCV_Vendors::is_vendor($userId));

            /**
             * Whether a user is a marketplace seller with defaults of its own.
             *
             * @param bool $seller
             * @param int  $userId
             */
            self::$sellers[$userId] = (bool) apply_filters('fluko_gpsr_is_seller', $seller, $userId);
        }

        return self::$sellers[$userId];
    }

    /**
     * The seller of a product or variation, 0 when an admin or shop manager
     * owns it or no marketplace is active.
     */
    public static function of(int $productId): int
    {
        if (! self::active() || $productId <= 0) {
            return 0;
        }

        $postId = get_post_type($productId) === 'product_variation' ? (int) wp_get_post_parent_id($productId) : $productId;
        $author = (int) get_post_field('post_author', $postId);

        return self::isSeller($author) ? $author : 0;
    }

    /**
     * Whether the user may edit the safety data of the product: its own
     * product, or a variation of one.
     */
    public static function owns(int $userId, int $productId): bool
    {
        return $userId > 0 && self::of($productId) === $userId;
    }

    /**
     * The store name the marketplace shows, the display name otherwise.
     */
    public static function name(int $userId): string
    {
        $name = '';

        if (function_exists('dokan_get_store_info')) {
            $info = dokan_get_store_info($userId);
            $name = is_array($info) ? (string) ($info['store_name'] ?? '') : '';
        }

        if ($name === '' && function_exists('wcfm_get_vendor_store_name')) {
            $name = wp_strip_all_tags((string) wcfm_get_vendor_store_name($userId));
        }

        if ($name === '' && class_exists('WCV_Vendors')) {
            $name = (string) \WCV_Vendors::get_vendor_shop_name($userId);
        }

        if ($name === '') {
            $user = get_userdata($userId);
            $name = $user instanceof \WP_User ? $user->display_name : '#' . $userId;
        }

        return $name;
    }

    /**
     * Forgets who is a seller, after roles change in this request.
     */
    public static function forget(): void
    {
        self::$sellers = [];
    }
}
