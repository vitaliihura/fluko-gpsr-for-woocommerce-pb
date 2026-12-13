<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Kernel\Health;

use Fluko\Gpsr\Kernel\Log\DebugMode;
use Fluko\Gpsr\Kernel\Log\LogDirectory;
use Fluko\Gpsr\Kernel\Log\LogLevel;
use Fluko\Gpsr\Kernel\Log\RecentErrors;
use Fluko\Gpsr\Kernel\PluginInfo;
use Fluko\Gpsr\Kernel\RunsInSafeMode;
use Fluko\Gpsr\Kernel\SafeMode;

defined('ABSPATH') || exit;

/**
 * Reports plugin errors in Tools > Site Health, which WordPress checks weekly
 * and summarises on the dashboard.
 */
final class SiteHealth implements RunsInSafeMode
{
    public function __construct(
        private readonly PluginInfo $info,
        private readonly RecentErrors $recentErrors,
        private readonly DebugMode $debugMode,
        private readonly SafeMode $safeMode,
        private readonly ?LogDirectory $directory,
    ) {}

    public function register(): void
    {
        add_filter('site_status_tests', [$this, 'addTests']);
        add_filter('debug_information', [$this, 'addInfo']);
    }

    /**
     * @param array<string, mixed> $tests
     *
     * @return array<string, mixed>
     */
    public function addTests(array $tests): array
    {
        $tests['direct']['fluko_gpsr_errors'] = [
            'label' => $this->info->name,
            'test' => [$this, 'errorsTest'],
        ];

        return $tests;
    }

    /**
     * @return array<string, mixed>
     */
    public function errorsTest(): array
    {
        $since = time() - DAY_IN_SECONDS;
        $worst = $this->safeMode->active() ? LogLevel::Critical : $this->recentErrors->worstSince($since);
        $latest = $this->recentErrors->since($since, LogLevel::Warning)[0] ?? null;

        $status = match (true) {
            $worst === null => 'good',
            $worst->isAtLeast(LogLevel::Error) => 'critical',
            default => 'recommended',
        };

        $label = match ($status) {
            /* translators: %s: plugin name */
            'good' => sprintf(__('%s reports no errors', 'fluko-gpsr-for-woocommerce'), $this->info->name),
            /* translators: %s: plugin name */
            'critical' => sprintf(__('%s reported errors in the last 24 hours', 'fluko-gpsr-for-woocommerce'), $this->info->name),
            /* translators: %s: plugin name */
            default => sprintf(__('%s reported warnings in the last 24 hours', 'fluko-gpsr-for-woocommerce'), $this->info->name),
        };

        $description = '<p>' . esc_html__('The plugin keeps its own log of errors and warnings.', 'fluko-gpsr-for-woocommerce') . '</p>';

        if ($this->safeMode->active()) {
            $description .= '<p>' . esc_html__('Safe mode is on: storefront features are off until the cause is fixed and safe mode is turned off on the diagnostics screen.', 'fluko-gpsr-for-woocommerce') . '</p>';
        }

        if ($latest !== null) {
            $description .= '<p>' . esc_html(sprintf(
                /* translators: %s: error message */
                __('Latest: %s', 'fluko-gpsr-for-woocommerce'),
                $latest['message'],
            )) . '</p>';
        }

        return [
            'label' => $label,
            'status' => $status,
            'badge' => ['label' => $this->info->name, 'color' => $status === 'good' ? 'blue' : 'red'],
            'description' => $description,
            'actions' => sprintf(
                '<p><a href="%s">%s</a></p>',
                esc_url($this->info->settingsUrl('diagnostics')),
                esc_html__('Open diagnostics', 'fluko-gpsr-for-woocommerce'),
            ),
            'test' => 'fluko_gpsr_errors',
        ];
    }

    /**
     * @param array<string, mixed> $info
     *
     * @return array<string, mixed>
     */
    public function addInfo(array $info): array
    {
        $until = $this->debugMode->until();
        $latest = $this->recentErrors->since(time() - DAY_IN_SECONDS, LogLevel::Warning)[0] ?? null;

        $debug = match (true) {
            $this->debugMode->byConstant() => __('On, set in wp-config.php', 'fluko-gpsr-for-woocommerce'),
            $until !== null => sprintf(
                /* translators: %s: date and time */
                __('On until %s', 'fluko-gpsr-for-woocommerce'),
                wp_date((string) get_option('date_format') . ' ' . (string) get_option('time_format'), $until),
            ),
            default => __('Off', 'fluko-gpsr-for-woocommerce'),
        };

        $info['fluko_gpsr'] = [
            'label' => $this->info->name,
            'fields' => [
                'version' => ['label' => __('Version', 'fluko-gpsr-for-woocommerce'), 'value' => $this->info->version],
                'safe_mode' => [
                    'label' => __('Safe mode', 'fluko-gpsr-for-woocommerce'),
                    'value' => $this->safeMode->active() ? __('On', 'fluko-gpsr-for-woocommerce') : __('Off', 'fluko-gpsr-for-woocommerce'),
                ],
                'debug' => ['label' => __('Debug logging', 'fluko-gpsr-for-woocommerce'), 'value' => $debug],
                'log' => [
                    'label' => __('Log location', 'fluko-gpsr-for-woocommerce'),
                    'value' => $this->directory === null ? __('WooCommerce logs', 'fluko-gpsr-for-woocommerce') : $this->directory->path(),
                    'private' => true,
                ],
                'errors' => [
                    'label' => __('Errors in the last 24 hours', 'fluko-gpsr-for-woocommerce'),
                    'value' => (string) count($this->recentErrors->since(time() - DAY_IN_SECONDS, LogLevel::Error)),
                ],
                'latest' => [
                    'label' => __('Latest warning or error', 'fluko-gpsr-for-woocommerce'),
                    'value' => $latest === null ? __('None', 'fluko-gpsr-for-woocommerce') : $latest['message'],
                ],
            ],
        ];

        return $info;
    }
}
