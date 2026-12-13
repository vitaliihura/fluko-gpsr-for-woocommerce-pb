<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Infrastructure\Feeds\FeedSources;
use Fluko\Gpsr\Infrastructure\Feeds\FeedValues;
use Fluko\Gpsr\Infrastructure\Catalog\LayerStore;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;
use Fluko\Gpsr\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Settings tab: the store defaults every product inherits when nothing more
 * specific is set, and the options of the plugin.
 */
final class SettingsTab implements Module
{
    public const SAVE = 'fluko_gpsr_save_settings';

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly LayerStore $store,
        private readonly Choices $choices,
    ) {}

    public function register(): void
    {
        $this->hooks->action('admin_post_' . self::SAVE, [$this, 'save'], 10, 0);
    }

    public function render(): void
    {
        $defaults = $this->store->store();
        $settings = Settings::all();
        $sections = [
            'defaults' => __('Store defaults', 'fluko-gpsr-for-woocommerce'),
            'storefront' => __('Product page', 'fluko-gpsr-for-woocommerce'),
            'guarantee' => __('Guarantee and batteries', 'fluko-gpsr-for-woocommerce'),
            'checks' => __('Checks', 'fluko-gpsr-for-woocommerce'),
            'feeds' => __('Product feeds', 'fluko-gpsr-for-woocommerce'),
            'plugin' => __('Plugin', 'fluko-gpsr-for-woocommerce'),
        ];
        $select = function (Field $field, string $label, string $hint) use ($defaults): void {
            $id = 'fluko-gpsr-default-' . str_replace('_', '-', $field->value);
            $value = $defaults->formValue($field);
            ?>
            <div class="fluko-admin__field">
                <label class="fluko-label" for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
                <select class="fluko-field" id="<?php echo esc_attr($id); ?>" name="defaults[<?php echo esc_attr($field->value); ?>]" aria-describedby="<?php echo esc_attr($id . '-hint'); ?>">
                    <?php foreach ($this->choices->parties($field) as $key => $text) : ?>
                        <option value="<?php echo esc_attr((string) $key); ?>" <?php selected($value, (string) $key); ?>><?php echo esc_html($text); ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="fluko-admin__field-hint" id="<?php echo esc_attr($id . '-hint'); ?>"><?php echo esc_html($hint); ?></p>
            </div>
            <?php
        };
        ?>
        <form class="fluko-admin__with-toc" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-fluko-settings>
            <input type="hidden" name="action" value="<?php echo esc_attr(self::SAVE); ?>">
            <?php wp_nonce_field(self::SAVE); ?>
            <ul class="fluko-admin__toc" aria-label="<?php esc_attr_e('Settings sections', 'fluko-gpsr-for-woocommerce'); ?>">
                <?php foreach ($sections as $id => $label) : ?>
                    <li><a href="#<?php echo esc_attr($id); ?>" <?php echo $id === 'defaults' ? 'aria-current="true"' : ''; ?>><?php echo esc_html($label); ?></a></li>
                <?php endforeach; ?>
            </ul>

            <div class="fluko-admin__stack">
                <section class="fluko-admin__card fluko-admin__section" id="defaults">
                    <h2 class="fluko-admin__card-title"><?php echo esc_html($sections['defaults']); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('Used by every product that has no value of its own, on its brand or on its category. Handy when one company makes or imports everything you sell.', 'fluko-gpsr-for-woocommerce'); ?></p>
                    <div class="fluko-admin__fields">
                        <?php $select(Field::Manufacturer, __('Manufacturer', 'fluko-gpsr-for-woocommerce'), __('A shop selling under its own brand is the manufacturer itself.', 'fluko-gpsr-for-woocommerce')); ?>
                        <?php $select(Field::ResponsiblePerson, __('EU responsible person', 'fluko-gpsr-for-woocommerce'), __('Needed for products of manufacturers outside the EU.', 'fluko-gpsr-for-woocommerce')); ?>
                        <?php $select(Field::Importer, __('Importer', 'fluko-gpsr-for-woocommerce'), __('A shop that brings goods into the EU itself is the importer.', 'fluko-gpsr-for-woocommerce')); ?>
                        <div class="fluko-admin__field">
                            <label class="fluko-label" for="fluko-gpsr-default-warnings"><?php esc_html_e('Warnings and safety information', 'fluko-gpsr-for-woocommerce'); ?></label>
                            <textarea class="fluko-field" id="fluko-gpsr-default-warnings" name="defaults[warnings]" rows="4"><?php echo esc_textarea($defaults->formValue(Field::Warnings)); ?></textarea>
                            <p class="fluko-admin__field-hint"><?php esc_html_e('In the language of your customers. Products, brands and categories can replace it with their own text.', 'fluko-gpsr-for-woocommerce'); ?></p>
                        </div>
                        <label class="fluko-switch">
                            <input type="checkbox" name="defaults[no_warnings]" value="yes" <?php checked($defaults->get(Field::NoWarnings) === true); ?>>
                            <span class="fluko-switch__text">
                                <strong><?php esc_html_e('Products need no warnings by default', 'fluko-gpsr-for-woocommerce'); ?></strong>
                                <small><?php esc_html_e('For goods that can be used safely without any warning. The check then accepts products without a warning text.', 'fluko-gpsr-for-woocommerce'); ?></small>
                            </span>
                        </label>
                    </div>
                </section>

                <section class="fluko-admin__card fluko-admin__section" id="storefront">
                    <h2 class="fluko-admin__card-title"><?php echo esc_html($sections['storefront']); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('Where and how the product page shows the safety information. Block themes get the Product safety block, classic themes the same markup through WooCommerce hooks; the [fluko_gpsr] shortcode works everywhere.', 'fluko-gpsr-for-woocommerce'); ?></p>
                    <div class="fluko-admin__fields">
                        <div class="fluko-admin__field">
                            <label class="fluko-label" for="fluko-gpsr-placement"><?php esc_html_e('Placement', 'fluko-gpsr-for-woocommerce'); ?></label>
                            <select class="fluko-field" id="fluko-gpsr-placement" name="settings[placement]" aria-describedby="fluko-gpsr-placement-hint">
                                <?php
                                $placements = [
                                    'block' => __('Open block under the product summary', 'fluko-gpsr-for-woocommerce'),
                                    'summary' => __('In the summary, after the add to cart button', 'fluko-gpsr-for-woocommerce'),
                                    'tab' => __('Product tab', 'fluko-gpsr-for-woocommerce'),
                                    'none' => __('Nowhere, I place the block or the shortcode myself', 'fluko-gpsr-for-woocommerce'),
                                ];
        ?>
                                <?php foreach ($placements as $value => $label) : ?>
                                    <option value="<?php echo esc_attr($value); ?>" <?php selected((string) $settings['placement'], $value); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="fluko-admin__field-hint" id="fluko-gpsr-placement-hint"><?php esc_html_e('Article 19 asks for the information to be clear and visible. A tab or an accordion hides it until a click, and some authorities read that as not visible enough.', 'fluko-gpsr-for-woocommerce'); ?></p>
                        </div>
                        <div class="fluko-admin__field">
                            <span class="fluko-label" id="fluko-gpsr-style-label"><?php esc_html_e('Look', 'fluko-gpsr-for-woocommerce'); ?></span>
                            <div class="fluko-segment fluko-segment--sm" role="radiogroup" aria-labelledby="fluko-gpsr-style-label">
                                <?php
        $styles = [
            'theme' => __('Theme', 'fluko-gpsr-for-woocommerce'),
            'brand' => __('Fluko', 'fluko-gpsr-for-woocommerce'),
            'none' => __('No CSS', 'fluko-gpsr-for-woocommerce'),
        ];
        ?>
                                <?php foreach ($styles as $value => $label) : ?>
                                    <label><input type="radio" name="settings[style]" value="<?php echo esc_attr($value); ?>" <?php checked((string) $settings['style'], $value); ?>><span><?php echo esc_html($label); ?></span></label>
                                <?php endforeach; ?>
                            </div>
                            <p class="fluko-admin__field-hint"><?php esc_html_e('Theme keeps the fonts and colours of your theme. Fluko adds a light card. No CSS leaves all styling to the theme.', 'fluko-gpsr-for-woocommerce'); ?></p>
                        </div>
                        <label class="fluko-switch">
                            <input type="checkbox" name="settings[nosnippet]" value="1" <?php checked(! empty($settings['nosnippet'])); ?>>
                            <span class="fluko-switch__text">
                                <strong><?php esc_html_e('Keep it out of search snippets', 'fluko-gpsr-for-woocommerce'); ?></strong>
                                <small><?php esc_html_e('Adds data-nosnippet, so Google does not quote addresses and warnings in search results instead of the product description.', 'fluko-gpsr-for-woocommerce'); ?></small>
                            </span>
                        </label>
                    </div>
                </section>

                <section class="fluko-admin__card fluko-admin__section" id="guarantee">
                    <h2 class="fluko-admin__card-title"><?php echo esc_html($sections['guarantee']); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('The durability guarantee, software updates, repair and battery of each product are set on the product, its brand, its category or in rules.', 'fluko-gpsr-for-woocommerce'); ?></p>
                    <div class="fluko-admin__fields">
                        <label class="fluko-switch">
                            <input type="checkbox" name="settings[guarantee_notice]" value="1" <?php checked(! empty($settings['guarantee_notice'])); ?>>
                            <span class="fluko-switch__text">
                                <strong><?php esc_html_e('Link to the legal guarantee rights', 'fluko-gpsr-for-woocommerce'); ?></strong>
                                <small><?php esc_html_e('Adds a link to the EU page on the two year legal guarantee to the product safety block, before the order button and to order emails. Turn off when another plugin or the theme already shows the EU guarantee notice.', 'fluko-gpsr-for-woocommerce'); ?></small>
                            </span>
                        </label>
                        <div class="fluko-admin__field">
                            <label class="fluko-label" for="fluko-gpsr-battery-text"><?php esc_html_e('Returning waste batteries', 'fluko-gpsr-for-woocommerce'); ?></label>
                            <textarea class="fluko-field" id="fluko-gpsr-battery-text" name="settings[battery_text]" rows="3" placeholder="<?php echo esc_attr(\Fluko\Gpsr\Frontend\Guarantee::batteryText()); ?>" aria-describedby="fluko-gpsr-battery-text-hint"><?php echo esc_textarea((string) $settings['battery_text']); ?></textarea>
                            <p class="fluko-admin__field-hint" id="fluko-gpsr-battery-text-hint"><?php esc_html_e('Shown with products that have a battery and in their order emails: how customers return waste batteries free of charge. Leave empty for the text shown in the field.', 'fluko-gpsr-for-woocommerce'); ?></p>
                        </div>
                    </div>
                </section>

                <section class="fluko-admin__card fluko-admin__section" id="checks">
                    <h2 class="fluko-admin__card-title"><?php echo esc_html($sections['checks']); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('How the plugin decides that a product has everything Article 19 asks for.', 'fluko-gpsr-for-woocommerce'); ?></p>
                    <div class="fluko-admin__fields">
                        <label class="fluko-switch">
                            <input type="checkbox" name="settings[name_as_type]" value="1" <?php checked(! empty($settings['name_as_type'])); ?>>
                            <span class="fluko-switch__text">
                                <strong><?php esc_html_e('The product name states the type or model', 'fluko-gpsr-for-woocommerce'); ?></strong>
                                <small><?php esc_html_e('Turn on if names already say what the product is, for example "Wooden train set WT-12". Then a separate model field is not required.', 'fluko-gpsr-for-woocommerce'); ?></small>
                            </span>
                        </label>
                        <div class="fluko-admin__field">
                            <span class="fluko-label" id="fluko-gpsr-schedule-label"><?php esc_html_e('Scheduled check', 'fluko-gpsr-for-woocommerce'); ?></span>
                            <div class="fluko-segment fluko-segment--sm" role="radiogroup" aria-labelledby="fluko-gpsr-schedule-label" aria-describedby="fluko-gpsr-schedule-hint">
                                <?php
        $schedules = [
            'weekly' => __('Weekly', 'fluko-gpsr-for-woocommerce'),
            'daily' => __('Daily', 'fluko-gpsr-for-woocommerce'),
            'off' => __('Off', 'fluko-gpsr-for-woocommerce'),
        ];
        ?>
                                <?php foreach ($schedules as $value => $label) : ?>
                                    <label><input type="radio" name="settings[check_schedule]" value="<?php echo esc_attr($value); ?>" <?php checked((string) $settings['check_schedule'], $value); ?>><span><?php echo esc_html($label); ?></span></label>
                                <?php endforeach; ?>
                            </div>
                            <p class="fluko-admin__field-hint" id="fluko-gpsr-schedule-hint"><?php esc_html_e('Checks the whole catalogue again in the background and emails a list of products that got new gaps since the last check. No email when nothing new is missing.', 'fluko-gpsr-for-woocommerce'); ?></p>
                        </div>
                        <div class="fluko-admin__field">
                            <label class="fluko-label" for="fluko-gpsr-check-email"><?php esc_html_e('Send the report to', 'fluko-gpsr-for-woocommerce'); ?></label>
                            <input class="fluko-field" type="text" id="fluko-gpsr-check-email" name="settings[check_email]" value="<?php echo esc_attr((string) $settings['check_email']); ?>"
                                placeholder="<?php echo esc_attr((string) get_option('admin_email')); ?>" autocomplete="email" aria-describedby="fluko-gpsr-check-email-hint">
                            <p class="fluko-admin__field-hint" id="fluko-gpsr-check-email-hint"><?php esc_html_e('One or more email addresses separated by commas. Empty means the site admin email.', 'fluko-gpsr-for-woocommerce'); ?></p>
                        </div>
                    </div>
                </section>

                <section class="fluko-admin__card fluko-admin__section" id="feeds">
                    <h2 class="fluko-admin__card-title"><?php echo esc_html($sections['feeds']); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('Feeds get the same data the product page shows, with the values a product takes from its brand, category, a rule or the store.', 'fluko-gpsr-for-woocommerce'); ?></p>
                    <ul class="fluko-gpsr-feeds">
                        <?php foreach (FeedSources::plugins() as $name => $active) : ?>
                            <li>
                                <span><?php echo esc_html($name); ?></span>
                                <?php if ($active) : ?>
                                    <span class="fluko-badge fluko-badge--ok"><?php esc_html_e('Active', 'fluko-gpsr-for-woocommerce'); ?></span>
                                <?php else : ?>
                                    <span class="fluko-badge"><?php esc_html_e('Not active', 'fluko-gpsr-for-woocommerce'); ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <div class="fluko-admin__fields">
                        <label class="fluko-switch">
                            <input type="checkbox" name="settings[feeds_google]" value="1" <?php checked(! empty($settings['feeds_google'])); ?>>
                            <span class="fluko-switch__text">
                                <strong><?php esc_html_e('Send safety data to Google for WooCommerce', 'fluko-gpsr-for-woocommerce'); ?></strong>
                                <small><?php esc_html_e('Manufacturer, responsible person, importer, type or model, pictograms and warnings go to Merchant Center as product details, PDF documents as document links. When a rule, brand, category or directory entry changes, the affected products are sent again.', 'fluko-gpsr-for-woocommerce'); ?></small>
                            </span>
                        </label>
                        <label class="fluko-switch">
                            <input type="checkbox" name="settings[feeds_mpn]" value="1" <?php checked(! empty($settings['feeds_mpn'])); ?>>
                            <span class="fluko-switch__text">
                                <strong><?php esc_html_e('Use the type or model as MPN', 'fluko-gpsr-for-woocommerce'); ?></strong>
                                <small><?php esc_html_e('For Google products without an MPN. Turn on only when your models are the manufacturer part numbers.', 'fluko-gpsr-for-woocommerce'); ?></small>
                            </span>
                        </label>
                        <p class="fluko-admin__hint"><?php esc_html_e('In CTX Feed, Product Feed PRO and RexFeed choose the Fluko GPSR sources in the field mapping of a feed.', 'fluko-gpsr-for-woocommerce'); ?></p>
                        <label class="fluko-switch">
                            <input type="checkbox" name="settings[feeds_meta]" value="1" <?php checked(! empty($settings['feeds_meta'])); ?>>
                            <span class="fluko-switch__text">
                                <strong><?php esc_html_e('Store the values in product meta', 'fluko-gpsr-for-woocommerce'); ?></strong>
                                <small>
                                    <?php
        printf(
            /* translators: %s: example meta key. */
            esc_html__('For other feed plugins that read custom fields, for example %s. The values are updated each time a product is checked again.', 'fluko-gpsr-for-woocommerce'),
            '<code>' . esc_html(FeedValues::META_PREFIX . 'manufacturer') . '</code>',
        );
        ?>
                                </small>
                            </span>
                        </label>
                    </div>
                </section>

                <section class="fluko-admin__card fluko-admin__section" id="plugin">
                    <h2 class="fluko-admin__card-title"><?php echo esc_html($sections['plugin']); ?></h2>
                    <div class="fluko-admin__fields">
                        <label class="fluko-check">
                            <input type="checkbox" class="fluko-check__input" name="settings[delete_data]" value="1" <?php checked(! empty($settings['delete_data'])); ?>>
                            <span><?php esc_html_e('Delete all plugin data, including the directory and product safety data, when the plugin is deleted', 'fluko-gpsr-for-woocommerce'); ?></span>
                        </label>
                    </div>
                </section>

                <div class="fluko-admin__savebar" data-fluko-state="clean">
                    <span class="fluko-status fluko-status--ok" data-fluko-dirty role="status"
                        data-clean="<?php esc_attr_e('All changes saved', 'fluko-gpsr-for-woocommerce'); ?>"
                        data-many="<?php /* translators: %d: number of changed fields. */ esc_attr_e('Unsaved changes: %d', 'fluko-gpsr-for-woocommerce'); ?>"><?php esc_html_e('All changes saved', 'fluko-gpsr-for-woocommerce'); ?></span>
                    <button type="submit" class="fluko-btn fluko-btn--accent"><?php esc_html_e('Save changes', 'fluko-gpsr-for-woocommerce'); ?></button>
                </div>
            </div>
        </form>
        <?php
    }

    public function save(): void
    {
        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-gpsr-for-woocommerce'), 403);
        }

        check_admin_referer(self::SAVE);

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per field below.
        $defaults = isset($_POST['defaults']) && is_array($_POST['defaults']) ? wp_unslash($_POST['defaults']) : [];
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Settings::sanitize() cleans it.
        $settings = isset($_POST['settings']) && is_array($_POST['settings']) ? wp_unslash($_POST['settings']) : [];

        $this->store->saveStore([
            Field::Manufacturer->value => absint($defaults[Field::Manufacturer->value] ?? 0),
            Field::ResponsiblePerson->value => absint($defaults[Field::ResponsiblePerson->value] ?? 0),
            Field::Importer->value => absint($defaults[Field::Importer->value] ?? 0),
            Field::Warnings->value => FieldInput::warnings($defaults[Field::Warnings->value] ?? ''),
            // Unticked means "not set" at store level: there is nothing to inherit from.
            Field::NoWarnings->value => isset($defaults[Field::NoWarnings->value]) ? 'yes' : '',
        ]);
        update_option(Settings::OPTION, Settings::sanitize($settings), false);

        Flash::add('success', __('Settings saved.', 'fluko-gpsr-for-woocommerce'));
        wp_safe_redirect($this->info->settingsUrl('settings'));
        exit;
    }
}
