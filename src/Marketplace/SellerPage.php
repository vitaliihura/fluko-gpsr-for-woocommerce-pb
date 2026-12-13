<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Marketplace;

use Fluko\Gpsr\Admin\DirectoryTab;
use Fluko\Gpsr\Admin\FieldCatalog;
use Fluko\Gpsr\Admin\Flash;
use Fluko\Gpsr\Admin\Labels;
use Fluko\Gpsr\Domain\DomainException;
use Fluko\Gpsr\Domain\Level;
use Fluko\Gpsr\Domain\Party;
use Fluko\Gpsr\Domain\PartyRole;
use Fluko\Gpsr\Domain\Resolver;
use Fluko\Gpsr\Domain\Status;
use Fluko\Gpsr\Infrastructure\Catalog\LayerStore;
use Fluko\Gpsr\Infrastructure\Directory\PartyRepository;
use Fluko\Gpsr\Infrastructure\Index\CompletenessIndex;
use Fluko\Gpsr\Infrastructure\Marketplace\Sellers;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * The "Product safety" page of a seller dashboard: products with gaps, the
 * seller's defaults for all of its products and its own contacts. Forms
 * post back to the same page; the page handles them before the dashboard
 * renders and redirects, so a reload does not send them again.
 */
final class SellerPage implements Module
{
    public const ACTION = 'fluko_gpsr_seller_action';
    private const NONCE = 'fluko_gpsr_seller_page';
    private const GAPS_SHOWN = 20;

    public function __construct(
        private readonly Hooks $hooks,
        private readonly LayerStore $store,
        private readonly PartyRepository $parties,
        private readonly SellerSave $save,
        private readonly SellerForm $form,
        private readonly CompletenessIndex $index,
    ) {}

    /** Classes of the dashboard's own buttons: primary, then secondary. */
    private string $primary = 'button';
    private string $secondary = 'button';

    public function register(): void
    {
        $this->hooks->action('template_redirect', [$this, 'handle'], 5, 0);
    }

    public function handle(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked below before any change.
        $action = isset($_POST[self::ACTION]) ? sanitize_key(wp_unslash($_POST[self::ACTION])) : '';

        if ($action === '') {
            return;
        }

        $userId = get_current_user_id();

        if (! Sellers::isSeller($userId)) {
            return;
        }

        check_admin_referer(self::NONCE . '_' . $action);
        // The forms post to the page they are on, where wp_get_referer() gives
        // nothing: the raw referer is checked against the site instead.
        $back = remove_query_arg(['party'], wp_validate_redirect((string) wp_get_raw_referer(), home_url('/')));

        switch ($action) {
            case 'defaults':
                $raw = isset($_POST[SellerForm::NAME]) && is_array($_POST[SellerForm::NAME]) ? wp_unslash($_POST[SellerForm::NAME]) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- FieldCatalog::clean() sanitises each field.
                $this->save->saveDefaults($userId, $raw);
                Flash::add('success', __('Store defaults saved.', 'fluko-gpsr-for-woocommerce'));
                break;
            case 'party':
                $raw = isset($_POST['party']) && is_array($_POST['party']) ? wp_unslash($_POST['party']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- DirectoryTab::clean() sanitises each field.
                $back = $this->saveParty($userId, $raw, $back);
                break;
            case 'trash':
                $id = isset($_POST['party_id']) ? absint($_POST['party_id']) : 0;

                if ($id > 0 && $this->parties->ownerOf($id) === $userId) {
                    $this->parties->trash($id);
                    Flash::add('success', __('Contact moved to the trash.', 'fluko-gpsr-for-woocommerce'));
                }
                break;
        }
        // phpcs:enable

        wp_safe_redirect($back);
        exit;
    }

    /**
     * @param callable(int): string $editUrl   Dashboard link to edit a product.
     * @param string                $primary   Classes of the dashboard's main buttons.
     * @param string                $secondary Classes of its other buttons.
     */
    public function render(string $url, callable $editUrl, string $primary = 'button', string $secondary = 'button'): void
    {
        $this->primary = $primary;
        $this->secondary = $secondary;
        $this->form->useButton($secondary);
        $userId = get_current_user_id();
        $editing = isset($_GET['party']) ? sanitize_text_field(wp_unslash($_GET['party'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the record to show.
        $this->form->enqueue();
        ?>
        <div class="fluko-gpsr-seller-page">
            <?php foreach (Flash::take() as $message) : ?>
                <div class="<?php echo esc_attr('fluko-gpsr-seller__status fluko-gpsr-seller__status--' . ($message['type'] === 'success' ? 'ok' : 'warning')); ?>" role="status"><?php echo esc_html($message['text']); ?></div>
            <?php endforeach; ?>

            <?php if ($editing !== '') : ?>
                <?php $this->renderPartyForm($editing === 'new' ? null : $this->ownParty((int) $editing, $userId), $url); ?>
            <?php else : ?>
                <?php $this->renderGaps($userId, $editUrl); ?>
                <?php $this->renderDefaults($userId); ?>
                <?php $this->renderParties($userId, $url); ?>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Products of the seller with something missing, the newest first.
     *
     * @return array{total: int, ids: list<int>}
     */
    public static function gaps(int $userId, int $limit = self::GAPS_SHOWN): array
    {
        $query = new \WP_Query([
            'post_type' => 'product',
            'post_status' => ['publish', 'pending', 'draft', 'private'],
            'author' => $userId,
            'fields' => 'ids',
            'posts_per_page' => $limit,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_query, WordPress.DB.SlowDBQuery.slow_query_meta_key -- one seller's products, read on its own dashboard.
            'meta_query' => [['key' => CompletenessIndex::STATUS_META, 'value' => Status::Incomplete->value]],
        ]);

        return [
            'total' => (int) $query->found_posts,
            'ids' => array_values(array_map(static fn(int|\WP_Post $post): int => $post instanceof \WP_Post ? $post->ID : $post, $query->posts ?? [])),
        ];
    }

    /**
     * @param callable(int): string $editUrl
     */
    public function renderGaps(int $userId, callable $editUrl): void
    {
        $gaps = self::gaps($userId);
        ?>
        <section class="fluko-gpsr-seller__section">
            <h2 class="fluko-gpsr-seller__title"><?php esc_html_e('Products with gaps', 'fluko-gpsr-for-woocommerce'); ?></h2>
            <?php if ($gaps['total'] === 0) : ?>
                <p><?php esc_html_e('All checked products have the safety data GPSR asks for.', 'fluko-gpsr-for-woocommerce'); ?></p>
            <?php else : ?>
                <p>
                    <?php
                    /* translators: %d: number of products with missing safety data. */
                    echo esc_html(sprintf(_n('%d product misses safety data.', '%d products miss safety data.', $gaps['total'], 'fluko-gpsr-for-woocommerce'), $gaps['total']));
                ?>
                </p>
                <table class="fluko-gpsr-seller__table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Product', 'fluko-gpsr-for-woocommerce'); ?></th>
                            <th><?php esc_html_e('Missing', 'fluko-gpsr-for-woocommerce'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($gaps['ids'] as $id) : ?>
                            <?php $entry = $this->index->read($id); ?>
                            <tr>
                                <td><a href="<?php echo esc_url($editUrl($id)); ?>"><?php echo esc_html(get_the_title($id)); ?></a></td>
                                <td><?php echo esc_html(implode(', ', array_map([Labels::class, 'gap'], $entry['gaps'] ?? []))); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
        <?php
    }

    private function renderDefaults(int $userId): void
    {
        $inherited = (new Resolver())->resolve([$this->store->store()]);
        ?>
        <section class="fluko-gpsr-seller__section">
            <h2 class="fluko-gpsr-seller__title"><?php esc_html_e('Store defaults', 'fluko-gpsr-for-woocommerce'); ?></h2>
            <p class="fluko-gpsr-seller__hint"><?php esc_html_e('Your products take these values when their own fields are empty. A brand chosen for a product comes first, the category and the shop defaults after them.', 'fluko-gpsr-for-woocommerce'); ?></p>
            <form method="post">
                <input type="hidden" name="<?php echo esc_attr(self::ACTION); ?>" value="defaults">
                <?php wp_nonce_field(self::NONCE . '_defaults'); ?>
                <?php $this->form->render(FieldCatalog::fields(Level::Seller), $this->store->user($userId), $inherited, $userId, 'fluko-gpsr-defaults'); ?>
                <p><button type="submit" class="<?php echo esc_attr($this->primary); ?>"><?php esc_html_e('Save defaults', 'fluko-gpsr-for-woocommerce'); ?></button></p>
            </form>
        </section>
        <?php
    }

    private function renderParties(int $userId, string $url): void
    {
        $own = array_values(array_filter($this->parties->all(), fn(Party $party): bool => $this->parties->ownerOf($party->id) === $userId));
        $shared = array_values(array_filter($this->parties->forSeller($userId), fn(Party $party): bool => $this->parties->ownerOf($party->id) !== $userId));
        ?>
        <section class="fluko-gpsr-seller__section">
            <h2 class="fluko-gpsr-seller__title"><?php esc_html_e('Contacts', 'fluko-gpsr-for-woocommerce'); ?></h2>
            <p class="fluko-gpsr-seller__hint"><?php esc_html_e('Manufacturers, responsible persons and importers of your products. You can pick your own contacts and the contacts the shop shares with sellers.', 'fluko-gpsr-for-woocommerce'); ?></p>
            <?php if ($own !== [] || $shared !== []) : ?>
                <table class="fluko-gpsr-seller__table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Name', 'fluko-gpsr-for-woocommerce'); ?></th>
                            <th><?php esc_html_e('Role', 'fluko-gpsr-for-woocommerce'); ?></th>
                            <th><?php esc_html_e('Details', 'fluko-gpsr-for-woocommerce'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ([...$own, ...$shared] as $party) : ?>
                            <?php $mine = in_array($party, $own, true); ?>
                            <tr>
                                <td>
                                    <?php if ($mine) : ?>
                                        <a href="<?php echo esc_url(add_query_arg('party', $party->id, $url)); ?>"><?php echo esc_html($party->name); ?></a>
                                    <?php else : ?>
                                        <?php echo esc_html($party->name); ?><br><small><?php esc_html_e('Shared by the shop', 'fluko-gpsr-for-woocommerce'); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html(Labels::role($party->role)); ?></td>
                                <td>
                                    <?php
                                    $issues = count($party->issues());
                            echo esc_html(
                                $issues === 0
                                    ? __('Complete', 'fluko-gpsr-for-woocommerce')
                                    /* translators: %d: number of problems in the record. */
                                    : sprintf(_n('%d problem', '%d problems', $issues, 'fluko-gpsr-for-woocommerce'), $issues),
                            );
                            ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            <p><a class="<?php echo esc_attr($this->secondary); ?>" href="<?php echo esc_url(add_query_arg('party', 'new', $url)); ?>"><?php esc_html_e('Add contact', 'fluko-gpsr-for-woocommerce'); ?></a></p>
        </section>
        <?php
    }

    private function renderPartyForm(?Party $party, string $url): void
    {
        $data = $party?->toArray() ?? (new Party(0, PartyRole::Manufacturer, ''))->toArray();
        $countries = WC()->countries->get_countries();
        $field = static function (string $key, string $label, string $type = 'text', string $autocomplete = '') use ($data): void {
            $id = 'fluko-gpsr-party-' . str_replace('_', '-', $key);
            ?>
            <div class="fluko-gpsr-seller__field">
                <label for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
                <input type="<?php echo esc_attr($type); ?>" id="<?php echo esc_attr($id); ?>" name="party[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr((string) $data[$key]); ?>" <?php echo $autocomplete !== '' ? 'autocomplete="' . esc_attr($autocomplete) . '"' : ''; ?>>
            </div>
            <?php
        };
        ?>
        <section class="fluko-gpsr-seller__section">
            <p><a href="<?php echo esc_url($url); ?>"><?php esc_html_e('Back to product safety', 'fluko-gpsr-for-woocommerce'); ?></a></p>
            <h2 class="fluko-gpsr-seller__title"><?php $party === null ? esc_html_e('New contact', 'fluko-gpsr-for-woocommerce') : esc_html_e('Edit contact', 'fluko-gpsr-for-woocommerce'); ?></h2>
            <?php if ($party !== null && $party->issues() !== []) : ?>
                <div class="fluko-gpsr-seller__status fluko-gpsr-seller__status--warning" role="status">
                    <?php esc_html_e('Products that use this contact are not complete until these are fixed:', 'fluko-gpsr-for-woocommerce'); ?>
                    <ul>
                        <?php foreach ($party->issues() as $issue) : ?>
                            <li><?php echo esc_html(Labels::issue($issue)); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <form method="post" class="fluko-gpsr-seller">
                <input type="hidden" name="<?php echo esc_attr(self::ACTION); ?>" value="party">
                <input type="hidden" name="party[id]" value="<?php echo esc_attr((string) $data['id']); ?>">
                <?php wp_nonce_field(self::NONCE . '_party'); ?>
                <div class="fluko-gpsr-seller__field">
                    <label for="fluko-gpsr-party-role"><?php esc_html_e('Role', 'fluko-gpsr-for-woocommerce'); ?></label>
                    <select id="fluko-gpsr-party-role" name="party[role]">
                        <?php foreach (PartyRole::cases() as $case) : ?>
                            <option value="<?php echo esc_attr($case->value); ?>" <?php selected($data['role'], $case->value); ?>><?php echo esc_html(Labels::role($case)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php $field('name', __('Name', 'fluko-gpsr-for-woocommerce'), 'text', 'organization'); ?>
                <?php $field('trade_name', __('Trademark or trade name (optional)', 'fluko-gpsr-for-woocommerce')); ?>
                <?php $field('address_1', __('Street and number', 'fluko-gpsr-for-woocommerce'), 'text', 'address-line1'); ?>
                <?php $field('address_2', __('Address line 2 (optional)', 'fluko-gpsr-for-woocommerce'), 'text', 'address-line2'); ?>
                <div class="fluko-gpsr-seller__row">
                    <?php $field('postcode', __('Postcode', 'fluko-gpsr-for-woocommerce'), 'text', 'postal-code'); ?>
                    <?php $field('city', __('City', 'fluko-gpsr-for-woocommerce'), 'text', 'address-level2'); ?>
                </div>
                <?php $field('state', __('Region (optional)', 'fluko-gpsr-for-woocommerce'), 'text', 'address-level1'); ?>
                <div class="fluko-gpsr-seller__field">
                    <label for="fluko-gpsr-party-country"><?php esc_html_e('Country', 'fluko-gpsr-for-woocommerce'); ?></label>
                    <select id="fluko-gpsr-party-country" name="party[country]" autocomplete="country">
                        <option value=""><?php esc_html_e('Choose a country', 'fluko-gpsr-for-woocommerce'); ?></option>
                        <?php foreach ($countries as $code => $name) : ?>
                            <option value="<?php echo esc_attr((string) $code); ?>" <?php selected($data['country'], (string) $code); ?>><?php echo esc_html(html_entity_decode((string) $name, ENT_QUOTES, 'UTF-8')); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <p class="fluko-gpsr-seller__hint"><?php esc_html_e('An email address or a contact form is required. A phone number alone is not enough.', 'fluko-gpsr-for-woocommerce'); ?></p>
                <?php $field('email', __('Email', 'fluko-gpsr-for-woocommerce'), 'email', 'email'); ?>
                <?php $field('contact_url', __('Contact form address', 'fluko-gpsr-for-woocommerce'), 'url', 'url'); ?>
                <?php $field('phone', __('Phone (optional)', 'fluko-gpsr-for-woocommerce'), 'tel', 'tel'); ?>
                <p><button type="submit" class="<?php echo esc_attr($this->primary); ?>"><?php esc_html_e('Save contact', 'fluko-gpsr-for-woocommerce'); ?></button></p>
            </form>
            <?php if ($party !== null) : ?>
                <form method="post">
                    <input type="hidden" name="<?php echo esc_attr(self::ACTION); ?>" value="trash">
                    <input type="hidden" name="party_id" value="<?php echo esc_attr((string) $party->id); ?>">
                    <?php wp_nonce_field(self::NONCE . '_trash'); ?>
                    <p><button type="submit" class="<?php echo esc_attr($this->secondary); ?>"><?php esc_html_e('Move to trash', 'fluko-gpsr-for-woocommerce'); ?></button></p>
                </form>
            <?php endif; ?>
        </section>
        <?php
    }

    /**
     * @param array<array-key, mixed> $raw
     */
    private function saveParty(int $userId, array $raw, string $back): string
    {
        $clean = DirectoryTab::clean($raw);

        if ((int) $clean['id'] > 0 && $this->ownParty((int) $clean['id'], $userId) === null) {
            return $back;
        }

        try {
            $party = Party::fromArray($clean);
            $id = $this->parties->save($party);
        } catch (DomainException) {
            Flash::add('error', __('The contact could not be saved. Choose a role and try again.', 'fluko-gpsr-for-woocommerce'));

            return $back;
        }

        // A record a seller creates is its own, whoever runs the request.
        if ((int) $clean['id'] === 0 && $this->parties->ownerOf($id) !== $userId) {
            wp_update_post(['ID' => $id, 'post_author' => $userId]);
        }

        Flash::add(
            $party->isComplete() ? 'success' : 'warning',
            $party->isComplete()
                ? __('Contact saved.', 'fluko-gpsr-for-woocommerce')
                : __('Contact saved, but some details are still missing.', 'fluko-gpsr-for-woocommerce'),
        );

        return add_query_arg('party', $id, $back);
    }

    private function ownParty(int $id, int $userId): ?Party
    {
        $party = $this->parties->find($id);

        return $party !== null && $this->parties->ownerOf($id) === $userId ? $party : null;
    }
}
