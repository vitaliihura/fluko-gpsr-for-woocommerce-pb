<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Domain\Condition;
use Fluko\Gpsr\Domain\ConditionType;
use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\Rule;
use Fluko\Gpsr\Infrastructure\Catalog\ProductSafety;
use Fluko\Gpsr\Infrastructure\Rules\RuleRepository;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;
use Fluko\Gpsr\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Rules tab: assign safety data to every product that meets conditions, for
 * example a manufacturer to everything with a tag or an SKU prefix. Rules
 * are live: new products pick them up, and removing a rule takes its values
 * away again.
 */
final class RulesTab implements Module
{
    public const SAVE = 'fluko_gpsr_save_rule';
    public const DELETE = 'fluko_gpsr_delete_rule';
    public const MOVE = 'fluko_gpsr_move_rule';

    /** Lists longer than this get a filter field above them. */
    private const FILTER_FROM = 8;

    public function __construct(
        private readonly PluginInfo $info,
        private readonly Hooks $hooks,
        private readonly RuleRepository $rules,
        private readonly Choices $choices,
        private readonly PictogramPicker $pictograms,
    ) {}

    public function register(): void
    {
        $this->hooks->action('admin_post_' . self::SAVE, [$this, 'save'], 10, 0);
        $this->hooks->action('admin_post_' . self::DELETE, [$this, 'delete'], 10, 0);
        $this->hooks->action('admin_post_' . self::MOVE, [$this, 'move'], 10, 0);
    }

    /**
     * @param array<string, int|string> $args
     */
    public function url(array $args = []): string
    {
        return add_query_arg($args, $this->info->settingsUrl('rules'));
    }

    public function render(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only routing.
        $edit = isset($_GET['edit']) ? sanitize_key(wp_unslash($_GET['edit'])) : '';

        if ($edit === 'new') {
            $this->renderForm(null);

            return;
        }

        $rule = $edit !== '' ? $this->rules->get((int) $edit) : null;

        if ($rule !== null) {
            $this->renderForm($rule);

            return;
        }

        $this->renderList();
    }

    public static function conditionLabel(ConditionType $type): string
    {
        return match ($type) {
            ConditionType::Category => __('Categories', 'fluko-gpsr-for-woocommerce'),
            ConditionType::Brand => __('Brands', 'fluko-gpsr-for-woocommerce'),
            ConditionType::Tag => __('Tags', 'fluko-gpsr-for-woocommerce'),
            ConditionType::Attribute => __('Attribute values', 'fluko-gpsr-for-woocommerce'),
            ConditionType::ShippingClass => __('Shipping classes', 'fluko-gpsr-for-woocommerce'),
            ConditionType::SkuPrefix => __('SKU starts with', 'fluko-gpsr-for-woocommerce'),
        };
    }

    /**
     * The conditions in words, for the list: "Tags: battery; SKU starts with: ABC-".
     */
    public static function describeConditions(Rule $rule): string
    {
        $parts = [];

        foreach ($rule->conditions as $condition) {
            $parts[] = sprintf('%s: %s', self::conditionLabel($condition->type), implode(', ', self::valueNames($condition)));
        }

        return implode('; ', $parts);
    }

    /**
     * @return list<string>
     */
    private static function valueNames(Condition $condition): array
    {
        if (! $condition->type->holdsTerms()) {
            return array_map('strval', $condition->values);
        }

        return array_map(static function ($id): string {
            $term = get_term((int) $id);

            return $term instanceof \WP_Term ? $term->name : '#' . $id;
        }, $condition->values);
    }

    /**
     * What the rule sets, in words.
     */
    private function describeValues(Rule $rule): string
    {
        $parts = [];
        $layer = $rule->layer;

        foreach ([Field::Manufacturer, Field::ResponsiblePerson, Field::Importer] as $field) {
            if ($layer->has($field)) {
                $parties = $this->choices->parties($field);
                $parts[] = sprintf('%s: %s', Labels::role(Choices::roleOf($field)), $parties[$layer->formValue($field)] ?? '#' . $layer->formValue($field));
            }
        }

        if ($layer->has(Field::Warnings)) {
            $parts[] = __('Warnings', 'fluko-gpsr-for-woocommerce');
        }

        if ($layer->has(Field::NoWarnings)) {
            $parts[] = $layer->get(Field::NoWarnings) === true ? __('No warnings needed', 'fluko-gpsr-for-woocommerce') : __('Warnings needed', 'fluko-gpsr-for-woocommerce');
        }

        if ($layer->has(Field::Pictograms)) {
            $parts[] = PictogramPicker::summary(PictogramPicker::numbers($layer->get(Field::Pictograms)));
        }

        if ($layer->has(Field::Excluded)) {
            $parts[] = $layer->get(Field::Excluded) === true ? __('Outside GPSR', 'fluko-gpsr-for-woocommerce') : __('Within GPSR', 'fluko-gpsr-for-woocommerce');
        }

        if ($layer->has(Field::GuaranteeYears)) {
            /* translators: %s: guarantee length, for example "3 years". */
            $parts[] = sprintf(__('Durability guarantee: %s', 'fluko-gpsr-for-woocommerce'), Labels::years($layer->formValue(Field::GuaranteeYears)));
        }

        if ($layer->has(Field::SoftwareUpdates)) {
            $parts[] = __('Software updates', 'fluko-gpsr-for-woocommerce');
        }

        if ($layer->has(Field::RepairInfo)) {
            $parts[] = __('Spare parts and repair', 'fluko-gpsr-for-woocommerce');
        }

        if ($layer->has(Field::Battery)) {
            $parts[] = Labels::batteries()[$layer->formValue(Field::Battery)] ?? '';
        }

        return implode('; ', array_filter($parts));
    }

    private function renderList(): void
    {
        $rules = $this->rules->all();
        $last = count($rules) - 1;
        ?>
        <section class="fluko-admin__card">
            <div class="fluko-admin__card-head">
                <div>
                    <h2 class="fluko-admin__card-title"><?php esc_html_e('Rules', 'fluko-gpsr-for-woocommerce'); ?></h2>
                    <p class="fluko-admin__hint"><?php esc_html_e('Give safety data to every product that meets conditions, for example a manufacturer to all products tagged "battery" or with an SKU starting with "ABC-". New products pick the rules up on their own. Values set on a product or variation always win; a rule wins over brands, categories and store defaults.', 'fluko-gpsr-for-woocommerce'); ?></p>
                </div>
                <a class="fluko-btn <?php echo $rules === [] ? 'fluko-btn--accent' : 'fluko-btn--ink'; ?>" href="<?php echo esc_url($this->url(['edit' => 'new'])); ?>"><?php esc_html_e('Add rule', 'fluko-gpsr-for-woocommerce'); ?></a>
            </div>

            <?php if ($rules === []) : ?>
                <div class="fluko-admin__empty">
                    <p><?php esc_html_e('No rules yet. Brands, categories and store defaults cover most shops; rules help when products of one manufacturer are spread across categories.', 'fluko-gpsr-for-woocommerce'); ?></p>
                </div>
            <?php else : ?>
                <p class="fluko-admin__hint"><?php esc_html_e('When several rules match a product, the higher one in the list wins for each value it sets.', 'fluko-gpsr-for-woocommerce'); ?></p>
                <table class="fluko-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Rule', 'fluko-gpsr-for-woocommerce'); ?></th>
                            <th><?php esc_html_e('Conditions', 'fluko-gpsr-for-woocommerce'); ?></th>
                            <th><?php esc_html_e('Sets', 'fluko-gpsr-for-woocommerce'); ?></th>
                            <th><?php esc_html_e('Order', 'fluko-gpsr-for-woocommerce'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rules as $index => $rule) : ?>
                            <tr>
                                <td data-label="<?php esc_attr_e('Rule', 'fluko-gpsr-for-woocommerce'); ?>">
                                    <a href="<?php echo esc_url($this->url(['edit' => $rule->id])); ?>"><?php echo esc_html($rule->name !== '' ? $rule->name : sprintf('#%d', $rule->id)); ?></a>
                                    <?php if (! $rule->enabled) : ?>
                                        <span class="fluko-badge"><?php esc_html_e('Off', 'fluko-gpsr-for-woocommerce'); ?></span>
                                    <?php elseif ($rule->conditions === []) : ?>
                                        <span class="fluko-badge fluko-badge--warning"><?php esc_html_e('No conditions', 'fluko-gpsr-for-woocommerce'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td data-label="<?php esc_attr_e('Conditions', 'fluko-gpsr-for-woocommerce'); ?>"><?php echo esc_html(self::describeConditions($rule)); ?></td>
                                <td data-label="<?php esc_attr_e('Sets', 'fluko-gpsr-for-woocommerce'); ?>"><?php echo esc_html($this->describeValues($rule)); ?></td>
                                <td data-label="<?php esc_attr_e('Order', 'fluko-gpsr-for-woocommerce'); ?>">
                                    <div class="fluko-admin__actions">
                                        <?php $this->moveButton($rule, -1, $index === 0); ?>
                                        <?php $this->moveButton($rule, 1, $index === $last); ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
        <?php
    }

    private function moveButton(Rule $rule, int $step, bool $disabled): void
    {
        $label = $step < 0
            /* translators: %s: rule name. */
            ? sprintf(__('Move %s up', 'fluko-gpsr-for-woocommerce'), $rule->name)
            /* translators: %s: rule name. */
            : sprintf(__('Move %s down', 'fluko-gpsr-for-woocommerce'), $rule->name);
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr(self::MOVE); ?>">
            <input type="hidden" name="id" value="<?php echo esc_attr((string) $rule->id); ?>">
            <input type="hidden" name="step" value="<?php echo esc_attr((string) $step); ?>">
            <?php wp_nonce_field(self::MOVE . '_' . $rule->id); ?>
            <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm" aria-label="<?php echo esc_attr($label); ?>" <?php disabled($disabled); ?>>
                <?php echo $step < 0 ? esc_html__('Up', 'fluko-gpsr-for-woocommerce') : esc_html__('Down', 'fluko-gpsr-for-woocommerce'); ?>
            </button>
        </form>
        <?php
    }

    private function renderForm(?Rule $rule): void
    {
        $layer = $rule?->layer;
        $notSet = __('Not set by this rule', 'fluko-gpsr-for-woocommerce');
        $select = function (Field $field, string $label, array $options) use ($layer): void {
            $id = 'fluko-gpsr-rule-' . str_replace('_', '-', $field->value);
            $value = $layer?->formValue($field) ?? '';
            ?>
            <div class="fluko-admin__field">
                <label class="fluko-label" for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
                <select class="fluko-field" id="<?php echo esc_attr($id); ?>" name="rule[values][<?php echo esc_attr($field->value); ?>]">
                    <?php foreach ($options as $key => $text) : ?>
                        <option value="<?php echo esc_attr((string) $key); ?>" <?php selected($value, (string) $key); ?>><?php echo esc_html($text); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php
        };
        $parties = fn(Field $field): array => ['' => $notSet] + array_slice($this->choices->parties($field), 1, null, true);
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-fluko-settings>
            <input type="hidden" name="action" value="<?php echo esc_attr(self::SAVE); ?>">
            <input type="hidden" name="rule[id]" value="<?php echo esc_attr((string) ($rule->id ?? 0)); ?>">
            <?php wp_nonce_field(self::SAVE); ?>
            <div class="fluko-admin__columns">
                <div class="fluko-admin__stack">
                    <section class="fluko-admin__card">
                        <h2 class="fluko-admin__card-title"><?php $rule === null ? esc_html_e('New rule', 'fluko-gpsr-for-woocommerce') : esc_html_e('Edit rule', 'fluko-gpsr-for-woocommerce'); ?></h2>
                        <div class="fluko-admin__fields">
                            <div class="fluko-admin__field">
                                <label class="fluko-label" for="fluko-gpsr-rule-name"><?php esc_html_e('Name', 'fluko-gpsr-for-woocommerce'); ?></label>
                                <input class="fluko-field" type="text" id="fluko-gpsr-rule-name" name="rule[name]" value="<?php echo esc_attr($rule->name ?? ''); ?>" required
                                    aria-describedby="fluko-gpsr-rule-name-hint">
                                <p class="fluko-admin__field-hint" id="fluko-gpsr-rule-name-hint"><?php esc_html_e('Shown next to inherited values, for example "Batteries from Acme".', 'fluko-gpsr-for-woocommerce'); ?></p>
                            </div>
                            <label class="fluko-switch">
                                <input type="checkbox" name="rule[enabled]" value="1" <?php checked($rule->enabled ?? true); ?>>
                                <span class="fluko-switch__text">
                                    <strong><?php esc_html_e('Rule is on', 'fluko-gpsr-for-woocommerce'); ?></strong>
                                    <small><?php esc_html_e('Turn off to stop the rule without losing it.', 'fluko-gpsr-for-woocommerce'); ?></small>
                                </span>
                            </label>
                        </div>
                    </section>

                    <section class="fluko-admin__card">
                        <h2 class="fluko-admin__card-title"><?php esc_html_e('Products it applies to', 'fluko-gpsr-for-woocommerce'); ?></h2>
                        <p class="fluko-admin__hint"><?php esc_html_e('A product must meet every condition you fill in, and any one of the values ticked within a condition. Subcategories count as their parent category. Variations follow their product.', 'fluko-gpsr-for-woocommerce'); ?></p>
                        <div class="fluko-admin__fields">
                            <?php foreach (ConditionType::cases() as $type) : ?>
                                <?php $this->renderCondition($type, $rule?->condition($type)); ?>
                            <?php endforeach; ?>
                        </div>
                    </section>

                    <section class="fluko-admin__card">
                        <h2 class="fluko-admin__card-title"><?php esc_html_e('What it sets', 'fluko-gpsr-for-woocommerce'); ?></h2>
                        <p class="fluko-admin__hint"><?php esc_html_e('Leave a value empty to keep what the product inherits from elsewhere.', 'fluko-gpsr-for-woocommerce'); ?></p>
                        <div class="fluko-admin__fields">
                            <?php $select(Field::Manufacturer, __('Manufacturer', 'fluko-gpsr-for-woocommerce'), $parties(Field::Manufacturer)); ?>
                            <?php $select(Field::ResponsiblePerson, __('EU responsible person', 'fluko-gpsr-for-woocommerce'), $parties(Field::ResponsiblePerson)); ?>
                            <?php $select(Field::Importer, __('Importer', 'fluko-gpsr-for-woocommerce'), $parties(Field::Importer)); ?>
                            <div class="fluko-admin__field">
                                <label class="fluko-label" for="fluko-gpsr-rule-warnings"><?php esc_html_e('Warnings and safety information', 'fluko-gpsr-for-woocommerce'); ?></label>
                                <textarea class="fluko-field" id="fluko-gpsr-rule-warnings" name="rule[values][warnings]" rows="4"><?php echo esc_textarea($layer?->formValue(Field::Warnings) ?? ''); ?></textarea>
                            </div>
                            <?php $select(Field::NoWarnings, __('Warnings needed', 'fluko-gpsr-for-woocommerce'), Choices::flag($notSet, __('No, these products need no warnings', 'fluko-gpsr-for-woocommerce'), __('Yes, warnings are needed', 'fluko-gpsr-for-woocommerce'))); ?>
                            <div class="fluko-admin__field">
                                <span class="fluko-label" id="fluko-gpsr-rule-pictograms-label"><?php esc_html_e('Hazard pictograms', 'fluko-gpsr-for-woocommerce'); ?></span>
                                <div role="group" aria-labelledby="fluko-gpsr-rule-pictograms-label">
                                    <?php $this->pictograms->render('rule[values][pictograms]', PictogramPicker::numbers($layer?->get(Field::Pictograms)), 'fluko-gpsr-rule-pictogram', true); ?>
                                </div>
                            </div>
                            <?php $select(Field::Excluded, __('GPSR applies', 'fluko-gpsr-for-woocommerce'), Choices::flag($notSet, __('No, outside GPSR (food, medicines, second-hand antiques)', 'fluko-gpsr-for-woocommerce'), __('Yes, within GPSR', 'fluko-gpsr-for-woocommerce'))); ?>
                        </div>
                    </section>

                    <section class="fluko-admin__card">
                        <h2 class="fluko-admin__card-title"><?php esc_html_e('Guarantee, repair and batteries', 'fluko-gpsr-for-woocommerce'); ?></h2>
                        <div class="fluko-admin__fields">
                            <div class="fluko-admin__row">
                                <div class="fluko-admin__field">
                                    <label class="fluko-label" for="fluko-gpsr-rule-guarantee-years"><?php esc_html_e('Producer durability guarantee, years', 'fluko-gpsr-for-woocommerce'); ?></label>
                                    <input class="fluko-field" type="text" inputmode="decimal" id="fluko-gpsr-rule-guarantee-years" name="rule[values][guarantee_years]" value="<?php echo esc_attr($layer?->formValue(Field::GuaranteeYears) ?? ''); ?>" aria-describedby="fluko-gpsr-rule-guarantee-hint">
                                    <p class="fluko-admin__field-hint" id="fluko-gpsr-rule-guarantee-hint"><?php esc_html_e('More than two years, whole or half, for example 3 or 2.5.', 'fluko-gpsr-for-woocommerce'); ?></p>
                                </div>
                                <div class="fluko-admin__field">
                                    <label class="fluko-label" for="fluko-gpsr-rule-software-updates"><?php esc_html_e('Software updates', 'fluko-gpsr-for-woocommerce'); ?></label>
                                    <input class="fluko-field" type="text" id="fluko-gpsr-rule-software-updates" name="rule[values][software_updates]" value="<?php echo esc_attr($layer?->formValue(Field::SoftwareUpdates) ?? ''); ?>" aria-describedby="fluko-gpsr-rule-software-hint">
                                    <p class="fluko-admin__field-hint" id="fluko-gpsr-rule-software-hint"><?php esc_html_e('For goods with software: for how long the producer provides updates.', 'fluko-gpsr-for-woocommerce'); ?></p>
                                </div>
                            </div>
                            <div class="fluko-admin__field">
                                <label class="fluko-label" for="fluko-gpsr-rule-repair-info"><?php esc_html_e('Spare parts and repair', 'fluko-gpsr-for-woocommerce'); ?></label>
                                <textarea class="fluko-field" id="fluko-gpsr-rule-repair-info" name="rule[values][repair_info]" rows="3"><?php echo esc_textarea($layer?->formValue(Field::RepairInfo) ?? ''); ?></textarea>
                            </div>
                            <?php $select(Field::Battery, __('Battery', 'fluko-gpsr-for-woocommerce'), ['' => $notSet] + Labels::batteries()); ?>
                        </div>
                    </section>

                    <div class="fluko-admin__savebar" data-fluko-state="<?php echo $rule === null ? 'dirty' : 'clean'; ?>" <?php echo $rule === null ? 'data-fluko-new' : ''; ?>>
                        <span class="fluko-status <?php echo $rule === null ? 'fluko-status--warning' : 'fluko-status--ok'; ?>" data-fluko-dirty role="status"
                            data-clean="<?php esc_attr_e('All changes saved', 'fluko-gpsr-for-woocommerce'); ?>"
                            data-many="<?php /* translators: %d: number of changed fields. */ esc_attr_e('Unsaved changes: %d', 'fluko-gpsr-for-woocommerce'); ?>"><?php $rule === null ? esc_html_e('New rule', 'fluko-gpsr-for-woocommerce') : esc_html_e('All changes saved', 'fluko-gpsr-for-woocommerce'); ?></span>
                        <button type="submit" class="fluko-btn fluko-btn--accent"><?php esc_html_e('Save rule', 'fluko-gpsr-for-woocommerce'); ?></button>
                    </div>
                </div>

                <aside class="fluko-admin__stack">
                    <section class="fluko-admin__card fluko-admin__card--soft">
                        <h2 class="fluko-admin__card-title"><?php esc_html_e('Order of values', 'fluko-gpsr-for-woocommerce'); ?></h2>
                        <p class="fluko-admin__hint"><?php esc_html_e('Each value comes from the first place that sets it: variation, product, rules from the top of the list, brand, category, store defaults.', 'fluko-gpsr-for-woocommerce'); ?></p>
                        <a class="fluko-btn fluko-btn--line fluko-btn--sm" href="<?php echo esc_url($this->url()); ?>"><?php esc_html_e('Back to the rules', 'fluko-gpsr-for-woocommerce'); ?></a>
                    </section>
                    <?php if ($rule !== null) : ?>
                        <section class="fluko-admin__card">
                            <h2 class="fluko-admin__card-title"><?php esc_html_e('Delete', 'fluko-gpsr-for-woocommerce'); ?></h2>
                            <p class="fluko-admin__hint"><?php esc_html_e('Products lose the values of this rule and inherit again from brands, categories and store defaults.', 'fluko-gpsr-for-woocommerce'); ?></p>
                            <div class="fluko-admin__actions">
                                <button type="submit" class="fluko-btn fluko-btn--line fluko-btn--sm" form="fluko-gpsr-delete-rule" data-fluko-confirm="<?php esc_attr_e('Delete this rule? Products inherit their values from elsewhere again.', 'fluko-gpsr-for-woocommerce'); ?>"><?php esc_html_e('Delete rule', 'fluko-gpsr-for-woocommerce'); ?></button>
                            </div>
                        </section>
                    <?php endif; ?>
                </aside>
            </div>
        </form>
        <?php if ($rule !== null) : ?>
            <form id="fluko-gpsr-delete-rule" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" hidden>
                <input type="hidden" name="action" value="<?php echo esc_attr(self::DELETE); ?>">
                <input type="hidden" name="id" value="<?php echo esc_attr((string) $rule->id); ?>">
                <?php wp_nonce_field(self::DELETE . '_' . $rule->id); ?>
            </form>
        <?php endif; ?>
        <?php
    }

    private function renderCondition(ConditionType $type, ?Condition $condition): void
    {
        $id = 'fluko-gpsr-rule-' . str_replace('_', '-', $type->value);
        $selected = $condition->values ?? [];

        if (! $type->holdsTerms()) {
            ?>
            <div class="fluko-admin__field">
                <label class="fluko-label" for="<?php echo esc_attr($id); ?>"><?php echo esc_html(self::conditionLabel($type)); ?></label>
                <input class="fluko-field" type="text" id="<?php echo esc_attr($id); ?>" name="rule[conditions][<?php echo esc_attr($type->value); ?>]"
                    value="<?php echo esc_attr(implode(', ', array_map('strval', $selected))); ?>" aria-describedby="<?php echo esc_attr($id . '-hint'); ?>">
                <p class="fluko-admin__field-hint" id="<?php echo esc_attr($id . '-hint'); ?>"><?php esc_html_e('One or more prefixes separated by commas, letter case ignored. The SKU of the product counts, not of its variations.', 'fluko-gpsr-for-woocommerce'); ?></p>
            </div>
            <?php

            return;
        }

        $options = self::termOptions($type);

        if ($options === []) {
            return;
        }
        ?>
        <div class="fluko-admin__field">
            <span class="fluko-label" id="<?php echo esc_attr($id . '-label'); ?>"><?php echo esc_html(self::conditionLabel($type)); ?></span>
            <?php if (count($options) > self::FILTER_FROM) : ?>
                <input class="fluko-field fluko-field--sm" type="search" data-fluko-gpsr-filter="<?php echo esc_attr($id); ?>"
                    aria-label="<?php /* translators: %s: condition name, for example Tags. */ echo esc_attr(sprintf(__('Filter %s', 'fluko-gpsr-for-woocommerce'), self::conditionLabel($type))); ?>"
                    placeholder="<?php esc_attr_e('Type to filter', 'fluko-gpsr-for-woocommerce'); ?>">
            <?php endif; ?>
            <div class="fluko-scroll fluko-scroll--framed fluko-gpsr-terms" id="<?php echo esc_attr($id); ?>" role="group" aria-labelledby="<?php echo esc_attr($id . '-label'); ?>">
                <?php foreach ($options as $termId => [$name, $depth]) : ?>
                    <label class="fluko-check" style="<?php echo esc_attr('--fluko-gpsr-depth: ' . $depth); ?>">
                        <input class="fluko-check__input" type="checkbox" name="rule[conditions][<?php echo esc_attr($type->value); ?>][]" value="<?php echo esc_attr((string) $termId); ?>" <?php checked(in_array($termId, $selected, true)); ?>>
                        <span><?php echo esc_html($name); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Terms a condition can pick, parents before their children.
     *
     * @return array<int, array{0: string, 1: int}> Term ID => name and depth.
     */
    public static function termOptions(ConditionType $type): array
    {
        if ($type === ConditionType::Attribute) {
            $options = [];

            foreach (wc_get_attribute_taxonomies() as $attribute) {
                $taxonomy = wc_attribute_taxonomy_name($attribute->attribute_name);

                foreach (self::terms($taxonomy) as $term) {
                    $options[$term->term_id] = [sprintf('%s: %s', $attribute->attribute_label, $term->name), 0];
                }
            }

            return $options;
        }

        $taxonomy = match ($type) {
            ConditionType::Category => ProductSafety::CATEGORY_TAXONOMY,
            ConditionType::Brand => ProductSafety::BRAND_TAXONOMY,
            ConditionType::Tag => 'product_tag',
            default => 'product_shipping_class',
        };
        $terms = self::terms($taxonomy);
        $children = [];

        foreach ($terms as $term) {
            $children[$term->parent][] = $term;
        }

        $options = [];
        $walk = static function (int $parent, int $depth) use (&$walk, &$options, $children): void {
            foreach ($children[$parent] ?? [] as $term) {
                $options[$term->term_id] = [$term->name, $depth];
                $walk($term->term_id, $depth + 1);
            }
        };
        $walk(0, 0);

        // Terms whose parent is missing still get listed.
        foreach ($terms as $term) {
            $options[$term->term_id] ??= [$term->name, 0];
        }

        return $options;
    }

    /**
     * @return list<\WP_Term>
     */
    private static function terms(string $taxonomy): array
    {
        if (! taxonomy_exists($taxonomy)) {
            return [];
        }

        $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'orderby' => 'name']);

        return is_array($terms) ? array_values(array_filter($terms, static fn($term): bool => $term instanceof \WP_Term)) : [];
    }

    public function save(): void
    {
        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-gpsr-for-woocommerce'), 403);
        }

        check_admin_referer(self::SAVE);

        $raw = isset($_POST['rule']) && is_array($_POST['rule']) ? wp_unslash($_POST['rule']) : []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitised below.
        $id = absint($raw['id'] ?? 0);

        if ($id > 0 && $this->rules->get($id) === null) {
            Flash::add('error', __('This rule no longer exists.', 'fluko-gpsr-for-woocommerce'));
            wp_safe_redirect($this->url());
            exit;
        }

        $rawConditions = is_array($raw['conditions'] ?? null) ? $raw['conditions'] : [];
        $conditions = [];

        foreach (ConditionType::cases() as $type) {
            $value = $rawConditions[$type->value] ?? [];
            $values = $type->holdsTerms()
                ? array_map('absint', is_array($value) ? $value : [])
                : array_map('sanitize_text_field', explode(',', is_string($value) ? $value : ''));
            $conditions[] = new Condition($type, array_values($values));
        }

        $values = is_array($raw['values'] ?? null) ? $raw['values'] : [];
        $rule = new Rule(
            $id,
            sanitize_text_field((string) ($raw['name'] ?? '')),
            ! empty($raw['enabled']),
            $conditions,
            [
                Field::Manufacturer->value => absint($values[Field::Manufacturer->value] ?? 0),
                Field::ResponsiblePerson->value => absint($values[Field::ResponsiblePerson->value] ?? 0),
                Field::Importer->value => absint($values[Field::Importer->value] ?? 0),
                Field::Warnings->value => FieldInput::warnings($values[Field::Warnings->value] ?? ''),
                Field::NoWarnings->value => FieldInput::flag($values[Field::NoWarnings->value] ?? ''),
                Field::Pictograms->value => FieldInput::pictograms($values[Field::Pictograms->value] ?? []),
                Field::Excluded->value => FieldInput::flag($values[Field::Excluded->value] ?? ''),
                Field::GuaranteeYears->value => FieldInput::text($values[Field::GuaranteeYears->value] ?? ''),
                Field::SoftwareUpdates->value => FieldInput::text($values[Field::SoftwareUpdates->value] ?? ''),
                Field::RepairInfo->value => FieldInput::warnings($values[Field::RepairInfo->value] ?? ''),
                Field::Battery->value => FieldInput::text($values[Field::Battery->value] ?? ''),
            ],
        );
        $rule = $this->rules->save($rule);

        if ($rule->conditions === []) {
            Flash::add('warning', __('Rule saved, but it has no conditions yet and applies to no product. Use the store defaults for values every product shares.', 'fluko-gpsr-for-woocommerce'));
        } else {
            Flash::add('success', __('Rule saved. Products are being checked again in the background.', 'fluko-gpsr-for-woocommerce'));
        }

        wp_safe_redirect($this->url(['edit' => $rule->id]));
        exit;
    }

    public function delete(): void
    {
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;

        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-gpsr-for-woocommerce'), 403);
        }

        check_admin_referer(self::DELETE . '_' . $id);
        $this->rules->delete($id);
        Flash::add('success', __('Rule deleted.', 'fluko-gpsr-for-woocommerce'));
        wp_safe_redirect($this->url());
        exit;
    }

    public function move(): void
    {
        $id = isset($_POST['id']) ? absint($_POST['id']) : 0;
        $step = isset($_POST['step']) ? (int) $_POST['step'] : 0;

        if (! current_user_can($this->info->capability)) {
            wp_die(esc_html__('You are not allowed to do this.', 'fluko-gpsr-for-woocommerce'), 403);
        }

        check_admin_referer(self::MOVE . '_' . $id);
        $this->rules->move($id, $step);
        wp_safe_redirect($this->url());
        exit;
    }
}
