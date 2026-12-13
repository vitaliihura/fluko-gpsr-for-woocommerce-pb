<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Domain\DomainException;
use Fluko\Gpsr\Domain\Party;
use Fluko\Gpsr\Domain\PartyRole;
use Fluko\Gpsr\Infrastructure\Marketplace\Sellers;
use Fluko\Gpsr\Infrastructure\Directory\PartyRepository;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;
use Fluko\Gpsr\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Directory tab: the list of manufacturers, responsible persons and
 * importers and the form of one record. Saving goes through admin-post, so a
 * reload never sends the form twice.
 */
final class DirectoryTab implements Module
{
    public const SAVE = 'fluko_gpsr_save_party';
    public const TRASH = 'fluko_gpsr_trash_party';
    public const RESTORE = 'fluko_gpsr_restore_party';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly PartyRepository $parties,
    ) {}

    public function register(): void
    {
        $this->hooks->action('admin_post_' . self::SAVE, [$this, 'save'], 10, 0);
        $this->hooks->action('admin_post_' . self::TRASH, [$this, 'trash'], 10, 0);
        $this->hooks->action('admin_post_' . self::RESTORE, [$this, 'restore'], 10, 0);
    }

    /**
     * @param array<string, int|string> $args
     */
    public function url(array $args = []): string
    {
        return add_query_arg($args, $this->info->settingsUrl('directory'));
    }

    public function render(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read only routing.
        $edit = isset($_GET['edit']) ? sanitize_key(wp_unslash($_GET['edit'])) : '';
        $view = isset($_GET['role']) ? sanitize_key(wp_unslash($_GET['role'])) : '';
        // phpcs:enable
        $role = PartyRole::tryFrom($view);

        if ($view === 'trash') {
            $this->renderTrash();

            return;
        }

        if ($edit === 'new') {
            $this->renderForm(null, $role ?? PartyRole::Manufacturer);

            return;
        }

        if ($edit !== '') {
            $party = $this->parties->find((int) $edit);

            if ($party !== null) {
                $this->renderForm($party, $party->role);

                return;
            }
        }

        $this->renderList($role);
    }

    private function renderList(?PartyRole $role): void
    {
        $parties = $this->parties->all($role);
        $all = $role === null ? $parties : $this->parties->all();
        ?>
        <section class="fluko-admin__card">
            <div class="fluko-admin__card-head">
                <div>
                    <h2 class="fluko-admin__card-title"><?php esc_html_e('Directory', 'fluko-gpsr-for-woocommerce'); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('Enter each manufacturer, EU responsible person and importer once, then pick them on products, brands, categories or as store defaults.', 'fluko-gpsr-for-woocommerce'); ?></p>
                </div>
                <a class="fluko-btn <?php echo $all === [] ? 'fluko-btn--accent' : 'fluko-btn--ink'; ?>" href="<?php echo esc_url($this->url(['edit' => 'new', 'role' => ($role ?? PartyRole::Manufacturer)->value])); ?>"><?php esc_html_e('Add contact', 'fluko-gpsr-for-woocommerce'); ?></a>
            </div>

            <form class="fluko-admin__filters" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
                <input type="hidden" name="page" value="<?php echo esc_attr(SettingsPage::SLUG); ?>">
                <input type="hidden" name="tab" value="directory">
                <div class="fluko-admin__field">
                    <label class="fluko-label" for="fluko-gpsr-role-filter"><?php esc_html_e('Role', 'fluko-gpsr-for-woocommerce'); ?></label>
                    <select class="fluko-field fluko-field--sm" id="fluko-gpsr-role-filter" name="role">
                        <option value=""><?php esc_html_e('All roles', 'fluko-gpsr-for-woocommerce'); ?></option>
                        <?php foreach (PartyRole::cases() as $case) : ?>
                            <option value="<?php echo esc_attr($case->value); ?>" <?php selected($role->value ?? '', $case->value); ?>><?php echo esc_html(Labels::role($case)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm"><?php esc_html_e('Filter', 'fluko-gpsr-for-woocommerce'); ?></button>
                <?php if ($this->parties->trashed() !== []) : ?>
                    <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($this->url(['role' => 'trash'])); ?>"><?php esc_html_e('Trash', 'fluko-gpsr-for-woocommerce'); ?></a>
                <?php endif; ?>
            </form>

            <?php if ($parties === []) : ?>
                <div class="fluko-admin__empty">
                    <p><?php $all === [] ? esc_html_e('No contacts yet. Start with the manufacturers of your products.', 'fluko-gpsr-for-woocommerce') : esc_html_e('No contacts with this role.', 'fluko-gpsr-for-woocommerce'); ?></p>
                </div>
            <?php else : ?>
                <table class="fluko-rows fluko-rows--pairs">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Name', 'fluko-gpsr-for-woocommerce'); ?></th>
                            <th><?php esc_html_e('Role', 'fluko-gpsr-for-woocommerce'); ?></th>
                            <th><?php esc_html_e('Country', 'fluko-gpsr-for-woocommerce'); ?></th>
                            <th><?php esc_html_e('Details', 'fluko-gpsr-for-woocommerce'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($parties as $party) : ?>
                            <?php $issues = count($party->issues()); ?>
                            <tr>
                                <td>
                                    <a href="<?php echo esc_url($this->url(['edit' => $party->id])); ?>"><?php echo esc_html($party->name !== '' ? $party->name : __('(no name)', 'fluko-gpsr-for-woocommerce')); ?></a>
                                    <?php if (Sellers::active()) : ?>
                                        <?php $owner = $this->parties->ownerOf($party->id); ?>
                                        <?php if (Sellers::isSeller($owner)) : ?>
                                            <br><small>
                                                <?php
                                                /* translators: %s: seller store name. */
                                                echo esc_html(sprintf(__('Seller: %s', 'fluko-gpsr-for-woocommerce'), Sellers::name($owner)));
                                            ?>
                                            </small>
                                        <?php elseif ($this->parties->isShared($party->id)) : ?>
                                            <br><small><?php esc_html_e('Shared with sellers', 'fluko-gpsr-for-woocommerce'); ?></small>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html(Labels::role($party->role)); ?></td>
                                <td><?php echo esc_html(WC()->countries->get_countries()[$party->country] ?? $party->country); ?></td>
                                <td>
                                    <?php if ($issues === 0) : ?>
                                        <span class="fluko-badge fluko-badge--ok"><?php esc_html_e('Complete', 'fluko-gpsr-for-woocommerce'); ?></span>
                                    <?php else : ?>
                                        <span class="fluko-badge fluko-badge--warning">
                                            <?php
                                            /* translators: %d: number of problems in the record. */
                                            echo esc_html(sprintf(_n('%d problem', '%d problems', $issues, 'fluko-gpsr-for-woocommerce'), $issues));
                                        ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
        <?php
    }

    private function renderTrash(): void
    {
        $parties = $this->parties->trashed();
        ?>
        <section class="fluko-admin__card">
            <div class="fluko-admin__card-head">
                <div>
                    <h2 class="fluko-admin__card-title"><?php esc_html_e('Trash', 'fluko-gpsr-for-woocommerce'); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('Restored contacts come back to every product that still points at them.', 'fluko-gpsr-for-woocommerce'); ?></p>
                </div>
                <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($this->url()); ?>"><?php esc_html_e('Back to the directory', 'fluko-gpsr-for-woocommerce'); ?></a>
            </div>
            <?php if ($parties === []) : ?>
                <div class="fluko-admin__empty"><p><?php esc_html_e('The trash is empty.', 'fluko-gpsr-for-woocommerce'); ?></p></div>
            <?php else : ?>
                <table class="fluko-rows fluko-rows--pairs">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Name', 'fluko-gpsr-for-woocommerce'); ?></th>
                            <th><?php esc_html_e('Role', 'fluko-gpsr-for-woocommerce'); ?></th>
                            <th><span class="screen-reader-text"><?php esc_html_e('Actions', 'fluko-gpsr-for-woocommerce'); ?></span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($parties as $party) : ?>
                            <tr>
                                <td><?php echo esc_html($party->name); ?></td>
                                <td><?php echo esc_html(Labels::role($party->role)); ?></td>
                                <td>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                        <input type="hidden" name="action" value="<?php echo esc_attr(self::RESTORE); ?>">
                                        <input type="hidden" name="id" value="<?php echo esc_attr((string) $party->id); ?>">
                                        <?php wp_nonce_field(self::RESTORE . '_' . $party->id); ?>
                                        <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm"><?php esc_html_e('Restore', 'fluko-gpsr-for-woocommerce'); ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
        <?php
    }

    private function renderForm(?Party $party, PartyRole $role): void
    {
        $data = $party?->toArray() ?? (new Party(0, $role, ''))->toArray();
        $issues = $party?->issues() ?? [];
        $countries = WC()->countries->get_countries();
        $field = function (string $key, string $label, string $type = 'text', string $hint = '', string $autocomplete = '') use ($data): void {
            $id = 'fluko-gpsr-party-' . str_replace('_', '-', $key);
            ?>
            <div class="fluko-admin__field">
                <label class="fluko-label" for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
                <input class="fluko-field" type="<?php echo esc_attr($type); ?>" id="<?php echo esc_attr($id); ?>" name="party[<?php echo esc_attr($key); ?>]"
                    value="<?php echo esc_attr((string) $data[$key]); ?>" <?php echo $autocomplete !== '' ? 'autocomplete="' . esc_attr($autocomplete) . '"' : ''; ?>
                    <?php echo $hint !== '' ? 'aria-describedby="' . esc_attr($id . '-hint') . '"' : ''; ?>>
                <?php if ($hint !== '') : ?>
                    <p class="fluko-admin__field-hint" id="<?php echo esc_attr($id . '-hint'); ?>"><?php echo esc_html($hint); ?></p>
                <?php endif; ?>
            </div>
            <?php
        };
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-fluko-settings>
            <input type="hidden" name="action" value="<?php echo esc_attr(self::SAVE); ?>">
            <input type="hidden" name="party[id]" value="<?php echo esc_attr((string) $data['id']); ?>">
            <?php wp_nonce_field(self::SAVE); ?>
            <div class="fluko-admin__columns">
                <div class="fluko-admin__stack">
                    <section class="fluko-admin__card">
                        <h2 class="fluko-admin__card-title"><?php $party === null ? esc_html_e('New contact', 'fluko-gpsr-for-woocommerce') : esc_html_e('Edit contact', 'fluko-gpsr-for-woocommerce'); ?></h2>
                        <?php if ($issues !== []) : ?>
                            <div class="fluko-admin__message fluko-admin__message--warning" role="status">
                                <p><?php esc_html_e('Products that use this contact are not complete until these are fixed:', 'fluko-gpsr-for-woocommerce'); ?></p>
                                <ul>
                                    <?php foreach ($issues as $issue) : ?>
                                        <li><?php echo esc_html(Labels::issue($issue)); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        <div class="fluko-admin__fields">
                            <div class="fluko-admin__field">
                                <span class="fluko-label" id="fluko-gpsr-party-role-label"><?php esc_html_e('Role', 'fluko-gpsr-for-woocommerce'); ?></span>
                                <div class="fluko-segment" role="radiogroup" aria-labelledby="fluko-gpsr-party-role-label">
                                    <?php foreach (PartyRole::cases() as $case) : ?>
                                        <label><input type="radio" name="party[role]" value="<?php echo esc_attr($case->value); ?>" <?php checked($data['role'], $case->value); ?>><span><?php echo esc_html(Labels::role($case)); ?></span></label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php $field('name', __('Name', 'fluko-gpsr-for-woocommerce'), 'text', __('Registered company name, trade name or trademark, as on the product or its packaging.', 'fluko-gpsr-for-woocommerce'), 'organization'); ?>
                            <?php $field('trade_name', __('Trademark or trade name (optional)', 'fluko-gpsr-for-woocommerce')); ?>
                        </div>
                    </section>

                    <section class="fluko-admin__card">
                        <h2 class="fluko-admin__card-title"><?php esc_html_e('Postal address', 'fluko-gpsr-for-woocommerce'); ?></h2>
                        <div class="fluko-admin__fields">
                            <?php $field('address_1', __('Street and number', 'fluko-gpsr-for-woocommerce'), 'text', '', 'address-line1'); ?>
                            <?php $field('address_2', __('Address line 2 (optional)', 'fluko-gpsr-for-woocommerce'), 'text', '', 'address-line2'); ?>
                            <div class="fluko-admin__row">
                                <?php $field('postcode', __('Postcode', 'fluko-gpsr-for-woocommerce'), 'text', '', 'postal-code'); ?>
                                <?php $field('city', __('City', 'fluko-gpsr-for-woocommerce'), 'text', '', 'address-level2'); ?>
                            </div>
                            <?php $field('state', __('Region (optional)', 'fluko-gpsr-for-woocommerce'), 'text', '', 'address-level1'); ?>
                            <div class="fluko-admin__field">
                                <label class="fluko-label" for="fluko-gpsr-party-country"><?php esc_html_e('Country', 'fluko-gpsr-for-woocommerce'); ?></label>
                                <select class="fluko-field" id="fluko-gpsr-party-country" name="party[country]" autocomplete="country">
                                    <option value=""><?php esc_html_e('Choose a country', 'fluko-gpsr-for-woocommerce'); ?></option>
                                    <?php foreach ($countries as $code => $name) : ?>
                                        <option value="<?php echo esc_attr((string) $code); ?>" <?php selected($data['country'], (string) $code); ?>><?php echo esc_html(html_entity_decode((string) $name, ENT_QUOTES, 'UTF-8')); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </section>

                    <section class="fluko-admin__card">
                        <h2 class="fluko-admin__card-title"><?php esc_html_e('Electronic address', 'fluko-gpsr-for-woocommerce'); ?></h2>
                        <p class="fluko-admin__hint"><?php esc_html_e('An email address or a contact form is required. A phone number alone is not enough.', 'fluko-gpsr-for-woocommerce'); ?></p>
                        <div class="fluko-admin__fields">
                            <?php $field('email', __('Email', 'fluko-gpsr-for-woocommerce'), 'email', '', 'email'); ?>
                            <?php $field('contact_url', __('Contact form address', 'fluko-gpsr-for-woocommerce'), 'url', __('A page with a form, for example https://example.com/contact.', 'fluko-gpsr-for-woocommerce'), 'url'); ?>
                            <?php $field('phone', __('Phone (optional)', 'fluko-gpsr-for-woocommerce'), 'tel', '', 'tel'); ?>
                        </div>
                    </section>

                    <div class="fluko-admin__savebar" data-fluko-state="<?php echo $party === null ? 'dirty' : 'clean'; ?>" <?php echo $party === null ? 'data-fluko-new' : ''; ?>>
                        <span class="fluko-status <?php echo $party === null ? 'fluko-status--warning' : 'fluko-status--ok'; ?>" data-fluko-dirty role="status"
                            data-clean="<?php esc_attr_e('All changes saved', 'fluko-gpsr-for-woocommerce'); ?>"
                            data-many="<?php /* translators: %d: number of changed fields. */ esc_attr_e('Unsaved changes: %d', 'fluko-gpsr-for-woocommerce'); ?>"><?php $party === null ? esc_html_e('New contact', 'fluko-gpsr-for-woocommerce') : esc_html_e('All changes saved', 'fluko-gpsr-for-woocommerce'); ?></span>
                        <button type="submit" class="fluko-btn fluko-btn--accent"><?php esc_html_e('Save contact', 'fluko-gpsr-for-woocommerce'); ?></button>
                    </div>
                </div>

                <aside class="fluko-admin__stack">
                    <section class="fluko-admin__card fluko-admin__card--soft">
                        <h2 class="fluko-admin__card-title"><?php esc_html_e('Who is who', 'fluko-gpsr-for-woocommerce'); ?></h2>
                        <div class="fluko-admin__stack fluko-gpsr-roles">
                            <p><strong><?php echo esc_html(Labels::role(PartyRole::Manufacturer)); ?></strong><br><?php esc_html_e('Makes the product or sells it under its own name or trademark. A shop selling under its own brand is the manufacturer.', 'fluko-gpsr-for-woocommerce'); ?></p>
                            <p><strong><?php echo esc_html(Labels::role(PartyRole::ResponsiblePerson)); ?></strong><br><?php esc_html_e('Needed when the manufacturer is outside the EU: an authorised representative or a fulfilment service provider established in the EU.', 'fluko-gpsr-for-woocommerce'); ?></p>
                            <p><strong><?php echo esc_html(Labels::role(PartyRole::Importer)); ?></strong><br><?php esc_html_e('Brings the product into the EU from outside. A shop that imports goods itself is the importer, and the importer covers the responsible person.', 'fluko-gpsr-for-woocommerce'); ?></p>
                        </div>
                    </section>
                    <?php if (Sellers::active()) : ?>
                        <?php $owner = $party !== null ? $this->parties->ownerOf($party->id) : 0; ?>
                        <section class="fluko-admin__card">
                            <h2 class="fluko-admin__card-title"><?php esc_html_e('Marketplace', 'fluko-gpsr-for-woocommerce'); ?></h2>
                            <?php if (Sellers::isSeller($owner)) : ?>
                                <p class="fluko-admin__hint">
                                    <?php
                                    /* translators: %s: seller store name. */
                                    echo esc_html(sprintf(__('Created by the seller %s. The seller can edit it.', 'fluko-gpsr-for-woocommerce'), Sellers::name($owner)));
                                ?>
                                </p>
                            <?php endif; ?>
                            <label class="fluko-check">
                                <input type="checkbox" class="fluko-check__input" name="party[shared]" value="1" <?php checked($party !== null && $this->parties->isShared($party->id)); ?>>
                                <span><?php esc_html_e('Sellers can pick this contact for their products', 'fluko-gpsr-for-woocommerce'); ?></span>
                            </label>
                        </section>
                    <?php endif; ?>
                    <?php if ($party !== null) : ?>
                        <section class="fluko-admin__card">
                            <h2 class="fluko-admin__card-title"><?php esc_html_e('Remove', 'fluko-gpsr-for-woocommerce'); ?></h2>
                            <p class="fluko-admin__hint"><?php esc_html_e('The contact goes to the trash of the directory and can be restored from there.', 'fluko-gpsr-for-woocommerce'); ?></p>
                            <div class="fluko-admin__actions">
                                <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm" form="fluko-gpsr-trash" data-fluko-confirm><?php esc_html_e('Move to trash', 'fluko-gpsr-for-woocommerce'); ?></button>
                            </div>
                        </section>
                    <?php endif; ?>
                </aside>
            </div>
        </form>
        <?php if ($party !== null) : ?>
            <form id="fluko-gpsr-trash" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" hidden>
                <input type="hidden" name="action" value="<?php echo esc_attr(self::TRASH); ?>">
                <input type="hidden" name="id" value="<?php echo esc_attr((string) $party->id); ?>">
                <?php wp_nonce_field(self::TRASH . '_' . $party->id); ?>
            </form>
        <?php endif; ?>
        <?php
    }

    public function save(): void
    {
        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-gpsr-for-woocommerce'), 403);
        }

        check_admin_referer(self::SAVE);

        $raw = isset($_POST['party']) && is_array($_POST['party']) ? wp_unslash($_POST['party']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- self::clean() sanitises every field.

        try {
            $party = Party::fromArray(self::clean($raw));
            $id = $this->parties->save($party);

            if (Sellers::active()) {
                $this->parties->setShared($id, ! empty($raw['shared']));
            }
        } catch (DomainException) {
            Flash::add('error', __('The contact could not be saved. Choose a role and try again.', 'fluko-gpsr-for-woocommerce'));
            wp_safe_redirect($this->url());
            exit;
        }

        Flash::add(
            $party->isComplete() ? 'success' : 'warning',
            $party->isComplete()
                ? __('Contact saved.', 'fluko-gpsr-for-woocommerce')
                : __('Contact saved, but some details are still missing.', 'fluko-gpsr-for-woocommerce'),
        );
        wp_safe_redirect($this->url(['edit' => $id]));
        exit;
    }

    /**
     * The submitted contact, sanitised. Invalid email and contact addresses
     * are kept as typed, so the record shows what to fix instead of silently
     * losing it.
     *
     * @param array<array-key, mixed> $raw
     *
     * @return array<string, int|string>
     */
    public static function clean(array $raw): array
    {
        $clean = [];

        foreach (['role', 'name', 'trade_name', 'address_1', 'address_2', 'postcode', 'city', 'state', 'country', 'phone'] as $key) {
            $clean[$key] = sanitize_text_field(is_scalar($raw[$key] ?? null) ? (string) $raw[$key] : '');
        }

        $clean['id'] = absint(is_scalar($raw['id'] ?? null) ? $raw['id'] : 0);
        $email = trim(is_scalar($raw['email'] ?? null) ? (string) $raw['email'] : '');
        $clean['email'] = is_email($email) !== false ? sanitize_email($email) : sanitize_text_field($email);
        $url = trim(is_scalar($raw['contact_url'] ?? null) ? (string) $raw['contact_url'] : '');
        $clean['contact_url'] = $url === '' ? '' : (preg_match('#^https?://#i', $url) === 1 ? esc_url_raw($url) : sanitize_text_field($url));

        return $clean;
    }

    public function trash(): void
    {
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;

        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-gpsr-for-woocommerce'), 403);
        }

        check_admin_referer(self::TRASH . '_' . $id);
        $this->parties->trash($id);
        Flash::add('success', __('Contact moved to the trash.', 'fluko-gpsr-for-woocommerce'));
        wp_safe_redirect($this->url());
        exit;
    }

    public function restore(): void
    {
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;

        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-gpsr-for-woocommerce'), 403);
        }

        check_admin_referer(self::RESTORE . '_' . $id);
        $this->parties->restore($id);
        Flash::add('success', __('Contact restored.', 'fluko-gpsr-for-woocommerce'));
        wp_safe_redirect($this->url(['edit' => $id]));
        exit;
    }
}
