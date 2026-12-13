<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Domain\Recall;
use Fluko\Gpsr\Domain\RecallWording;
use Fluko\Gpsr\Frontend\RecallNotice;
use Fluko\Gpsr\Frontend\RecallStorefront;
use Fluko\Gpsr\Infrastructure\Recalls\AffectedOrders;
use Fluko\Gpsr\Infrastructure\Recalls\RecallMailer;
use Fluko\Gpsr\Infrastructure\Recalls\RecallRepository;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;
use Fluko\Gpsr\Kernel\PluginInfo;
use Fluko\Gpsr\Reports\CsvReport;

defined('ABSPATH') || exit;

/**
 * Recalls tab: prepare the recall notice of Article 36, publish it on the
 * shop, email the buyers of Article 35(1) and export what the authorities
 * and the Safety Business Gateway ask for. Whether a product is dangerous
 * and must be recalled stays the decision of the shop and the producer.
 */
final class RecallsTab implements Module
{
    public const SAVE = 'fluko_gpsr_save_recall';
    public const SEND = 'fluko_gpsr_send_recall';
    public const DELETE = 'fluko_gpsr_delete_recall';
    public const EXPORT = 'fluko_gpsr_export_recall';

    public const PORTAL_URL = 'https://ec.europa.eu/safety-gate/';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly RecallRepository $recalls,
        private readonly AffectedOrders $affected,
        private readonly RecallMailer $mailer,
        private readonly RecallNotice $notice,
        private readonly RecallSheet $sheet,
    ) {}

    public function register(): void
    {
        $this->hooks->action('admin_post_' . self::SAVE, [$this, 'save'], 10, 0);
        $this->hooks->action('admin_post_' . self::SEND, [$this, 'send'], 10, 0);
        $this->hooks->action('admin_post_' . self::DELETE, [$this, 'delete'], 10, 0);
        $this->hooks->action('admin_post_' . self::EXPORT, [$this, 'export'], 10, 0);
    }

    /**
     * @param array<string, int|string> $args
     */
    public function url(array $args = []): string
    {
        return add_query_arg($args, $this->info->settingsUrl('recalls'));
    }

    public static function exportUrl(int $id, string $format): string
    {
        return wp_nonce_url(add_query_arg([
            'action' => self::EXPORT,
            'id' => $id,
            'format' => $format,
        ], admin_url('admin-post.php')), self::EXPORT . '_' . $id);
    }

    public function render(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only routing.
        $edit = isset($_GET['edit']) ? sanitize_key(wp_unslash($_GET['edit'])) : '';

        if ($edit === 'new') {
            $this->renderForm(null);

            return;
        }

        $recall = $edit !== '' ? $this->recalls->get((int) $edit) : null;

        if ($recall !== null) {
            $this->renderForm($recall);

            return;
        }

        $this->renderList();
    }

    public static function statusLabel(Recall $recall): string
    {
        return match ($recall->status) {
            Recall::ACTIVE => __('Published', 'fluko-gpsr-for-woocommerce'),
            Recall::CLOSED => __('Closed', 'fluko-gpsr-for-woocommerce'),
            default => __('Draft', 'fluko-gpsr-for-woocommerce'),
        };
    }

    private static function statusBadge(Recall $recall): string
    {
        return match ($recall->status) {
            Recall::ACTIVE => 'fluko-badge fluko-badge--error',
            Recall::CLOSED => 'fluko-badge fluko-badge--ok',
            default => 'fluko-badge',
        };
    }

    private function renderList(): void
    {
        $recalls = $this->recalls->all();
        ?>
        <section class="fluko-admin__card">
            <div class="fluko-admin__card-head">
                <div>
                    <h2 class="fluko-admin__card-title"><?php esc_html_e('Recalls', 'fluko-gpsr-for-woocommerce'); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('When a product you sold turns out to be dangerous, prepare the recall notice here, publish it on the shop and email every buyer, as Articles 35 and 36 of the Regulation ask. Whether to recall stays your decision with the producer; report the recall in the Safety Business Gateway yourself.', 'fluko-gpsr-for-woocommerce'); ?></p>
                </div>
                <a class="fluko-btn <?php echo $recalls === [] ? 'fluko-btn--line' : 'fluko-btn--ink'; ?>" href="<?php echo esc_url($this->url(['edit' => 'new'])); ?>"><?php esc_html_e('Prepare a recall', 'fluko-gpsr-for-woocommerce'); ?></a>
            </div>

            <?php if ($recalls === []) : ?>
                <div class="fluko-admin__empty">
                    <p><?php esc_html_e('No recalls. Hopefully it stays that way.', 'fluko-gpsr-for-woocommerce'); ?></p>
                </div>
            <?php else : ?>
                <table class="fluko-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Recall', 'fluko-gpsr-for-woocommerce'); ?></th>
                            <th><?php esc_html_e('Status', 'fluko-gpsr-for-woocommerce'); ?></th>
                            <th><?php esc_html_e('Products', 'fluko-gpsr-for-woocommerce'); ?></th>
                            <th><?php esc_html_e('Buyers notified', 'fluko-gpsr-for-woocommerce'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recalls as $recall) : ?>
                            <tr>
                                <td data-label="<?php esc_attr_e('Recall', 'fluko-gpsr-for-woocommerce'); ?>">
                                    <a href="<?php echo esc_url($this->url(['edit' => $recall->id])); ?>"><?php echo esc_html($recall->title !== '' ? $recall->title : sprintf('#%d', $recall->id)); ?></a>
                                </td>
                                <td data-label="<?php esc_attr_e('Status', 'fluko-gpsr-for-woocommerce'); ?>">
                                    <span class="<?php echo esc_attr(self::statusBadge($recall)); ?>"><?php echo esc_html(self::statusLabel($recall)); ?></span>
                                    <?php if ($recall->isActive() && $recall->stopSales) : ?>
                                        <span class="fluko-badge"><?php esc_html_e('Sales stopped', 'fluko-gpsr-for-woocommerce'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="<?php esc_attr_e('Products', 'fluko-gpsr-for-woocommerce'); ?>"><?php echo esc_html(implode(', ', self::productNames($recall))); ?></td>
                                <td data-label="<?php esc_attr_e('Buyers notified', 'fluko-gpsr-for-woocommerce'); ?>">
                                    <?php
                                    echo esc_html((string) $recall->mailing['sent']);

                            if ($recall->mailing['failed'] > 0) {
                                /* translators: %d: number of emails that failed. */
                                echo ' <span class="fluko-badge fluko-badge--warning">' . esc_html(sprintf(__('%d failed', 'fluko-gpsr-for-woocommerce'), $recall->mailing['failed'])) . '</span>';
                            }
                            ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="fluko-admin__hint">
                    <?php
                    printf(
                        /* translators: %s: shortcode. */
                        esc_html__('List published recalls on a page of the shop with the shortcode %s.', 'fluko-gpsr-for-woocommerce'),
                        '<code>[' . esc_html(RecallStorefront::SHORTCODE) . ']</code>',
                    );
        ?>
                </p>
            <?php endif; ?>
        </section>
        <?php
    }

    /**
     * @return list<string>
     */
    private static function productNames(Recall $recall): array
    {
        $names = [];

        foreach ($recall->products as $id) {
            $product = wc_get_product($id);
            $names[] = $product instanceof \WC_Product ? wp_strip_all_tags($product->get_formatted_name()) : '#' . $id;
        }

        return $names;
    }

    private function renderForm(?Recall $recall): void
    {
        $text = static function (string $key, string $label, string $value, string $hint = '', string $type = 'text'): void {
            $id = 'fluko-gpsr-recall-' . str_replace('_', '-', $key);
            ?>
            <div class="fluko-admin__field">
                <label class="fluko-label" for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
                <?php if ($type === 'textarea') : ?>
                    <textarea class="fluko-field" id="<?php echo esc_attr($id); ?>" name="recall[<?php echo esc_attr($key); ?>]" rows="4" <?php echo $hint !== '' ? 'aria-describedby="' . esc_attr($id . '-hint') . '"' : ''; ?>><?php echo esc_textarea($value); ?></textarea>
                <?php else : ?>
                    <input class="fluko-field" type="<?php echo esc_attr($type); ?>" id="<?php echo esc_attr($id); ?>" name="recall[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($value); ?>" <?php echo $hint !== '' ? 'aria-describedby="' . esc_attr($id . '-hint') . '"' : ''; ?>>
                <?php endif; ?>
                <?php if ($hint !== '') : ?>
                    <p class="fluko-admin__field-hint" id="<?php echo esc_attr($id . '-hint'); ?>"><?php echo esc_html($hint); ?></p>
                <?php endif; ?>
            </div>
            <?php
        };
        $remedies = [
            'repair' => __('Repair', 'fluko-gpsr-for-woocommerce'),
            'replacement' => __('Replacement', 'fluko-gpsr-for-woocommerce'),
            'refund' => __('Refund of at least the price paid', 'fluko-gpsr-for-woocommerce'),
        ];
        $chosen = $recall->remedies ?? ['replacement', 'refund'];
        $wording = $recall !== null ? RecallWording::inRecall($recall) : [];
        $missing = $recall !== null ? $recall->missing() : [];
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-fluko-settings>
            <input type="hidden" name="action" value="<?php echo esc_attr(self::SAVE); ?>">
            <input type="hidden" name="recall[id]" value="<?php echo esc_attr((string) ($recall->id ?? 0)); ?>">
            <?php wp_nonce_field(self::SAVE); ?>
            <div class="fluko-admin__columns">
                <div class="fluko-admin__stack">
                    <section class="fluko-admin__card">
                        <h2 class="fluko-admin__card-title"><?php esc_html_e('What is recalled', 'fluko-gpsr-for-woocommerce'); ?></h2>
                        <div class="fluko-admin__fields">
                            <?php $text('title', __('Product name in the notice', 'fluko-gpsr-for-woocommerce'), $recall->title ?? '', __('As buyers know it, for example "Wooden train BB-60".', 'fluko-gpsr-for-woocommerce')); ?>
                            <?php $text('company', __('Company that recalls', 'fluko-gpsr-for-woocommerce'), $recall->company ?? (string) get_bloginfo('name')); ?>
                            <div class="fluko-admin__field">
                                <label class="fluko-label" for="fluko-gpsr-recall-products"><?php esc_html_e('Products and variations', 'fluko-gpsr-for-woocommerce'); ?></label>
                                <select class="wc-product-search fluko-gpsr-recall__products" multiple id="fluko-gpsr-recall-products" name="recall[products][]"
                                    data-placeholder="<?php esc_attr_e('Search for a product', 'fluko-gpsr-for-woocommerce'); ?>" data-action="woocommerce_json_search_products_and_variations"
                                    aria-describedby="fluko-gpsr-recall-products-hint">
                                    <?php foreach ($recall->products ?? [] as $id) : ?>
                                        <?php $product = wc_get_product($id); ?>
                                        <option value="<?php echo esc_attr((string) $id); ?>" selected><?php echo esc_html($product instanceof \WC_Product ? wp_strip_all_tags($product->get_formatted_name()) : '#' . $id); ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="fluko-admin__field-hint" id="fluko-gpsr-recall-products-hint"><?php esc_html_e('A product covers all of its variations; pick single variations when only they are affected.', 'fluko-gpsr-for-woocommerce'); ?></p>
                            </div>
                            <?php $text('batches', __('Batch or serial numbers', 'fluko-gpsr-for-woocommerce'), implode(', ', $recall->batches ?? []), __('Separated by commas. Leave empty when every batch is affected. Order lines without a recorded batch count as affected.', 'fluko-gpsr-for-woocommerce')); ?>
                            <?php $text('id_location', __('Where buyers find the number', 'fluko-gpsr-for-woocommerce'), $recall->idLocation ?? '', __('For example "On the label under the battery cover".', 'fluko-gpsr-for-woocommerce')); ?>
                            <div class="fluko-admin__row">
                                <?php $text('sold_from', __('Sold from', 'fluko-gpsr-for-woocommerce'), $recall->soldFrom ?? '', '', 'date'); ?>
                                <?php $text('sold_to', __('Sold until', 'fluko-gpsr-for-woocommerce'), $recall->soldTo ?? '', '', 'date'); ?>
                            </div>
                        </div>
                    </section>

                    <section class="fluko-admin__card">
                        <h2 class="fluko-admin__card-title"><?php esc_html_e('Danger and what to do', 'fluko-gpsr-for-woocommerce'); ?></h2>
                        <p class="fluko-admin__hint"><?php esc_html_e('Describe the danger plainly. The Regulation forbids words that play it down, such as "voluntary", "precautionary", "in rare situations" or a remark that no accidents were reported.', 'fluko-gpsr-for-woocommerce'); ?></p>
                        <div class="fluko-admin__fields">
                            <?php $text('hazard', __('Why is the product dangerous?', 'fluko-gpsr-for-woocommerce'), $recall->hazard ?? '', __('For example "The wheels can come off and a child can swallow them and choke."', 'fluko-gpsr-for-woocommerce'), 'textarea'); ?>
                            <?php $text('action', __('What buyers should do', 'fluko-gpsr-for-woocommerce'), $recall->action ?? '', __('The notice always starts with "Stop using the product immediately." Add how to return it or have it collected.', 'fluko-gpsr-for-woocommerce'), 'textarea'); ?>
                        </div>
                    </section>

                    <section class="fluko-admin__card">
                        <h2 class="fluko-admin__card-title"><?php esc_html_e('Remedies and contact', 'fluko-gpsr-for-woocommerce'); ?></h2>
                        <p class="fluko-admin__hint"><?php esc_html_e('Offer at least two remedies. One is enough only when the others are impossible or disproportionate; then say why. The remedy must cost the buyer nothing.', 'fluko-gpsr-for-woocommerce'); ?></p>
                        <div class="fluko-admin__fields">
                            <div class="fluko-admin__field" role="group" aria-label="<?php esc_attr_e('Remedies', 'fluko-gpsr-for-woocommerce'); ?>">
                                <?php foreach ($remedies as $key => $label) : ?>
                                    <label class="fluko-check">
                                        <input class="fluko-check__input" type="checkbox" name="recall[remedies][]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, $chosen, true)); ?>>
                                        <span><?php echo esc_html($label); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <?php $text('remedy_note', __('Why only one remedy', 'fluko-gpsr-for-woocommerce'), $recall->remedyNote ?? '', __('Only when you offer a single remedy. Buyers see this text in the notice.', 'fluko-gpsr-for-woocommerce'), 'textarea'); ?>
                            <?php $text('contact', __('Free contact for buyers', 'fluko-gpsr-for-woocommerce'), $recall->contact ?? (string) get_option('admin_email'), __('A free phone number, an email address or a web page that handles the recall.', 'fluko-gpsr-for-woocommerce')); ?>
                        </div>
                    </section>

                    <section class="fluko-admin__card">
                        <h2 class="fluko-admin__card-title"><?php esc_html_e('On the shop', 'fluko-gpsr-for-woocommerce'); ?></h2>
                        <div class="fluko-admin__fields">
                            <label class="fluko-switch">
                                <input type="checkbox" name="recall[stop_sales]" value="1" <?php checked($recall->stopSales ?? true); ?>>
                                <span class="fluko-switch__text">
                                    <strong><?php esc_html_e('Stop selling the recalled products', 'fluko-gpsr-for-woocommerce'); ?></strong>
                                    <small><?php esc_html_e('While the recall is published, the products cannot be added to the cart.', 'fluko-gpsr-for-woocommerce'); ?></small>
                                </span>
                            </label>
                            <label class="fluko-switch">
                                <input type="checkbox" name="recall[ordered]" value="1" <?php checked($recall->ordered ?? false); ?>>
                                <span class="fluko-switch__text">
                                    <strong><?php esc_html_e('Ordered by an authority', 'fluko-gpsr-for-woocommerce'); ?></strong>
                                    <small><?php esc_html_e('The notice then says that the recall follows a decision of the market surveillance authority.', 'fluko-gpsr-for-woocommerce'); ?></small>
                                </span>
                            </label>
                        </div>
                    </section>

                    <?php if ($recall !== null) : ?>
                        <section class="fluko-admin__card">
                            <h2 class="fluko-admin__card-title"><?php esc_html_e('Preview', 'fluko-gpsr-for-woocommerce'); ?></h2>
                            <p class="fluko-admin__hint"><?php esc_html_e('As buyers see it in the email. On the shop it takes the look of your theme. Save to update the preview.', 'fluko-gpsr-for-woocommerce'); ?></p>
                            <div class="fluko-gpsr-recall-preview">
                                <?php echo $this->notice->render($recall, 'email'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the template escapes every value.?>
                            </div>
                        </section>
                    <?php endif; ?>
                </div>

                <aside class="fluko-admin__stack">
                    <?php $this->renderStatus($recall, $wording, $missing); ?>
                    <?php if ($recall !== null && $recall->status !== Recall::DRAFT) : ?>
                        <?php $this->renderBuyers($recall); ?>
                    <?php endif; ?>
                    <section class="fluko-admin__card fluko-admin__card--soft">
                        <h2 class="fluko-admin__card-title"><?php esc_html_e('Authorities', 'fluko-gpsr-for-woocommerce'); ?></h2>
                        <p class="fluko-admin__hint"><?php esc_html_e('Report a dangerous product and its recall to the authorities in the Safety Business Gateway on the Safety Gate portal. The data sheet holds what the form asks for.', 'fluko-gpsr-for-woocommerce'); ?></p>
                        <div class="fluko-admin__actions">
                            <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(self::PORTAL_URL); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Safety Gate portal', 'fluko-gpsr-for-woocommerce'); ?></a>
                            <?php if ($recall !== null) : ?>
                                <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(self::exportUrl($recall->id, 'sheet')); ?>" target="_blank"><?php esc_html_e('Data sheet', 'fluko-gpsr-for-woocommerce'); ?></a>
                            <?php endif; ?>
                            <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($this->url()); ?>"><?php esc_html_e('Back to the recalls', 'fluko-gpsr-for-woocommerce'); ?></a>
                        </div>
                    </section>
                    <?php if ($recall !== null && $recall->status === Recall::DRAFT) : ?>
                        <section class="fluko-admin__card">
                            <h2 class="fluko-admin__card-title"><?php esc_html_e('Delete', 'fluko-gpsr-for-woocommerce'); ?></h2>
                            <p class="fluko-admin__hint"><?php esc_html_e('Only drafts can be deleted. A published recall stays on record; close it when it is over.', 'fluko-gpsr-for-woocommerce'); ?></p>
                            <div class="fluko-admin__actions">
                                <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm" form="fluko-gpsr-delete-recall" data-fluko-confirm="<?php esc_attr_e('Delete this draft? It cannot be restored.', 'fluko-gpsr-for-woocommerce'); ?>"><?php esc_html_e('Delete draft', 'fluko-gpsr-for-woocommerce'); ?></button>
                            </div>
                        </section>
                    <?php endif; ?>
                </aside>
            </div>
        </form>
        <?php if ($recall !== null && $recall->status === Recall::DRAFT) : ?>
            <form id="fluko-gpsr-delete-recall" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" hidden>
                <input type="hidden" name="action" value="<?php echo esc_attr(self::DELETE); ?>">
                <input type="hidden" name="id" value="<?php echo esc_attr((string) $recall->id); ?>">
                <?php wp_nonce_field(self::DELETE . '_' . $recall->id); ?>
            </form>
        <?php endif; ?>
        <?php if ($recall !== null && $recall->isActive()) : ?>
            <form id="fluko-gpsr-send-recall" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" hidden>
                <input type="hidden" name="action" value="<?php echo esc_attr(self::SEND); ?>">
                <input type="hidden" name="id" value="<?php echo esc_attr((string) $recall->id); ?>">
                <?php wp_nonce_field(self::SEND . '_' . $recall->id); ?>
            </form>
        <?php endif; ?>
        <?php
    }

    /**
     * @param list<string> $wording
     * @param list<string> $missing
     */
    private function renderStatus(?Recall $recall, array $wording, array $missing): void
    {
        $status = $recall->status ?? Recall::DRAFT;
        ?>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Status', 'fluko-gpsr-for-woocommerce'); ?></h2>
            <?php if ($recall !== null) : ?>
                <p><span class="<?php echo esc_attr(self::statusBadge($recall)); ?>"><?php echo esc_html(self::statusLabel($recall)); ?></span></p>
            <?php endif; ?>
            <?php if ($wording !== []) : ?>
                <div class="fluko-gpsr-recall__issues" role="alert">
                    <strong><?php esc_html_e('Words that play down the risk', 'fluko-gpsr-for-woocommerce'); ?></strong>
                    <p class="fluko-admin__hint"><?php echo esc_html(implode(', ', $wording)); ?></p>
                </div>
            <?php endif; ?>
            <?php if ($status === Recall::DRAFT && $missing !== []) : ?>
                <p class="fluko-admin__hint"><?php echo esc_html(self::missingText($missing)); ?></p>
            <?php endif; ?>
            <div class="fluko-admin__actions">
                <?php if ($status === Recall::DRAFT) : ?>
                    <button type="submit" class="fluko-btn fluko-btn--line" name="recall[do]" value="save"><?php esc_html_e('Save draft', 'fluko-gpsr-for-woocommerce'); ?></button>
                    <button type="submit" class="fluko-btn fluko-btn--accent" name="recall[do]" value="publish" data-fluko-confirm="<?php esc_attr_e('Publish the recall? The notice appears on the product pages and on the recalls page.', 'fluko-gpsr-for-woocommerce'); ?>"><?php esc_html_e('Publish', 'fluko-gpsr-for-woocommerce'); ?></button>
                <?php elseif ($status === Recall::ACTIVE) : ?>
                    <button type="submit" class="fluko-btn fluko-btn--ink" name="recall[do]" value="save"><?php esc_html_e('Save', 'fluko-gpsr-for-woocommerce'); ?></button>
                    <button type="submit" class="fluko-btn fluko-btn--line" name="recall[do]" value="close" data-fluko-confirm="<?php esc_attr_e('Close the recall? The notice leaves the product pages and sales resume.', 'fluko-gpsr-for-woocommerce'); ?>"><?php esc_html_e('Close recall', 'fluko-gpsr-for-woocommerce'); ?></button>
                <?php else : ?>
                    <button type="submit" class="fluko-btn fluko-btn--line" name="recall[do]" value="reopen"><?php esc_html_e('Publish again', 'fluko-gpsr-for-woocommerce'); ?></button>
                <?php endif; ?>
            </div>
        </section>
        <?php
    }

    private function renderBuyers(Recall $recall): void
    {
        // Counting runs on the order tables only; the full list with units and batches is in the CSV.
        $orders = count($this->affected->orderIds($recall));
        $pending = $recall->isActive() ? $this->mailer->pendingCount($recall) : 0;
        $running = $this->mailer->isRunning($recall->id);
        ?>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Buyers', 'fluko-gpsr-for-woocommerce'); ?></h2>
            <p class="fluko-admin__hint">
                <?php
                /* translators: %d: number of orders. */
                echo esc_html(sprintf(_n('%d paid order in the sales period contains a recalled product.', '%d paid orders in the sales period contain a recalled product.', $orders, 'fluko-gpsr-for-woocommerce'), $orders));
        echo ' ' . esc_html__('Lines without a recorded batch count as affected.', 'fluko-gpsr-for-woocommerce');
        ?>
            </p>
            <p class="fluko-admin__hint">
                <?php
        /* translators: 1: emails sent, 2: emails failed. */
        echo esc_html(sprintf(__('Notices sent: %1$d, failed: %2$d.', 'fluko-gpsr-for-woocommerce'), $recall->mailing['sent'], $recall->mailing['failed']));

        if ($running) {
            echo ' ' . esc_html__('Sending in the background.', 'fluko-gpsr-for-woocommerce');
        }
        ?>
            </p>
            <div class="fluko-admin__actions">
                <?php if ($recall->isActive() && $pending > 0 && ! $running) : ?>
                    <button type="submit" class="fluko-btn fluko-btn--accent fluko-btn--sm" form="fluko-gpsr-send-recall"
                        data-fluko-confirm="<?php /* translators: %d: number of buyers. */ echo esc_attr(sprintf(_n('Email the recall notice to %d buyer now?', 'Email the recall notice to %d buyers now?', $pending, 'fluko-gpsr-for-woocommerce'), $pending)); ?>">
                        <?php /* translators: %d: number of buyers. */ echo esc_html(sprintf(_n('Email %d buyer', 'Email %d buyers', $pending, 'fluko-gpsr-for-woocommerce'), $pending)); ?>
                    </button>
                <?php endif; ?>
                <?php if ($recall->isActive() && $recall->mailing['failed'] > 0 && ! $running) : ?>
                    <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm" form="fluko-gpsr-send-recall" name="retry" value="1"><?php esc_html_e('Try the failed ones again', 'fluko-gpsr-for-woocommerce'); ?></button>
                <?php endif; ?>
                <?php if ($orders > 0) : ?>
                    <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(self::exportUrl($recall->id, 'csv')); ?>"><?php esc_html_e('Buyers as CSV', 'fluko-gpsr-for-woocommerce'); ?></a>
                <?php endif; ?>
            </div>
        </section>
        <?php
    }

    /**
     * @param list<string> $missing
     */
    private static function missingText(array $missing): string
    {
        $labels = [
            'title' => __('product name', 'fluko-gpsr-for-woocommerce'),
            'company' => __('company', 'fluko-gpsr-for-woocommerce'),
            'products' => __('products', 'fluko-gpsr-for-woocommerce'),
            'hazard' => __('danger', 'fluko-gpsr-for-woocommerce'),
            'action' => __('what buyers should do', 'fluko-gpsr-for-woocommerce'),
            'remedies' => __('a second remedy or the reason for one', 'fluko-gpsr-for-woocommerce'),
            'contact' => __('contact', 'fluko-gpsr-for-woocommerce'),
        ];

        /* translators: %s: list of missing parts. */
        return sprintf(__('Before publishing, fill in: %s.', 'fluko-gpsr-for-woocommerce'), implode(', ', array_map(static fn(string $key): string => $labels[$key] ?? $key, $missing)));
    }

    private function allowed(): void
    {
        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-gpsr-for-woocommerce'), 403);
        }
    }

    public function save(): void
    {
        $this->allowed();
        check_admin_referer(self::SAVE);

        $raw = isset($_POST['recall']) && is_array($_POST['recall']) ? wp_unslash($_POST['recall']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitised below.
        $id = absint($raw['id'] ?? 0);
        $stored = $id > 0 ? $this->recalls->get($id) : null;

        if ($id > 0 && $stored === null) {
            Flash::add('error', __('This recall no longer exists.', 'fluko-gpsr-for-woocommerce'));
            wp_safe_redirect($this->url());
            exit;
        }

        $field = static fn(string $key): string => sanitize_text_field((string) ($raw[$key] ?? ''));
        $area = static fn(string $key): string => sanitize_textarea_field((string) ($raw[$key] ?? ''));
        $recall = Recall::fromArray([
            'id' => $id,
            'title' => $field('title'),
            'company' => $field('company'),
            'products' => array_map('absint', is_array($raw['products'] ?? null) ? $raw['products'] : []),
            'batches' => array_map('sanitize_text_field', explode(',', $field('batches'))),
            'sold_from' => $field('sold_from'),
            'sold_to' => $field('sold_to'),
            'id_location' => $field('id_location'),
            'hazard' => $area('hazard'),
            'action' => $area('action'),
            'remedies' => array_map('sanitize_key', is_array($raw['remedies'] ?? null) ? $raw['remedies'] : []),
            'remedy_note' => $area('remedy_note'),
            'contact' => $field('contact'),
            'ordered' => ! empty($raw['ordered']),
            'stop_sales' => ! empty($raw['stop_sales']),
            'status' => $stored->status ?? Recall::DRAFT,
            'date' => $stored->date ?? '',
            'mailing' => $stored->mailing ?? [],
        ]);
        $do = sanitize_key((string) ($raw['do'] ?? 'save'));
        $wording = RecallWording::inRecall($recall);

        $goesLive = in_array($do, ['publish', 'reopen'], true) || ($recall->isActive() && $do === 'save');
        $problems = $goesLive ? $recall->missing() : [];

        if ($goesLive && ($problems !== [] || $wording !== [])) {
            // A published notice stays as it was; a draft keeps the new text for fixing.
            if ($stored === null || ! $stored->isActive()) {
                $recall = $this->recalls->save($recall->with(['status' => $recall->status === Recall::CLOSED ? Recall::CLOSED : Recall::DRAFT]));
            }

            Flash::add('error', $wording !== []
                /* translators: %s: list of words. */
                ? sprintf(__('Not published: the notice plays down the risk with %s. Rewrite these parts.', 'fluko-gpsr-for-woocommerce'), implode(', ', $wording))
                : self::missingText($problems));
            wp_safe_redirect($recall->id > 0 ? $this->url(['edit' => $recall->id]) : $this->url(['edit' => 'new']));
            exit;
        }

        $changes = match ($do) {
            'publish', 'reopen' => ['status' => Recall::ACTIVE, 'date' => $recall->date !== '' ? $recall->date : wp_date('Y-m-d')],
            'close' => ['status' => Recall::CLOSED],
            default => [],
        };
        $recall = $this->recalls->save($recall->with($changes));

        Flash::add('success', match ($do) {
            'publish', 'reopen' => __('Recall published. Now email the buyers and report the recall in the Safety Business Gateway.', 'fluko-gpsr-for-woocommerce'),
            'close' => __('Recall closed. The notice left the product pages.', 'fluko-gpsr-for-woocommerce'),
            default => __('Recall saved.', 'fluko-gpsr-for-woocommerce'),
        });
        wp_safe_redirect($this->url(['edit' => $recall->id]));
        exit;
    }

    public function send(): void
    {
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $this->allowed();
        check_admin_referer(self::SEND . '_' . $id);
        $recall = $this->recalls->get($id);

        if ($recall === null || ! $recall->isActive()) {
            Flash::add('error', __('Only a published recall can be emailed.', 'fluko-gpsr-for-woocommerce'));
        } else {
            $this->mailer->start($recall, ! empty($_POST['retry']));
            Flash::add('success', __('The notices are being sent in the background. Each order gets a note when its email goes out.', 'fluko-gpsr-for-woocommerce'));
        }

        wp_safe_redirect($this->url(['edit' => $id]));
        exit;
    }

    public function delete(): void
    {
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $this->allowed();
        check_admin_referer(self::DELETE . '_' . $id);
        $recall = $this->recalls->get($id);

        if ($recall !== null && $recall->status === Recall::DRAFT) {
            $this->recalls->delete($id);
            Flash::add('success', __('Draft deleted.', 'fluko-gpsr-for-woocommerce'));
        }

        wp_safe_redirect($this->url());
        exit;
    }

    public function export(): void
    {
        $id = isset($_GET['id']) ? absint($_GET['id']) : 0;

        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-gpsr-for-woocommerce'), 403);
        }

        check_admin_referer(self::EXPORT . '_' . $id);
        $recall = $this->recalls->get($id);

        if ($recall === null) {
            wp_die(esc_html__('This recall no longer exists.', 'fluko-gpsr-for-woocommerce'), 404);
        }

        $format = isset($_GET['format']) ? sanitize_key(wp_unslash($_GET['format'])) : 'csv';
        $lines = $this->affected->lines($recall);
        nocache_headers();

        if ($format === 'sheet') {
            header('Content-Type: text/html; charset=' . get_option('blog_charset'));
            $this->sheet->render($recall, $lines, $this->url(['edit' => $recall->id]));
            exit;
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="recall-' . $recall->id . '-buyers-' . wp_date('Y-m-d') . '.csv"');
        header('X-Content-Type-Options: nosniff');
        $out = fopen('php://output', 'w');

        if ($out === false) {
            exit;
        }

        fputcsv($out, [
            __('Order', 'fluko-gpsr-for-woocommerce'),
            __('Date', 'fluko-gpsr-for-woocommerce'),
            __('Name', 'fluko-gpsr-for-woocommerce'),
            __('Email', 'fluko-gpsr-for-woocommerce'),
            __('Phone', 'fluko-gpsr-for-woocommerce'),
            __('Country', 'fluko-gpsr-for-woocommerce'),
            __('Product', 'fluko-gpsr-for-woocommerce'),
            __('Batch', 'fluko-gpsr-for-woocommerce'),
            __('Quantity', 'fluko-gpsr-for-woocommerce'),
            __('Notice', 'fluko-gpsr-for-woocommerce'),
        ], ',', '"', '');

        foreach ($lines as $line) {
            $order = wc_get_order($line['order_id']);
            $notice = $order instanceof \WC_Order ? (string) $order->get_meta(RecallMailer::metaKey($recall->id)) : '';
            fputcsv($out, array_map([CsvReport::class, 'cell'], [
                $line['number'],
                $line['date'],
                $line['name'],
                $line['email'],
                $line['phone'],
                $line['country'],
                $line['product'],
                $line['batch'] !== '' ? $line['batch'] : __('not recorded', 'fluko-gpsr-for-woocommerce'),
                (string) $line['quantity'],
                $notice,
            ]), ',', '"', '');
        }

        fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output stream.
        exit;
    }
}
