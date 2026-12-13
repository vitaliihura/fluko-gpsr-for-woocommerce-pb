<?php

/**
 * Removes plugin data when the plugin is deleted, but only if the owner asked
 * for it in the settings. Deleting a plugin to reinstall it must not wipe
 * its configuration.
 */

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

(static function (): void {
    $options = [
        'fluko_gpsr_options',
        'fluko_gpsr_schema_version',
        'fluko_gpsr_safe_mode',
        'fluko_gpsr_debug_until',
        'fluko_gpsr_recent_errors',
        'fluko_gpsr_digest',
        'fluko_gpsr_digest_sent',
        'fluko_gpsr_boot_failure',
        'fluko_gpsr_defaults',
        'fluko_gpsr_recount',
        'fluko_gpsr_rules',
        'fluko_gpsr_check',
        'fluko_gpsr_transfer',
        'fluko_gpsr_recalls',
        'fluko_gpsr_marketplace_rules',
    ];

    $cleanSite = static function () use ($options): void {
        $settings = get_option('fluko_gpsr_options', []);

        if (! is_array($settings) || empty($settings['delete_data'])) {
            return;
        }

        foreach ($options as $option) {
            delete_option($option);
        }

        global $wpdb;

        // Product safety data on products, variations and terms, and the
        // directory records. Only removed when the owner asked for it: this
        // is compliance data a shop may need to show an authority later.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup on uninstall.
        $like = $wpdb->esc_like('_fluko_gpsr_') . '%';
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $like));
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $like));
        // Store defaults of marketplace sellers.
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $like));
        $parties = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'fluko_gpsr_party'));
        // phpcs:enable

        foreach ($parties as $party) {
            wp_delete_post((int) $party, true);
        }

        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions('fluko_gpsr_recount');
            as_unschedule_all_actions('fluko_gpsr_transfer');
            as_unschedule_all_actions('fluko_gpsr_recall_mail');
        }

        delete_transient('fluko_gpsr_failures');
        delete_transient('fluko_gpsr_migration_failed');
        wp_clear_scheduled_hook('fluko_gpsr_daily');

        // The plugin is not loaded here, so a moved log directory set through
        // the fluko_gpsr_log_directory filter is not seen.
        $uploads = wp_upload_dir(null, false);
        $directory = $uploads['basedir'] . '/fluko-logs';
        $found = glob($directory . '/*.log');

        foreach ($found === false ? [] : $found as $file) {
            if (preg_match('/^fluko-gpsr-for-woocommerce(?:\.\d+)?-\d{4}-\d{2}-\d{2}-[a-f0-9]{16}\.log$/', basename($file)) === 1) {
                wp_delete_file($file);
            }
        }

        // The directory itself stays: other Fluko plugins may log there, and
        // removing it needs rmdir, which the catalogue checks reject.
    };

    if (! is_multisite()) {
        $cleanSite();
    } else {
        // Options and uploads are per site, so each site is cleaned separately.
        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $siteId) {
            switch_to_blog((int) $siteId);
            $cleanSite();
            restore_current_blog();
        }
    }

    delete_metadata('user', 0, 'fluko_gpsr_errors_dismissed', '', true);
})();
