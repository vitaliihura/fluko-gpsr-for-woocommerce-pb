<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Reports;

use Fluko\Gpsr\Admin\Labels;
use Fluko\Gpsr\Domain\PartyRole;
use Fluko\Gpsr\Domain\Status;
use Fluko\Gpsr\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * The report as a page made for printing: A4 landscape, contacts listed once
 * in full, then a table of offers. The browser prints it or saves it as PDF,
 * so any language and script prints right without a PDF library.
 */
final class PrintReport
{
    public const HANDLE = 'fluko-gpsr-report';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly ReportData $data,
    ) {}

    public function registerAssets(): void
    {
        $file = $this->info->dir() . 'assets/dist/report.asset.php';
        $asset = is_readable($file) ? require $file : [];
        $asset = is_array($asset) ? $asset : [];
        $version = (string) ($asset['version'] ?? $this->info->version);

        wp_register_style(self::HANDLE, $this->info->url() . 'assets/dist/report.css', [], $version);
        wp_register_script(self::HANDLE, $this->info->url() . 'assets/dist/report.js', [], $version, ['strategy' => 'defer']);
    }

    public function render(string $scope, string $backUrl): void
    {
        $rows = iterator_to_array($this->data->rows($scope), false);
        $contacts = [];
        $counts = array_fill_keys(['complete', 'incomplete', 'excluded', ''], 0);

        foreach ($rows as $row) {
            $counts[$row['status']] = ($counts[$row['status']] ?? 0) + 1;

            foreach ($row['parties'] as $role => $party) {
                $contacts[$role . "\0" . $party['name'] . "\0" . $party['address']] = ['role' => $role] + $party;
            }
        }

        uasort($contacts, static fn(array $a, array $b): int => [array_search($a['role'], array_column(PartyRole::cases(), 'value'), true), $a['name']] <=> [array_search($b['role'], array_column(PartyRole::cases(), 'value'), true), $b['name']]);

        $this->registerAssets();
        $store = self::storeAddress();
        $title = __('Product safety report (GPSR)', 'fluko-gpsr-for-woocommerce');
        ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo esc_html($title . ' - ' . get_bloginfo('name')); ?></title>
    <?php wp_print_styles([self::HANDLE]); ?>
</head>
<body class="fluko-gpsr-report">
    <div class="fluko-gpsr-report__toolbar">
        <a href="<?php echo esc_url($backUrl); ?>"><?php esc_html_e('Back to the overview', 'fluko-gpsr-for-woocommerce'); ?></a>
        <button type="button" data-fluko-gpsr-print><?php esc_html_e('Print or save as PDF', 'fluko-gpsr-for-woocommerce'); ?></button>
    </div>

    <header class="fluko-gpsr-report__head">
        <h1><?php echo esc_html($title); ?></h1>
        <dl>
            <dt><?php esc_html_e('Shop', 'fluko-gpsr-for-woocommerce'); ?></dt>
            <dd><?php echo esc_html(wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES)); ?>, <?php echo esc_html(home_url('/')); ?></dd>
            <?php if ($store !== '') : ?>
                <dt><?php esc_html_e('Shop address', 'fluko-gpsr-for-woocommerce'); ?></dt>
                <dd><?php echo esc_html($store); ?></dd>
            <?php endif; ?>
            <dt><?php esc_html_e('Created', 'fluko-gpsr-for-woocommerce'); ?></dt>
            <dd><?php echo esc_html((string) wp_date(get_option('date_format') . ' ' . get_option('time_format'))); ?></dd>
            <dt><?php esc_html_e('Products', 'fluko-gpsr-for-woocommerce'); ?></dt>
            <dd>
                <?php
                echo esc_html(sprintf(
                    /* translators: 1: offers in the report, 2: complete, 3: incomplete, 4: outside GPSR. */
                    __('%1$d offers: %2$d complete, %3$d incomplete, %4$d outside GPSR', 'fluko-gpsr-for-woocommerce'),
                    count($rows),
                    $counts[Status::Complete->value],
                    $counts[Status::Incomplete->value],
                    $counts[Status::Excluded->value],
                ));
        ?>
                <?php if ($scope === 'incomplete') : ?>
                    (<?php esc_html_e('only offers with gaps', 'fluko-gpsr-for-woocommerce'); ?>)
                <?php endif; ?>
            </dd>
            <dt><?php esc_html_e('Legal basis', 'fluko-gpsr-for-woocommerce'); ?></dt>
            <dd><?php esc_html_e('Article 19 of Regulation (EU) 2023/988 on general product safety', 'fluko-gpsr-for-woocommerce'); ?></dd>
        </dl>
    </header>

    <?php if ($contacts !== []) : ?>
        <section>
            <h2><?php esc_html_e('Economic operators', 'fluko-gpsr-for-woocommerce'); ?></h2>
            <table>
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e('Role', 'fluko-gpsr-for-woocommerce'); ?></th>
                        <th scope="col"><?php esc_html_e('Name', 'fluko-gpsr-for-woocommerce'); ?></th>
                        <th scope="col"><?php esc_html_e('Postal address', 'fluko-gpsr-for-woocommerce'); ?></th>
                        <th scope="col"><?php esc_html_e('Electronic address', 'fluko-gpsr-for-woocommerce'); ?></th>
                        <th scope="col"><?php esc_html_e('Phone', 'fluko-gpsr-for-woocommerce'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($contacts as $contact) : ?>
                        <?php $role = PartyRole::tryFrom($contact['role']); ?>
                        <tr>
                            <td><?php echo esc_html($role !== null ? Labels::role($role) : $contact['role']); ?></td>
                            <td><?php echo esc_html($contact['name']); ?></td>
                            <td><?php echo esc_html($contact['address']); ?></td>
                            <td><?php echo esc_html(implode(', ', array_filter([$contact['email'], $contact['contact_url']]))); ?></td>
                            <td><?php echo esc_html($contact['phone']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
    <?php endif; ?>

    <section>
        <h2><?php esc_html_e('Offers', 'fluko-gpsr-for-woocommerce'); ?></h2>
        <?php if ($rows === []) : ?>
            <p><?php esc_html_e('No products in this report.', 'fluko-gpsr-for-woocommerce'); ?></p>
        <?php else : ?>
            <table class="fluko-gpsr-report__offers">
                <thead>
                    <tr>
                        <th scope="col"><?php esc_html_e('Product', 'fluko-gpsr-for-woocommerce'); ?></th>
                        <th scope="col"><?php esc_html_e('Identification', 'fluko-gpsr-for-woocommerce'); ?></th>
                        <th scope="col"><?php esc_html_e('Manufacturer', 'fluko-gpsr-for-woocommerce'); ?></th>
                        <th scope="col"><?php esc_html_e('Responsible person or importer', 'fluko-gpsr-for-woocommerce'); ?></th>
                        <th scope="col"><?php esc_html_e('Warnings', 'fluko-gpsr-for-woocommerce'); ?></th>
                        <th scope="col"><?php echo esc_html_x('Check', 'report column: result of the Article 19 check', 'fluko-gpsr-for-woocommerce'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row) : ?>
                        <tr>
                            <td>
                                <strong><?php echo esc_html($row['name']); ?></strong>
                                <small><?php echo esc_html(rawurldecode($row['url'])); ?></small>
                            </td>
                            <td><?php echo esc_html(self::identification($row)); ?></td>
                            <td><?php echo esc_html($row['parties'][PartyRole::Manufacturer->value]['name'] ?? ''); ?></td>
                            <td><?php echo esc_html(implode(', ', array_filter([$row['parties'][PartyRole::ResponsiblePerson->value]['name'] ?? '', $row['parties'][PartyRole::Importer->value]['name'] ?? '']))); ?></td>
                            <td>
                                <?php if ($row['warnings'] !== '') : ?>
                                    <?php echo esc_html(wp_html_excerpt($row['warnings'], 160, '...')); ?>
                                <?php elseif ($row['no_warnings']) : ?>
                                    <?php esc_html_e('Not needed', 'fluko-gpsr-for-woocommerce'); ?>
                                <?php endif; ?>
                                <?php if ($row['pictograms'] !== []) : ?>
                                    <small><?php echo esc_html(implode(', ', $row['pictograms'])); ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php echo esc_html(ReportData::statusLabel($row['status'])); ?>
                                <?php if ($row['missing'] !== []) : ?>
                                    <small><?php echo esc_html(implode(', ', $row['missing'])); ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <footer class="fluko-gpsr-report__foot">
        <?php
        /* translators: %s: plugin name. */
        echo esc_html(sprintf(__('Created with %s from the data shown on the product pages.', 'fluko-gpsr-for-woocommerce'), $this->info->name));
        ?>
    </footer>
    <?php wp_print_scripts([self::HANDLE]); ?>
</body>
</html>
        <?php
    }

    /**
     * Model, GTIN, MPN and SKU on one line; the SKU only when it adds something.
     *
     * @param array<string, mixed> $row
     */
    private static function identification(array $row): string
    {
        $parts = [];

        foreach (['model' => __('Model', 'fluko-gpsr-for-woocommerce'), 'gtin' => 'GTIN', 'mpn' => 'MPN', 'sku' => 'SKU'] as $key => $label) {
            $value = (string) $row[$key];

            if ($value !== '' && ($key !== 'sku' || $value !== (string) $row['model'])) {
                $parts[] = $label . ' ' . $value;
            }
        }

        return implode(', ', $parts);
    }

    public static function storeAddress(): string
    {
        $countries = WC()->countries;
        $address = $countries->get_formatted_address([
            'company' => '',
            'address_1' => $countries->get_base_address(),
            'address_2' => $countries->get_base_address_2(),
            'city' => $countries->get_base_city(),
            'postcode' => $countries->get_base_postcode(),
            'state' => $countries->get_base_state(),
            'country' => $countries->get_base_country(),
        ], ', ');

        return trim(wp_strip_all_tags($address), ', ');
    }
}
