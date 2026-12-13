<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Domain\Gap;
use Fluko\Gpsr\Infrastructure\Directory\PartyRepository;
use Fluko\Gpsr\Infrastructure\Index\CatalogStats;
use Fluko\Gpsr\Infrastructure\Index\CompletenessIndex;
use Fluko\Gpsr\Infrastructure\Index\Recount;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;
use Fluko\Gpsr\Kernel\PluginInfo;
use Fluko\Gpsr\Notifications\ScheduledCheck;
use Fluko\Gpsr\Reports\ReportEndpoint;

defined('ABSPATH') || exit;

/**
 * Overview tab: how much of the catalogue is complete, what is missing most
 * often, the products to fix first, the scheduled check and the report for
 * market surveillance.
 */
final class OverviewTab implements Module
{
    public const RECHECK = 'fluko_gpsr_recheck';

    private const LISTED = 10;

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly CatalogStats $stats,
        private readonly CompletenessIndex $index,
        private readonly Recount $recount,
        private readonly PartyRepository $parties,
    ) {}

    public function register(): void
    {
        $this->hooks->action('admin_post_' . self::RECHECK, [$this, 'recheck'], 10, 0);
    }

    public function render(): void
    {
        $counts = $this->stats->counts();
        $relevant = $counts['total'] - $counts['excluded'];
        $share = $relevant > 0 ? (int) floor($counts['complete'] * 100 / $relevant) : 0;
        $state = $share >= 100 ? '' : ($share >= 50 ? 'warning' : 'error');
        $recount = $this->recount->state();
        ?>
        <div class="fluko-admin__columns">
            <div class="fluko-admin__stack">
                <?php if ($this->parties->all() === []) : ?>
                    <div class="fluko-admin__message fluko-admin__message--warning" role="status">
                        <p>
                            <?php esc_html_e('Start with the directory: add the manufacturers of your products, then pick them as store defaults, on brands, categories or in rules.', 'fluko-gpsr-for-woocommerce'); ?>
                            <a href="<?php echo esc_url($this->info->settingsUrl('directory')); ?>"><?php esc_html_e('Open the directory', 'fluko-gpsr-for-woocommerce'); ?></a>
                        </p>
                    </div>
                <?php endif; ?>

                <section class="fluko-admin__card">
                    <h2 class="fluko-admin__card-title"><?php esc_html_e('Catalogue', 'fluko-gpsr-for-woocommerce'); ?></h2>
                    <?php if ($counts['total'] === 0) : ?>
                        <div class="fluko-admin__empty"><p><?php esc_html_e('No products yet.', 'fluko-gpsr-for-woocommerce'); ?></p></div>
                    <?php else : ?>
                        <div class="fluko-meter" <?php echo $state !== '' ? 'data-state="' . esc_attr($state) . '"' : ''; ?>>
                            <div class="fluko-meter__head">
                                <span class="fluko-meter__value"><?php echo esc_html($share . '%'); ?></span>
                                <span class="fluko-meter__label" id="fluko-gpsr-share-label">
                                    <?php
                                    echo esc_html(sprintf(
                                        /* translators: 1: complete products, 2: products the regulation applies to. */
                                        __('of products have everything Article 19 asks for: %1$d of %2$d', 'fluko-gpsr-for-woocommerce'),
                                        $counts['complete'],
                                        $relevant,
                                    ));
                        ?>
                                </span>
                            </div>
                            <div class="fluko-meter__track" role="meter" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr((string) $share); ?>" aria-labelledby="fluko-gpsr-share-label">
                                <span class="fluko-meter__bar" style="<?php echo esc_attr('--fluko-meter-value: ' . $share . '%'); ?>"></span>
                            </div>
                        </div>
                        <div class="fluko-admin__divider"></div>
                        <dl class="fluko-facts">
                            <?php
                            $facts = [
                                'complete' => __('Complete', 'fluko-gpsr-for-woocommerce'),
                                'incomplete' => __('With gaps', 'fluko-gpsr-for-woocommerce'),
                                'excluded' => __('Outside GPSR', 'fluko-gpsr-for-woocommerce'),
                                'unchecked' => __('Not checked yet', 'fluko-gpsr-for-woocommerce'),
                            ];
                        ?>
                            <?php foreach ($facts as $key => $label) : ?>
                                <?php
                            if ($key === 'unchecked' && $counts[$key] === 0) {
                                continue;
                            }
                                ?>
                                <dt><?php echo esc_html($label); ?></dt>
                                <dd><a href="<?php echo esc_url(ProductList::url($key)); ?>"><?php echo esc_html(number_format_i18n($counts[$key])); ?></a></dd>
                            <?php endforeach; ?>
                        </dl>
                    <?php endif; ?>
                </section>

                <?php if ($counts['incomplete'] > 0) : ?>
                    <?php $this->renderGaps(); ?>
                    <?php $this->renderSellers(); ?>
                    <?php $this->renderProducts($counts['incomplete']); ?>
                <?php endif; ?>
            </div>

            <aside class="fluko-admin__stack">
                <section class="fluko-admin__card">
                    <h2 class="fluko-admin__card-title"><?php esc_html_e('Checks', 'fluko-gpsr-for-woocommerce'); ?></h2>
                    <dl class="fluko-facts">
                        <dt><?php esc_html_e('Last full check', 'fluko-gpsr-for-woocommerce'); ?></dt>
                        <dd>
                            <?php if ($this->recount->isRunning()) : ?>
                                <?php
                                /* translators: %d: products checked so far. */
                                echo esc_html(sprintf(__('Running, %d products so far', 'fluko-gpsr-for-woocommerce'), $recount['processed']));
                                ?>
                            <?php elseif ($recount['finished'] > 0) : ?>
                                <?php echo esc_html(self::date($recount['finished'])); ?>
                            <?php else : ?>
                                <?php esc_html_e('Not yet', 'fluko-gpsr-for-woocommerce'); ?>
                            <?php endif; ?>
                        </dd>
                        <?php foreach ($this->schedule() as $label => $value) : ?>
                            <dt><?php echo esc_html($label); ?></dt>
                            <dd><?php echo esc_html($value); ?></dd>
                        <?php endforeach; ?>
                        <?php $check = ScheduledCheck::state(); ?>
                        <?php if ($check['finished'] > 0) : ?>
                            <dt><?php esc_html_e('Last report', 'fluko-gpsr-for-woocommerce'); ?></dt>
                            <dd>
                                <?php
                                echo esc_html($check['new'] === 0
                                    /* translators: %s: date. */
                                    ? sprintf(__('%s, nothing new', 'fluko-gpsr-for-woocommerce'), self::date($check['finished']))
                                    /* translators: 1: date, 2: number of products. */
                                    : sprintf(_n('%1$s, %2$d product with new gaps', '%1$s, %2$d products with new gaps', $check['new'], 'fluko-gpsr-for-woocommerce'), self::date($check['finished']), $check['new']));
                            ?>
                            </dd>
                        <?php endif; ?>
                    </dl>
                    <div class="fluko-admin__actions">
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="<?php echo esc_attr(self::RECHECK); ?>">
                            <?php wp_nonce_field(self::RECHECK); ?>
                            <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm" <?php disabled($this->recount->isRunning()); ?>><?php esc_html_e('Check all products now', 'fluko-gpsr-for-woocommerce'); ?></button>
                        </form>
                        <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($this->info->settingsUrl('settings') . '#checks'); ?>"><?php esc_html_e('Schedule and email', 'fluko-gpsr-for-woocommerce'); ?></a>
                    </div>
                </section>

                <section class="fluko-admin__card">
                    <h2 class="fluko-admin__card-title"><?php esc_html_e('Report for authorities', 'fluko-gpsr-for-woocommerce'); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('Every offer with its manufacturer, responsible person, identifiers, warnings and check result, for a market surveillance request or your own records. The printable page saves as PDF from the print dialog of the browser.', 'fluko-gpsr-for-woocommerce'); ?></p>
                    <div class="fluko-admin__actions">
                        <a class="fluko-btn fluko-btn--ink fluko-btn--sm" href="<?php echo esc_url(ReportEndpoint::url('print')); ?>" target="_blank"><?php esc_html_e('Printable report', 'fluko-gpsr-for-woocommerce'); ?></a>
                        <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(ReportEndpoint::url('csv')); ?>"><?php esc_html_e('Download CSV', 'fluko-gpsr-for-woocommerce'); ?></a>
                    </div>
                    <?php if ($counts['incomplete'] > 0) : ?>
                        <p class="fluko-admin__more">
                            <?php esc_html_e('Only offers with gaps:', 'fluko-gpsr-for-woocommerce'); ?>
                            <a href="<?php echo esc_url(ReportEndpoint::url('print', 'incomplete')); ?>" target="_blank"><?php esc_html_e('printable', 'fluko-gpsr-for-woocommerce'); ?></a>,
                            <a href="<?php echo esc_url(ReportEndpoint::url('csv', 'incomplete')); ?>">CSV</a>
                        </p>
                    <?php endif; ?>
                </section>
            </aside>
        </div>
        <?php
    }

    private function renderGaps(): void
    {
        $gaps = array_filter($this->stats->gaps());
        arsort($gaps);
        ?>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('What is missing', 'fluko-gpsr-for-woocommerce'); ?></h2>
            <ul class="fluko-checks">
                <?php foreach ($gaps as $code => $products) : ?>
                    <?php $gap = Gap::from($code); ?>
                    <li data-state="warning">
                        <strong><?php echo esc_html(Labels::gap($gap)); ?></strong>
                        <a class="fluko-checks__action" href="<?php echo esc_url(ProductList::url('gap-' . $gap->value)); ?>">
                            <?php
                            /* translators: %s: number of products. */
                            echo esc_html(sprintf(_n('%s product', '%s products', $products, 'fluko-gpsr-for-woocommerce'), number_format_i18n($products)));
                    ?>
                        </a>
                        <span class="fluko-checks__detail"><?php echo esc_html(self::gapHint($gap)); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php
    }

    /**
     * Marketplace sellers whose products have gaps, so the shop can ask
     * them to fill the data in.
     */
    private function renderSellers(): void
    {
        $sellers = \Fluko\Gpsr\Infrastructure\Marketplace\Sellers::active() ? $this->stats->bySeller() : [];

        if ($sellers === []) {
            return;
        }
        ?>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Gaps by seller', 'fluko-gpsr-for-woocommerce'); ?></h2>
            <p class="fluko-admin__hint"><?php esc_html_e('Sellers see their gaps on the Product safety page of their dashboard.', 'fluko-gpsr-for-woocommerce'); ?></p>
            <table class="fluko-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Seller', 'fluko-gpsr-for-woocommerce'); ?></th>
                        <th><?php esc_html_e('Products with gaps', 'fluko-gpsr-for-woocommerce'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (array_slice($sellers, 0, self::LISTED, true) as $seller => $products) : ?>
                        <tr>
                            <td><?php echo esc_html(\Fluko\Gpsr\Infrastructure\Marketplace\Sellers::name($seller)); ?></td>
                            <td><a href="<?php echo esc_url(ProductList::url('incomplete', $seller)); ?>"><?php echo esc_html(number_format_i18n($products)); ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        <?php
    }

    private function renderProducts(int $total): void
    {
        $ids = $this->stats->incomplete(self::LISTED);
        ?>
        <section class="fluko-admin__card">
            <div class="fluko-admin__card-head">
                <div>
                    <h2 class="fluko-admin__card-title"><?php esc_html_e('Products to fix', 'fluko-gpsr-for-woocommerce'); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('Recently changed first.', 'fluko-gpsr-for-woocommerce'); ?></p>
                </div>
                <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(ProductList::url()); ?>">
                    <?php
                    /* translators: %s: number of products. */
                    echo esc_html(sprintf(__('All %s', 'fluko-gpsr-for-woocommerce'), number_format_i18n($total)));
        ?>
                </a>
            </div>
            <table class="fluko-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Product', 'fluko-gpsr-for-woocommerce'); ?></th>
                        <th><?php esc_html_e('Missing', 'fluko-gpsr-for-woocommerce'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($ids as $id) : ?>
                        <?php $indexed = $this->index->read($id); ?>
                        <tr>
                            <td data-label="<?php esc_attr_e('Product', 'fluko-gpsr-for-woocommerce'); ?>">
                                <a href="<?php echo esc_url(admin_url('post.php?post=' . $id . '&action=edit')); ?>"><?php echo esc_html(get_the_title($id) !== '' ? get_the_title($id) : '#' . $id); ?></a>
                            </td>
                            <td data-label="<?php esc_attr_e('Missing', 'fluko-gpsr-for-woocommerce'); ?>"><?php echo esc_html(implode(', ', array_map([Labels::class, 'gap'], $indexed['gaps'] ?? []))); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>
        <?php
    }

    private static function gapHint(Gap $gap): string
    {
        return match ($gap) {
            Gap::Manufacturer => __('Pick a manufacturer on the product, brand, category, in a rule or as store default.', 'fluko-gpsr-for-woocommerce'),
            Gap::ManufacturerIncomplete, Gap::ResponsiblePersonIncomplete => __('The directory record lacks an address or an electronic address.', 'fluko-gpsr-for-woocommerce'),
            Gap::ResponsiblePerson => __('The manufacturer is outside the EU: add an EU responsible person or an importer.', 'fluko-gpsr-for-woocommerce'),
            Gap::Image => __('Article 19 asks for a picture of the product.', 'fluko-gpsr-for-woocommerce'),
            Gap::Model => __('Fill in the type or model, or turn on "The product name states the type or model".', 'fluko-gpsr-for-woocommerce'),
            Gap::Identifier => __('Add a GTIN, an MPN or an SKU.', 'fluko-gpsr-for-woocommerce'),
            Gap::Warnings => __('Add warnings, or mark that the product needs none.', 'fluko-gpsr-for-woocommerce'),
        };
    }

    /**
     * @return array<string, string> Label => value.
     */
    private function schedule(): array
    {
        $schedule = (string) Settings::all()['check_schedule'];
        $label = __('Scheduled check', 'fluko-gpsr-for-woocommerce');

        if ($schedule === 'off') {
            return [$label => __('Off', 'fluko-gpsr-for-woocommerce')];
        }

        $next = ScheduledCheck::next();

        return [
            $label => $schedule === 'daily' ? __('Daily', 'fluko-gpsr-for-woocommerce') : __('Weekly', 'fluko-gpsr-for-woocommerce'),
            __('Next check', 'fluko-gpsr-for-woocommerce') => $next > 0 ? self::date($next) : '-',
            __('Report goes to', 'fluko-gpsr-for-woocommerce') => implode(', ', Settings::checkRecipients()),
        ];
    }

    private static function date(int $time): string
    {
        return wp_date(get_option('date_format') . ' ' . get_option('time_format'), $time) ?: '';
    }

    public function recheck(): void
    {
        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-gpsr-for-woocommerce'), 403);
        }

        check_admin_referer(self::RECHECK);
        $this->recount->reset();
        $this->recount->request();
        Flash::add('success', __('All products are being checked again in the background. The numbers update as the check goes.', 'fluko-gpsr-for-woocommerce'));
        wp_safe_redirect($this->info->settingsUrl());
        exit;
    }
}
