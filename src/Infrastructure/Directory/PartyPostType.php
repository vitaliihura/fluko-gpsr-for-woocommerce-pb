<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Directory;

use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Directory records live in a hidden post type: export, multilingual plugins
 * and backups handle posts without extra work, and a record keeps its ID
 * when it is renamed. The plugin screens edit them, the generic post screens
 * stay hidden.
 */
final class PartyPostType implements Module
{
    public const POST_TYPE = 'fluko_gpsr_party';

    public function __construct(private readonly Hooks $hooks) {}

    public function register(): void
    {
        $this->hooks->action('init', [$this, 'registerType']);
    }

    public function registerType(): void
    {
        $capability = 'manage_woocommerce';

        register_post_type(self::POST_TYPE, [
            'labels' => [
                'name' => __('Product safety contacts', 'fluko-gpsr-for-woocommerce'),
                'singular_name' => __('Product safety contact', 'fluko-gpsr-for-woocommerce'),
            ],
            'public' => false,
            'show_ui' => false,
            'show_in_rest' => false,
            'rewrite' => false,
            'query_var' => false,
            'can_export' => true,
            'delete_with_user' => false,
            'supports' => ['title'],
            'map_meta_cap' => false,
            'capabilities' => [
                'edit_post' => $capability,
                'read_post' => $capability,
                'delete_post' => $capability,
                'edit_posts' => $capability,
                'edit_others_posts' => $capability,
                'delete_posts' => $capability,
                'publish_posts' => $capability,
                'read_private_posts' => $capability,
                'create_posts' => $capability,
            ],
        ]);
    }
}
