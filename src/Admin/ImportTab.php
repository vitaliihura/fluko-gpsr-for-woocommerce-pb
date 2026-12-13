<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\Party;
use Fluko\Gpsr\Domain\PartyRole;
use Fluko\Gpsr\Infrastructure\Directory\DirectoryCsv;
use Fluko\Gpsr\Infrastructure\Directory\PartyRepository;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;
use Fluko\Gpsr\Kernel\PluginInfo;
use Fluko\Gpsr\Migration\Transfer;

defined('ABSPATH') || exit;

/**
 * WooCommerce > Fluko GPSR > Import: moving data over from another GPSR plugin,
 * the directory as a CSV file and a pointer to the product CSV columns.
 *
 * Both imports go in two steps: a check that shows what would change, then
 * the import itself. The check result waits in a transient of the user.
 */
final class ImportTab implements Module
{
    public const PLAN = 'fluko_gpsr_transfer_plan';
    public const START = 'fluko_gpsr_transfer_start';
    public const EXPORT = 'fluko_gpsr_directory_export';
    public const CHECK = 'fluko_gpsr_directory_check';
    public const APPLY = 'fluko_gpsr_directory_apply';
    private const PLAN_KEY = 'fluko_gpsr_plan_';
    private const PREVIEW_KEY = 'fluko_gpsr_directory_';
    private const MAX_BYTES = 1048576;

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly Transfer $transfer,
        private readonly DirectoryCsv $csv,
        private readonly PartyRepository $parties,
    ) {}

    public function register(): void
    {
        foreach ([self::PLAN => 'plan', self::START => 'start', self::EXPORT => 'export', self::CHECK => 'check', self::APPLY => 'apply'] as $action => $method) {
            $this->hooks->action('admin_post_' . $action, [$this, $method], 10, 0);
        }

        $this->hooks->action('admin_init', [$this, 'registerImporter'], 10, 0);
    }

    /**
     * An entry under Tools > Import that leads here.
     */
    public function registerImporter(): void
    {
        if (! function_exists('register_importer')) {
            require_once ABSPATH . 'wp-admin/includes/import.php';
        }

        register_importer(
            'fluko-gpsr',
            __('GPSR data (Fluko)', 'fluko-gpsr-for-woocommerce'),
            __('Manufacturers and responsible persons from a CSV file, or product safety data from Germanized, German Market, WP Desk GPSR or Euverify.', 'fluko-gpsr-for-woocommerce'),
            function (): void {
                printf(
                    '<div class="wrap"><h1>%s</h1><p><a class="button button-primary" href="%s">%s</a></p></div>',
                    esc_html__('GPSR data (Fluko)', 'fluko-gpsr-for-woocommerce'),
                    esc_url($this->url()),
                    esc_html__('Open the import page', 'fluko-gpsr-for-woocommerce'),
                );
            },
        );
    }

    /**
     * @param array<string, int|string> $args
     */
    public function url(array $args = []): string
    {
        return add_query_arg($args, $this->info->settingsUrl('import'));
    }

    public function render(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read only routing.
        $view = isset($_GET['view']) ? sanitize_key(wp_unslash($_GET['view'])) : '';
        // phpcs:enable
        $plan = $view === 'plan' ? get_transient(self::PLAN_KEY . get_current_user_id()) : false;
        $preview = $view === 'directory' ? get_transient(self::PREVIEW_KEY . get_current_user_id()) : false;
        $preview = is_array($preview) ? DirectoryCsv::rows($preview) : null;
        ?>
        <div class="fluko-admin__columns">
            <div class="fluko-admin__stack">
                <?php
                if (is_array($plan)) {
                    $this->renderPlan($plan);
                } elseif ($preview !== null) {
                    $this->renderPreview($preview);
                } else {
                    $this->renderSources();
                    $this->renderDirectory();
                }
        ?>
            </div>
            <aside class="fluko-admin__stack">
                <section class="fluko-admin__card">
                    <h2 class="fluko-admin__card-title"><?php esc_html_e('Products in a spreadsheet', 'fluko-gpsr-for-woocommerce'); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('The product export and import of WooCommerce have GPSR columns: manufacturer, responsible person and importer by name, type or model, warnings, pictograms, documents and the outside GPSR mark. An empty cell means the product takes the value from its brand, category, a rule or the store.', 'fluko-gpsr-for-woocommerce'); ?></p>
                    <div class="fluko-admin__actions">
                        <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(admin_url('edit.php?post_type=product&page=product_exporter')); ?>"><?php esc_html_e('Export products', 'fluko-gpsr-for-woocommerce'); ?></a>
                        <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url(admin_url('edit.php?post_type=product&page=product_importer')); ?>"><?php esc_html_e('Import products', 'fluko-gpsr-for-woocommerce'); ?></a>
                    </div>
                    <p class="fluko-admin__more"><?php esc_html_e('Import the directory first: contacts in the product file are found by name.', 'fluko-gpsr-for-woocommerce'); ?></p>
                </section>
            </aside>
        </div>
        <?php
    }

    private function renderSources(): void
    {
        $state = $this->transfer->state();
        $running = $this->transfer->isRunning();
        ?>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Move from another plugin', 'fluko-gpsr-for-woocommerce'); ?></h2>
            <p class="fluko-admin__hint"><?php esc_html_e('Copies manufacturers, responsible persons, warnings and documents. First a check shows what would move, nothing changes until you start. Values products already have here are kept, and the other plugin keeps its data.', 'fluko-gpsr-for-woocommerce'); ?></p>

            <?php if ($running) : ?>
                <div class="fluko-admin__message fluko-admin__message--warning" role="status">
                    <p>
                        <?php
                        /* translators: 1: plugin name, 2: number of products. */
                        echo esc_html(sprintf(__('Moving data from %1$s in the background: %2$d products so far.', 'fluko-gpsr-for-woocommerce'), $this->sourceLabel($state['source']), $state['products']));
                ?>
                    </p>
                </div>
            <?php endif; ?>

            <ul class="fluko-checks">
                <?php foreach ($this->transfer->sources() as $source) : ?>
                    <?php $count = $source->count(); ?>
                    <li data-state="<?php echo esc_attr($count > 0 ? 'warning' : 'off'); ?>">
                        <strong><?php echo esc_html($source->label()); ?></strong>
                        <?php if ($count > 0) : ?>
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="fluko-checks__action">
                                <input type="hidden" name="action" value="<?php echo esc_attr(self::PLAN); ?>">
                                <input type="hidden" name="source" value="<?php echo esc_attr($source->id()); ?>">
                                <?php wp_nonce_field(self::PLAN); ?>
                                <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm" <?php disabled($running); ?>><?php esc_html_e('Check what moves', 'fluko-gpsr-for-woocommerce'); ?></button>
                            </form>
                        <?php endif; ?>
                        <span class="fluko-checks__detail">
                            <?php
                    echo esc_html($count > 0
                        /* translators: %s: number of products and variations. */
                        ? sprintf(_n('Data found on %s product or variation.', 'Data found on %s products and variations.', $count, 'fluko-gpsr-for-woocommerce'), number_format_i18n($count))
                        : __('No data found.', 'fluko-gpsr-for-woocommerce'));
                    ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
        <?php
        if (! $running && $state['finished'] > 0) {
            $this->renderResult($state);
        }
    }

    /**
     * @param array<string, mixed> $state
     */
    private function renderResult(array $state): void
    {
        $created = array_filter(array_map(fn(int $id): ?Party => $this->parties->find($id), $state['created']));
        ?>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Last move', 'fluko-gpsr-for-woocommerce'); ?></h2>
            <p>
                <?php
                echo esc_html(sprintf(
                    /* translators: 1: plugin name, 2: date, 3: number of products. */
                    _n('From %1$s on %2$s: %3$d product filled in.', 'From %1$s on %2$s: %3$d products filled in.', $state['products'], 'fluko-gpsr-for-woocommerce'),
                    $this->sourceLabel($state['source']),
                    wp_date((string) get_option('date_format'), $state['finished']),
                    $state['products'],
                ));
        ?>
                <?php if ($state['kept'] > 0) : ?>
                    <?php
            /* translators: %d: number of values. */
            echo esc_html(sprintf(_n('%d value was kept because it was already set here.', '%d values were kept because they were already set here.', $state['kept'], 'fluko-gpsr-for-woocommerce'), $state['kept']));
                    ?>
                <?php endif; ?>
                <?php if ($state['missing_documents'] > 0) : ?>
                    <?php
            /* translators: %d: number of documents. */
            echo esc_html(sprintf(_n('%d document link is not in the media library and was left out.', '%d document links are not in the media library and were left out.', $state['missing_documents'], 'fluko-gpsr-for-woocommerce'), $state['missing_documents']));
                    ?>
                <?php endif; ?>
            </p>
        <?php if ($created !== []) : ?>
            <p class="fluko-admin__hint"><?php esc_html_e('New contacts in the directory. Check their addresses, especially those split out of one block of text:', 'fluko-gpsr-for-woocommerce'); ?></p>
            <ul class="fluko-checks">
                <?php foreach ($created as $party) : ?>
                    <li <?php echo $party->isComplete() ? '' : 'data-state="warning"'; ?>>
                        <strong><?php echo esc_html($party->name); ?></strong>
                        <a class="fluko-checks__action" href="<?php echo esc_url(add_query_arg('edit', $party->id, $this->info->settingsUrl('directory'))); ?>"><?php echo esc_html_x('Check', 'link: open a new contact to check it', 'fluko-gpsr-for-woocommerce'); ?></a>
                        <span class="fluko-checks__detail"><?php echo esc_html(Labels::role($party->role) . ', ' . self::oneLine($party->toArray())); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        </section>
        <?php
    }

    /**
     * @param array<string, mixed> $plan
     */
    private function renderPlan(array $plan): void
    {
        $label = $this->sourceLabel((string) $plan['source']);
        $source = $this->transfer->source((string) $plan['source']);
        $fields = [
            Field::Manufacturer->value => __('Manufacturer', 'fluko-gpsr-for-woocommerce'),
            Field::ResponsiblePerson->value => __('EU responsible person', 'fluko-gpsr-for-woocommerce'),
            Field::Importer->value => __('Importer', 'fluko-gpsr-for-woocommerce'),
            Field::Warnings->value => __('Warnings and safety information', 'fluko-gpsr-for-woocommerce'),
            Field::Documents->value => __('Documents', 'fluko-gpsr-for-woocommerce'),
        ];
        ?>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title">
                <?php
                /* translators: %s: plugin name. */
                echo esc_html(sprintf(__('What moves from %s', 'fluko-gpsr-for-woocommerce'), $label));
        ?>
            </h2>
            <p class="fluko-admin__hint">
                <?php
        /* translators: %s: date and time. */
        echo esc_html(sprintf(__('Checked %s. Nothing has changed yet.', 'fluko-gpsr-for-woocommerce'), wp_date((string) get_option('date_format') . ' ' . (string) get_option('time_format'), (int) $plan['created'])));
        ?>
            </p>
            <dl class="fluko-facts">
                <dt><?php esc_html_e('Products and variations', 'fluko-gpsr-for-woocommerce'); ?></dt>
                <dd><?php echo esc_html(number_format_i18n((int) $plan['products'])); ?></dd>
                <?php if ((int) $plan['terms'] > 0) : ?>
                    <dt><?php esc_html_e('Brands', 'fluko-gpsr-for-woocommerce'); ?></dt>
                    <dd><?php echo esc_html(number_format_i18n((int) $plan['terms'])); ?></dd>
                <?php endif; ?>
                <?php if ($plan['defaults'] !== []) : ?>
                    <dt><?php esc_html_e('Store defaults', 'fluko-gpsr-for-woocommerce'); ?></dt>
                    <dd><?php echo esc_html(implode(', ', array_map(static fn(string $field): string => $fields[$field] ?? $field, $plan['defaults']))); ?></dd>
                <?php endif; ?>
            </dl>

            <?php if ($plan['fill'] !== [] || $plan['keep'] !== []) : ?>
                <p class="fluko-admin__hint"><?php esc_html_e('Kept means the product, brand or store already has its own value here, and it stays.', 'fluko-gpsr-for-woocommerce'); ?></p>
                <div class="fluko-scroll fluko-scroll--framed">
                    <table class="fluko-table">
                        <thead>
                            <tr>
                                <th scope="col"><?php esc_html_e('Field', 'fluko-gpsr-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('Will be filled', 'fluko-gpsr-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('Kept', 'fluko-gpsr-for-woocommerce'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($fields as $key => $name) : ?>
                                <?php
                        if (! isset($plan['fill'][$key]) && ! isset($plan['keep'][$key])) {
                            continue;
                        }
                                ?>
                                <tr>
                                    <td data-label="<?php esc_attr_e('Field', 'fluko-gpsr-for-woocommerce'); ?>"><?php echo esc_html($name); ?></td>
                                    <td data-label="<?php esc_attr_e('Will be filled', 'fluko-gpsr-for-woocommerce'); ?>"><?php echo esc_html(number_format_i18n((int) ($plan['fill'][$key] ?? 0))); ?></td>
                                    <td data-label="<?php esc_attr_e('Kept', 'fluko-gpsr-for-woocommerce'); ?>"><?php echo esc_html(number_format_i18n((int) ($plan['keep'][$key] ?? 0))); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($plan['parties'] !== []) : ?>
            <section class="fluko-admin__card">
                <h2 class="fluko-admin__card-title"><?php esc_html_e('Contacts', 'fluko-gpsr-for-woocommerce'); ?></h2>
                <p class="fluko-admin__hint"><?php esc_html_e('One directory record per role and name, with the address as it will be saved. Addresses split out of one block of text are a best guess: check them in the directory after the move.', 'fluko-gpsr-for-woocommerce'); ?></p>
                <div class="fluko-scroll fluko-scroll--framed">
                    <table class="fluko-table">
                        <thead>
                            <tr>
                                <th scope="col"><?php esc_html_e('Contact', 'fluko-gpsr-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('Role', 'fluko-gpsr-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('Address', 'fluko-gpsr-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('In the directory', 'fluko-gpsr-for-woocommerce'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($plan['parties'] as $party) : ?>
                                <?php $role = PartyRole::tryFrom((string) $party['role']); ?>
                                <tr>
                                    <td data-label="<?php esc_attr_e('Contact', 'fluko-gpsr-for-woocommerce'); ?>"><strong><?php echo esc_html((string) ($party['data']['name'] ?? '')); ?></strong></td>
                                    <td data-label="<?php esc_attr_e('Role', 'fluko-gpsr-for-woocommerce'); ?>"><?php echo esc_html($role !== null ? Labels::role($role) : ''); ?></td>
                                    <td data-label="<?php esc_attr_e('Address', 'fluko-gpsr-for-woocommerce'); ?>"><?php echo esc_html(self::oneLine($party['data'])); ?></td>
                                    <td data-label="<?php esc_attr_e('In the directory', 'fluko-gpsr-for-woocommerce'); ?>">
                                        <?php if ((int) $party['existing'] > 0) : ?>
                                            <span class="fluko-badge"><?php esc_html_e('Already there', 'fluko-gpsr-for-woocommerce'); ?></span>
                                        <?php elseif ($party['from_text']) : ?>
                                            <span class="fluko-badge fluko-badge--warning"><?php esc_html_e('New, check the address', 'fluko-gpsr-for-woocommerce'); ?></span>
                                        <?php else : ?>
                                            <span class="fluko-badge fluko-badge--ok"><?php esc_html_e('New', 'fluko-gpsr-for-woocommerce'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>

        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Not moved', 'fluko-gpsr-for-woocommerce'); ?></h2>
            <ul class="fluko-checks">
                <?php if ((int) $plan['missing_documents'] > 0) : ?>
                    <li data-state="warning">
                        <strong>
                            <?php
                    /* translators: %d: number of documents. */
                    echo esc_html(sprintf(_n('%d document link outside the media library', '%d document links outside the media library', (int) $plan['missing_documents'], 'fluko-gpsr-for-woocommerce'), (int) $plan['missing_documents']));
                    ?>
                        </strong>
                        <span class="fluko-checks__detail"><?php esc_html_e('Documents are attached from the media library here. Upload these files and add them to the products.', 'fluko-gpsr-for-woocommerce'); ?></span>
                    </li>
                <?php endif; ?>
                <?php foreach ($source !== null ? $source->leftovers() : [] as $leftover) : ?>
                    <li data-state="off"><span class="fluko-checks__detail"><?php echo esc_html($leftover); ?></span></li>
                <?php endforeach; ?>
            </ul>
        </section>

        <div class="fluko-admin__actions">
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::START); ?>">
                <input type="hidden" name="source" value="<?php echo esc_attr((string) $plan['source']); ?>">
                <?php wp_nonce_field(self::START); ?>
                <button type="submit" class="fluko-btn fluko-btn--ink" <?php disabled((int) $plan['products'] === 0 && (int) $plan['terms'] === 0 && $plan['defaults'] === []); ?>><?php esc_html_e('Move the data', 'fluko-gpsr-for-woocommerce'); ?></button>
            </form>
            <a class="fluko-btn fluko-btn--line" href="<?php echo esc_url($this->url()); ?>"><?php esc_html_e('Cancel', 'fluko-gpsr-for-woocommerce'); ?></a>
        </div>
        <?php
    }

    private function renderDirectory(): void
    {
        ?>
        <section class="fluko-admin__card" id="directory-csv">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Directory as CSV', 'fluko-gpsr-for-woocommerce'); ?></h2>
            <p class="fluko-admin__hint"><?php esc_html_e('Download the directory, edit it in a spreadsheet and upload it again. A row with an ID changes that contact, a row without one changes the contact with the same role and name or adds a new one. Roles: manufacturer, responsible_person, importer. Countries as two-letter codes. Nothing is deleted.', 'fluko-gpsr-for-woocommerce'); ?></p>
            <div class="fluko-admin__actions">
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <input type="hidden" name="action" value="<?php echo esc_attr(self::EXPORT); ?>">
                    <?php wp_nonce_field(self::EXPORT); ?>
                    <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm"><?php esc_html_e('Download CSV', 'fluko-gpsr-for-woocommerce'); ?></button>
                </form>
            </div>
            <div class="fluko-admin__divider"></div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data" class="fluko-admin__fields">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::CHECK); ?>">
                <?php wp_nonce_field(self::CHECK); ?>
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-gpsr-directory-file"><?php esc_html_e('CSV file', 'fluko-gpsr-for-woocommerce'); ?></label>
                    <input class="fluko-field fluko-field--file" type="file" id="fluko-gpsr-directory-file" name="file" accept=".csv,text/csv" required>
                </div>
                <div class="fluko-admin__actions">
                    <button type="submit" class="fluko-btn fluko-btn--ink fluko-btn--sm"><?php esc_html_e('Check the file', 'fluko-gpsr-for-woocommerce'); ?></button>
                </div>
            </form>
        </section>
        <?php
    }

    /**
     * @param list<array<string, mixed>> $preview
     */
    private function renderPreview(array $preview): void
    {
        $counts = array_count_values(array_map(static fn(array $row): string => (string) $row['action'], $preview));
        $labels = [
            'new' => [__('New', 'fluko-gpsr-for-woocommerce'), 'ok'],
            'update' => [__('Changes', 'fluko-gpsr-for-woocommerce'), 'warning'],
            'same' => [__('No changes', 'fluko-gpsr-for-woocommerce'), ''],
            'error' => [__('Skipped', 'fluko-gpsr-for-woocommerce'), 'error'],
        ];
        $applicable = ($counts['new'] ?? 0) + ($counts['update'] ?? 0);
        ?>
        <section class="fluko-admin__card">
            <h2 class="fluko-admin__card-title"><?php esc_html_e('Directory file check', 'fluko-gpsr-for-woocommerce'); ?></h2>
            <dl class="fluko-facts">
                <?php foreach ($labels as $key => [$label]) : ?>
                    <dt><?php echo esc_html($label); ?></dt>
                    <dd><?php echo esc_html(number_format_i18n($counts[$key] ?? 0)); ?></dd>
                <?php endforeach; ?>
            </dl>
            <?php if ($preview !== []) : ?>
                <div class="fluko-scroll fluko-scroll--framed">
                    <table class="fluko-table">
                        <thead>
                            <tr>
                                <th scope="col"><?php esc_html_e('Line', 'fluko-gpsr-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('Contact', 'fluko-gpsr-for-woocommerce'); ?></th>
                                <th scope="col"><?php esc_html_e('Result', 'fluko-gpsr-for-woocommerce'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($preview as $row) : ?>
                                <?php [$label, $state] = $labels[(string) $row['action']] ?? ['', '']; ?>
                                <tr>
                                    <td data-label="<?php esc_attr_e('Line', 'fluko-gpsr-for-woocommerce'); ?>"><?php echo esc_html((string) $row['line']); ?></td>
                                    <td data-label="<?php esc_attr_e('Contact', 'fluko-gpsr-for-woocommerce'); ?>">
                                        <strong><?php echo esc_html((string) ($row['data']['name'] ?? '')); ?></strong><br>
                                        <span class="fluko-admin__hint"><?php echo esc_html(self::oneLine($row['data'])); ?></span>
                                    </td>
                                    <td data-label="<?php esc_attr_e('Result', 'fluko-gpsr-for-woocommerce'); ?>">
                                        <span class="fluko-badge<?php echo $state !== '' ? ' fluko-badge--' . esc_attr($state) : ''; ?>"><?php echo esc_html($label); ?></span>
                                        <?php if ($row['message'] !== '') : ?>
                                            <br><span class="fluko-admin__hint"><?php echo esc_html((string) $row['message']); ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
        <div class="fluko-admin__actions">
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::APPLY); ?>">
                <?php wp_nonce_field(self::APPLY); ?>
                <button type="submit" class="fluko-btn fluko-btn--ink" <?php disabled($applicable === 0); ?>>
                    <?php
                    /* translators: %d: number of contacts. */
                    echo esc_html(sprintf(_n('Import %d contact', 'Import %d contacts', $applicable, 'fluko-gpsr-for-woocommerce'), $applicable));
        ?>
                </button>
            </form>
            <a class="fluko-btn fluko-btn--line" href="<?php echo esc_url($this->url()); ?>"><?php esc_html_e('Cancel', 'fluko-gpsr-for-woocommerce'); ?></a>
        </div>
        <?php
    }

    public function plan(): void
    {
        $this->guard(self::PLAN);
        $source = $this->transfer->source(isset($_POST['source']) ? sanitize_key(wp_unslash($_POST['source'])) : ''); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().

        if ($source === null) {
            wp_safe_redirect($this->url());
            exit;
        }

        wc_set_time_limit(0);
        set_transient(self::PLAN_KEY . get_current_user_id(), $this->transfer->plan($source), HOUR_IN_SECONDS);
        wp_safe_redirect($this->url(['view' => 'plan']));
        exit;
    }

    public function start(): void
    {
        $this->guard(self::START);
        $source = $this->transfer->source(isset($_POST['source']) ? sanitize_key(wp_unslash($_POST['source'])) : ''); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in guard().

        if ($source !== null && $this->transfer->start($source)) {
            delete_transient(self::PLAN_KEY . get_current_user_id());
            Flash::add('success', __('The data is moving in the background. Products are checked again when it is done.', 'fluko-gpsr-for-woocommerce'));
        } else {
            Flash::add('error', __('A move is already running. Wait until it is done.', 'fluko-gpsr-for-woocommerce'));
        }

        wp_safe_redirect($this->url());
        exit;
    }

    public function export(): void
    {
        $this->guard(self::EXPORT);
        $host = (string) wp_parse_url(home_url(), PHP_URL_HOST);
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . sanitize_file_name('gpsr-directory-' . $host . '-' . gmdate('Y-m-d') . '.csv') . '"');
        $out = fopen('php://output', 'w'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- a stream to the response.

        if ($out !== false) {
            $this->csv->write($out);
            fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- pairs with fopen above.
        }

        exit;
    }

    public function check(): void
    {
        $this->guard(self::CHECK);
        // phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- checked in guard(); the file is read as CSV, never stored or included.
        $file = isset($_FILES['file']) && is_array($_FILES['file']) ? $_FILES['file'] : [];
        $tmp = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        $name = (string) ($file['name'] ?? '');
        // phpcs:enable

        if ($tmp === '' || ! is_uploaded_file($tmp) || (int) ($file['error'] ?? 1) !== UPLOAD_ERR_OK || $size > self::MAX_BYTES || strtolower((string) pathinfo($name, PATHINFO_EXTENSION)) !== 'csv') {
            Flash::add('error', __('Choose a CSV file of up to 1 MB.', 'fluko-gpsr-for-woocommerce'));
            wp_safe_redirect($this->url());
            exit;
        }

        set_transient(self::PREVIEW_KEY . get_current_user_id(), $this->csv->preview($tmp), HOUR_IN_SECONDS);
        wp_safe_redirect($this->url(['view' => 'directory']));
        exit;
    }

    public function apply(): void
    {
        $this->guard(self::APPLY);
        $preview = get_transient(self::PREVIEW_KEY . get_current_user_id());
        delete_transient(self::PREVIEW_KEY . get_current_user_id());

        if (! is_array($preview)) {
            Flash::add('error', __('The check has expired. Upload the file again.', 'fluko-gpsr-for-woocommerce'));
            wp_safe_redirect($this->url());
            exit;
        }

        $done = $this->csv->apply(DirectoryCsv::rows($preview));
        Flash::add('success', sprintf(
            /* translators: 1: number of new contacts, 2: number of changed contacts. */
            __('Directory imported: %1$d new, %2$d changed.', 'fluko-gpsr-for-woocommerce'),
            $done['created'],
            $done['updated'],
        ));
        wp_safe_redirect($this->info->settingsUrl('directory'));
        exit;
    }

    private function guard(string $action): void
    {
        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-gpsr-for-woocommerce'), 403);
        }

        check_admin_referer($action);
    }

    private function sourceLabel(string $id): string
    {
        return $this->transfer->source($id)?->label() ?? $id;
    }


    /**
     * @param array<string, mixed> $data Party fields.
     */
    private static function oneLine(array $data): string
    {
        $place = trim(((string) ($data['postcode'] ?? '')) . ' ' . ((string) ($data['city'] ?? '')));
        $parts = [
            (string) ($data['address_1'] ?? ''),
            (string) ($data['address_2'] ?? ''),
            $place,
            (string) ($data['country'] ?? ''),
            (string) ($data['email'] ?? ''),
            (string) ($data['contact_url'] ?? ''),
            (string) ($data['phone'] ?? ''),
        ];

        return implode(', ', array_filter($parts, static fn(string $part): bool => $part !== ''));
    }
}
