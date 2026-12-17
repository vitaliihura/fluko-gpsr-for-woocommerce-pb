<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Infrastructure\Directory\PartyRepository;
use Fluko\Gpsr\Infrastructure\Index\Recount;
use Fluko\Gpsr\Kernel\Admin\AdminUi;
use Fluko\Gpsr\Kernel\Admin\Diagnostics;
use Fluko\Gpsr\Kernel\PluginInfo;
use Fluko\Gpsr\Kernel\RunsInSafeMode;
use Fluko\Gpsr\Kernel\SafeMode;

defined('ABSPATH') || exit;

/**
 * WooCommerce > Fluko GPSR: the directory, the settings and diagnostics on one
 * page.
 *
 * Every translated string is produced on or after init: calling translation
 * functions earlier triggers the _load_textdomain_just_in_time notice.
 */
final class SettingsPage implements RunsInSafeMode
{
    public const SLUG = 'fluko-gpsr';

    private string $hook = '';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly AdminUi $adminUi,
        private readonly SafeMode $safeMode,
        private readonly Diagnostics $diagnostics,
        private readonly DirectoryTab $directory,
        private readonly SettingsTab $settings,
        private readonly PartyRepository $parties,
        private readonly Recount $recount,
        private readonly OverviewTab $overview,
        private readonly RulesTab $rules,
        private readonly ImportTab $import,
        private readonly RecallsTab $recalls,
    ) {}

    public function register(): void
    {
        add_action('admin_menu', [$this, 'addPage'], 60);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        add_filter('plugin_action_links_' . plugin_basename($this->info->file), [$this, 'addActionLink']);
    }

    public function addPage(): void
    {
        $hook = add_submenu_page(
            'woocommerce',
            __('Product safety (GPSR)', 'fluko-gpsr-for-woocommerce'),
            // The menu label is the product name, as with Fluko LiqPay.
            'Fluko GPSR',
            $this->info->capability,
            self::SLUG,
            [$this, 'render'],
        );

        if (is_string($hook) && $hook !== '') {
            $this->hook = $hook;
        }
    }

    /**
     * @param array<string, string> $links
     *
     * @return array<string, string>
     */
    public function addActionLink(array $links): array
    {
        $settings = sprintf('<a href="%s">%s</a>', esc_url($this->info->settingsUrl()), esc_html__('Settings', 'fluko-gpsr-for-woocommerce'));

        return ['settings' => $settings] + $links;
    }

    /**
     * Assets load on this screen only. A plugin that enqueues globally slows
     * down every other admin page for no reason.
     */
    public function enqueueAssets(string $hook): void
    {
        if ($this->hook === '' || $hook !== $this->hook) {
            return;
        }

        AdminAssets::enqueuePage($this->info, $this->adminUi);

        // The recall form picks products with the WooCommerce product search.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, picks the tab.
        if (isset($_GET['tab']) && sanitize_key(wp_unslash($_GET['tab'])) === 'recalls' && isset($_GET['edit'])) {
            wp_enqueue_script('wc-enhanced-select');
            wp_enqueue_style('woocommerce_admin_styles');
        }
    }

    public function render(): void
    {
        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to open this page.', 'fluko-gpsr-for-woocommerce'));
        }

        $tabs = [
            'overview' => __('Overview', 'fluko-gpsr-for-woocommerce'),
            'directory' => __('Directory', 'fluko-gpsr-for-woocommerce'),
            'rules' => __('Rules', 'fluko-gpsr-for-woocommerce'),
            'import' => __('Import', 'fluko-gpsr-for-woocommerce'),
            'recalls' => __('Recalls', 'fluko-gpsr-for-woocommerce'),
            'settings' => __('Settings', 'fluko-gpsr-for-woocommerce'),
            'diagnostics' => __('Diagnostics', 'fluko-gpsr-for-woocommerce'),
        ];
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, picks the tab.
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'overview';
        $tab = isset($tabs[$tab]) ? $tab : 'overview';
        $contacts = count($this->parties->all());
        ?>
        <div class="wrap fluko-admin fluko-gpsr">
            <div class="fluko-admin__hero">
                <div class="fluko-admin__hero-text">
                    <span class="fluko-admin__brand">Fluko</span>
                    <span class="fluko-admin__version">
                        <?php
                        /* translators: %s: plugin version. */
                        echo esc_html(sprintf(__('version %s', 'fluko-gpsr-for-woocommerce'), $this->info->version));
        ?>
                    </span>
                    <h1 class="fluko-admin__title"><?php esc_html_e('Product safety (GPSR)', 'fluko-gpsr-for-woocommerce'); ?></h1>
                    <p class="fluko-admin__lead"><?php esc_html_e('Manufacturer, EU responsible person, identifiers and warnings on every product page, as Article 19 of Regulation (EU) 2023/988 asks.', 'fluko-gpsr-for-woocommerce'); ?></p>
                    <div class="fluko-admin__hero-meta">
                        <?php if ($this->safeMode->active()) : ?>
                            <span class="fluko-admin__hero-pill fluko-admin__hero-pill--error"><?php esc_html_e('Safe mode', 'fluko-gpsr-for-woocommerce'); ?></span>
                        <?php endif; ?>
                        <span class="fluko-admin__hero-pill fluko-admin__hero-pill--plain">
                            <?php
            /* translators: %d: number of directory contacts. */
            echo esc_html(sprintf(_n('%d contact', '%d contacts', $contacts, 'fluko-gpsr-for-woocommerce'), $contacts));
        ?>
                        </span>
                        <?php if ($this->recount->isRunning()) : ?>
                            <span class="fluko-admin__hero-pill fluko-admin__hero-pill--warning"><?php esc_html_e('Checking products in the background', 'fluko-gpsr-for-woocommerce'); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="fluko-admin__hero-side">
                    <a class="fluko-btn fluko-btn--line" href="<?php echo esc_url(ProductList::url()); ?>"><?php esc_html_e('Products with gaps', 'fluko-gpsr-for-woocommerce'); ?></a>
                </div>
            </div>
            <?php // Core moves the notices of WordPress and other plugins right after this line.?>
            <hr class="wp-header-end">

            <div class="fluko-admin__bar">
                <nav class="fluko-admin__tabs" aria-label="<?php esc_attr_e('GPSR sections', 'fluko-gpsr-for-woocommerce'); ?>">
                    <?php foreach ($tabs as $id => $label) : ?>
                        <a href="<?php echo esc_url($this->info->settingsUrl($id === 'overview' ? '' : $id)); ?>"
                            <?php echo $id === $tab ? 'aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a>
                    <?php endforeach; ?>
                </nav>
            </div>
            <?php Flash::render(); ?>
            <?php if ($tab === 'diagnostics') : ?>
                <?php $this->renderDiagnosticsSaved(); ?>
            <?php endif; ?>
            <?php
            match ($tab) {
                'directory' => $this->directory->render(),
                'rules' => $this->rules->render(),
                'import' => $this->import->render(),
                'recalls' => $this->recalls->render(),
                'settings' => $this->settings->render(),
                'diagnostics' => $this->diagnostics->render(),
                default => $this->overview->render(),
            };
        ?>
        </div>
        <?php
    }

    /**
     * The diagnostics forms post to admin-post.php and come back with
     * updated=1: debug logging, the digest, clearing the list or leaving
     * safe mode.
     */
    private function renderDiagnosticsSaved(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only flag set by the diagnostics redirect.
        if (! isset($_GET['updated'])) {
            return;
        }

        printf(
            '<div class="fluko-admin__message fluko-admin__message--success" role="status"><p>%s</p></div>',
            esc_html__('Saved.', 'fluko-gpsr-for-woocommerce'),
        );
    }
}
