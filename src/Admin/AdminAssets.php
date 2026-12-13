<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Kernel\Admin\AdminUi;
use Fluko\Gpsr\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Assets of the plugin page and of the core screens the plugin adds fields
 * to. The plugin page gets the Fluko kit; product and term screens only get
 * the small script for the document picker and keep the look of WordPress.
 */
final class AdminAssets
{
    public const HANDLE = 'fluko-gpsr-admin';
    public const PRODUCT_HANDLE = 'fluko-gpsr-product';

    public static function enqueuePage(PluginInfo $info, AdminUi $adminUi): void
    {
        $adminUi->enqueue();
        $asset = self::asset($info, 'admin');

        if (is_readable($info->dir() . 'assets/dist/admin.css')) {
            wp_enqueue_style(self::HANDLE, $info->url() . 'assets/dist/admin.css', [AdminUi::HANDLE], $asset['version']);
        }

        wp_enqueue_script(self::HANDLE, $info->url() . 'assets/dist/admin.js', $asset['dependencies'], $asset['version'], ['in_footer' => true]);
        wp_localize_script(self::HANDLE, 'flukoGpsrAdmin', [
            'confirmTrash' => __('Move this contact to the trash? Products that use it will show the gap until you restore or replace it.', 'fluko-gpsr-for-woocommerce'),
        ]);
    }

    public static function enqueueProduct(PluginInfo $info): void
    {
        $asset = self::asset($info, 'product');
        wp_enqueue_media();

        if (is_readable($info->dir() . 'assets/dist/product.css')) {
            wp_enqueue_style(self::PRODUCT_HANDLE, $info->url() . 'assets/dist/product.css', [], $asset['version']);
        }

        wp_enqueue_script(self::PRODUCT_HANDLE, $info->url() . 'assets/dist/product.js', $asset['dependencies'], $asset['version'], ['in_footer' => true]);
        wp_localize_script(self::PRODUCT_HANDLE, 'flukoGpsrProduct', [
            'title' => __('Safety documents', 'fluko-gpsr-for-woocommerce'),
            'button' => __('Use these files', 'fluko-gpsr-for-woocommerce'),
            'remove' => __('Remove', 'fluko-gpsr-for-woocommerce'),
        ]);
    }

    /**
     * Version and dependencies written by the build next to each bundle.
     *
     * @return array{dependencies: list<non-empty-string>, version: string}
     */
    private static function asset(PluginInfo $info, string $name): array
    {
        $file = $info->dir() . 'assets/dist/' . $name . '.asset.php';
        $asset = is_readable($file) ? require $file : [];

        return [
            'dependencies' => is_array($asset) && isset($asset['dependencies']) ? array_values(array_filter(array_map('strval', (array) $asset['dependencies']), static fn(string $d): bool => $d !== '')) : [],
            'version' => is_array($asset) && isset($asset['version']) ? (string) $asset['version'] : $info->version,
        ];
    }
}
