<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\Party;
use Fluko\Gpsr\Domain\Recall;
use Fluko\Gpsr\Frontend\RecallNotice;
use Fluko\Gpsr\Infrastructure\Catalog\ProductSafety;
use Fluko\Gpsr\Infrastructure\Directory\PartyRepository;
use Fluko\Gpsr\Infrastructure\Recalls\AffectedOrders;
use Fluko\Gpsr\Reports\PrintReport;

defined('ABSPATH') || exit;

/**
 * A printable sheet with what the Safety Business Gateway form asks about
 * a recall: the business, the product and its identifiers, the danger,
 * the measures taken and how many units went where. The portal has no
 * API, so the shop copies the values into the form.
 */
final class RecallSheet
{
    public function __construct(
        private readonly PrintReport $print,
        private readonly ProductSafety $safety,
        private readonly PartyRepository $parties,
    ) {}

    /**
     * @param list<array{order_id: int, number: string, date: string, email: string, name: string, phone: string, country: string, product: string, batch: string, quantity: int, certain: bool}> $lines
     */
    public function render(Recall $recall, array $lines, string $backUrl): void
    {
        $this->print->registerAssets();
        $notice = RecallNotice::data($recall);
        $countries = AffectedOrders::byCountry($lines);
        $names = function_exists('WC') ? WC()->countries->get_countries() : [];
        $title = __('Recall data for the Safety Business Gateway', 'fluko-gpsr-for-woocommerce');
        $store = PrintReport::storeAddress();
        $measures = [__('Recall from consumers', 'fluko-gpsr-for-woocommerce')];

        if ($recall->stopSales) {
            $measures[] = __('Sales stopped', 'fluko-gpsr-for-woocommerce');
        }

        $measures[] = $recall->ordered ? __('Ordered by an authority', 'fluko-gpsr-for-woocommerce') : __('Taken by the business', 'fluko-gpsr-for-woocommerce');
        ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo esc_html($title . ' - ' . $recall->title); ?></title>
    <?php wp_print_styles([PrintReport::HANDLE]); ?>
</head>
<body class="fluko-gpsr-report">
    <div class="fluko-gpsr-report__toolbar">
        <a href="<?php echo esc_url($backUrl); ?>"><?php esc_html_e('Back to the recall', 'fluko-gpsr-for-woocommerce'); ?></a>
        <button type="button" data-fluko-gpsr-print><?php esc_html_e('Print or save as PDF', 'fluko-gpsr-for-woocommerce'); ?></button>
    </div>

    <header class="fluko-gpsr-report__head">
        <h1><?php echo esc_html($title); ?></h1>
        <dl>
            <dt><?php esc_html_e('Business', 'fluko-gpsr-for-woocommerce'); ?></dt>
            <dd><?php echo esc_html($recall->company); ?>, <?php echo esc_html(home_url('/')); ?></dd>
            <?php if ($store !== '') : ?>
                <dt><?php esc_html_e('Shop address', 'fluko-gpsr-for-woocommerce'); ?></dt>
                <dd><?php echo esc_html($store); ?></dd>
            <?php endif; ?>
            <dt><?php esc_html_e('Contact for the recall', 'fluko-gpsr-for-woocommerce'); ?></dt>
            <dd><?php echo esc_html($recall->contact); ?></dd>
            <dt><?php esc_html_e('Recall published', 'fluko-gpsr-for-woocommerce'); ?></dt>
            <dd><?php echo esc_html($notice['date'] !== '' ? $notice['date'] : RecallsTab::statusLabel($recall)); ?></dd>
            <dt><?php esc_html_e('Portal', 'fluko-gpsr-for-woocommerce'); ?></dt>
            <dd><?php echo esc_html(RecallsTab::PORTAL_URL); ?></dd>
        </dl>
    </header>

    <section>
        <h2><?php esc_html_e('Product', 'fluko-gpsr-for-woocommerce'); ?></h2>
        <table>
            <thead>
                <tr>
                    <th><?php esc_html_e('Product', 'fluko-gpsr-for-woocommerce'); ?></th>
                    <th><?php esc_html_e('SKU', 'fluko-gpsr-for-woocommerce'); ?></th>
                    <th><?php esc_html_e('GTIN', 'fluko-gpsr-for-woocommerce'); ?></th>
                    <th><?php esc_html_e('Type or model', 'fluko-gpsr-for-woocommerce'); ?></th>
                    <th><?php esc_html_e('Manufacturer', 'fluko-gpsr-for-woocommerce'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recall->products as $id) : ?>
                    <?php
                    $product = wc_get_product($id);

                    if (! $product instanceof \WC_Product) {
                        continue;
                    }

                    $resolution = $this->safety->resolve($product);
                    $facts = $this->safety->facts($product);
                    $maker = $this->parties->find($resolution->partyId(Field::Manufacturer));
                    ?>
                    <tr>
                        <td><?php echo esc_html(wp_strip_all_tags($product->get_name())); ?></td>
                        <td><?php echo esc_html($facts->sku); ?></td>
                        <td><?php echo esc_html($facts->gtin); ?></td>
                        <td><?php echo esc_html($resolution->text(Field::Model) !== '' ? $resolution->text(Field::Model) : $facts->mpn); ?></td>
                        <td><?php echo esc_html($maker instanceof Party ? trim($maker->name . ', ' . $maker->country, ', ') : ''); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <dl class="fluko-gpsr-report__facts">
            <?php if ($notice['brands'] !== []) : ?>
                <dt><?php esc_html_e('Brand', 'fluko-gpsr-for-woocommerce'); ?></dt>
                <dd><?php echo esc_html(implode(', ', $notice['brands'])); ?></dd>
            <?php endif; ?>
            <dt><?php esc_html_e('Batch or serial numbers', 'fluko-gpsr-for-woocommerce'); ?></dt>
            <dd><?php echo esc_html($recall->batches !== [] ? implode(', ', $recall->batches) : __('All batches', 'fluko-gpsr-for-woocommerce')); ?></dd>
            <dt><?php esc_html_e('Sold', 'fluko-gpsr-for-woocommerce'); ?></dt>
            <dd><?php echo esc_html($notice['sold']); ?></dd>
        </dl>
    </section>

    <section>
        <h2><?php esc_html_e('Danger and measures', 'fluko-gpsr-for-woocommerce'); ?></h2>
        <dl class="fluko-gpsr-report__facts">
            <dt><?php esc_html_e('Danger', 'fluko-gpsr-for-woocommerce'); ?></dt>
            <dd><?php echo nl2br(esc_html($recall->hazard)); ?></dd>
            <dt><?php esc_html_e('Measures', 'fluko-gpsr-for-woocommerce'); ?></dt>
            <dd><?php echo esc_html(implode(', ', $measures)); ?></dd>
            <dt><?php esc_html_e('Remedies', 'fluko-gpsr-for-woocommerce'); ?></dt>
            <dd><?php echo esc_html(implode(', ', $notice['remedies'])); ?></dd>
            <dt><?php esc_html_e('Buyers notified directly', 'fluko-gpsr-for-woocommerce'); ?></dt>
            <dd>
                <?php
                echo esc_html(sprintf(
                    /* translators: 1: emails sent, 2: affected orders. */
                    __('%1$d of %2$d affected orders', 'fluko-gpsr-for-woocommerce'),
                    $recall->mailing['sent'],
                    count(AffectedOrders::byOrder($lines)),
                ));
        ?>
            </dd>
        </dl>
    </section>

    <section>
        <h2><?php esc_html_e('Units sold by country', 'fluko-gpsr-for-woocommerce'); ?></h2>
        <?php if ($countries === []) : ?>
            <p><?php esc_html_e('No orders in the sales period.', 'fluko-gpsr-for-woocommerce'); ?></p>
        <?php else : ?>
            <table>
                <thead>
                    <tr>
                        <th><?php esc_html_e('Country', 'fluko-gpsr-for-woocommerce'); ?></th>
                        <th><?php esc_html_e('Units', 'fluko-gpsr-for-woocommerce'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($countries as $code => $units) : ?>
                        <tr>
                            <td><?php echo esc_html($code === '--' ? __('Unknown', 'fluko-gpsr-for-woocommerce') : html_entity_decode((string) ($names[$code] ?? $code), ENT_QUOTES) . ' (' . $code . ')'); ?></td>
                            <td><?php echo esc_html((string) $units); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
        <?php wp_print_scripts([PrintReport::HANDLE]); ?>
</body>
</html>
        <?php
    }
}
