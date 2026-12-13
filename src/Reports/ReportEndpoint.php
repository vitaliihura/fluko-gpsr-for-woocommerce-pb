<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Reports;

use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;
use Fluko\Gpsr\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Admin addresses of the report: the CSV download and the page for printing.
 * Both need the shop manager capability and a nonce.
 */
final class ReportEndpoint implements Module
{
    public const ACTION = 'fluko_gpsr_report';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly CsvReport $csv,
        private readonly PrintReport $print,
    ) {}

    public function register(): void
    {
        $this->hooks->action('admin_post_' . self::ACTION, [$this, 'handle'], 10, 0);
    }

    public static function url(string $format, string $scope = 'all'): string
    {
        return wp_nonce_url(add_query_arg([
            'action' => self::ACTION,
            'format' => $format,
            'scope' => $scope,
        ], admin_url('admin-post.php')), self::ACTION);
    }

    public function handle(): void
    {
        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-gpsr-for-woocommerce'), 403);
        }

        check_admin_referer(self::ACTION);

        $format = isset($_GET['format']) ? sanitize_key(wp_unslash($_GET['format'])) : 'csv';
        $scope = isset($_GET['scope']) ? sanitize_key(wp_unslash($_GET['scope'])) : 'all';
        $scope = in_array($scope, ReportData::SCOPES, true) ? $scope : 'all';

        if (function_exists('wc_set_time_limit')) {
            wc_set_time_limit(0);
        }

        if ($format === 'print') {
            nocache_headers();
            header('Content-Type: text/html; charset=' . get_option('blog_charset'));
            $this->print->render($scope, $this->info->settingsUrl());
            exit;
        }

        $name = sprintf('gpsr-report-%s-%s.csv', sanitize_file_name((string) wp_parse_url(home_url(), PHP_URL_HOST)), wp_date('Y-m-d'));

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');

        $out = fopen('php://output', 'w');

        if ($out !== false) {
            $this->csv->write($out, $scope);
            fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream.
        }

        exit;
    }
}
