<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Domain\Pictogram;
use Fluko\Gpsr\Frontend\Pictograms;

defined('ABSPATH') || exit;

/**
 * Hazard pictograms as a grid of tiles with a checkbox each, on product,
 * variation and term screens and in rules. The symbol is the thing people
 * recognise, so it leads and the code and name sit under it.
 */
final class PictogramPicker
{
    public function __construct(private readonly Pictograms $pictograms) {}

    /**
     * @param list<int> $selected  Pictogram numbers.
     * @param bool      $kit       Render with the classes of the Fluko kit.
     * @param list<int> $inherited Pictograms that apply while nothing is ticked.
     * @param bool      $boxed     Keep each checkbox in its own element: the WCFM
     *                             dashboard unwraps checkboxes from labels and spans.
     */
    public function render(string $name, array $selected, string $idPrefix, bool $kit = false, array $inherited = [], bool $boxed = false): void
    {
        // On the Fluko page the tiles take the look of the kit, on core
        // screens the look of WordPress.
        $group = 'fluko-gpsr-pictograms' . ($kit ? ' fluko-tiles' : '');
        ?>
        <span class="<?php echo esc_attr($group); ?>">
            <?php foreach (Pictogram::cases() as $pictogram) : ?>
                <?php
                $id = $idPrefix . '-' . $pictogram->value;
                $item = 'fluko-gpsr-pictograms__item' . ($kit ? ' fluko-tile' : '');

                if (in_array($pictogram->value, $inherited, true)) {
                    $item .= ' is-inherited' . ($kit ? ' fluko-tile--inherited' : '');
                }
                ?>
                <label class="<?php echo esc_attr($item); ?>" for="<?php echo esc_attr($id); ?>">
                    <?php if ($boxed) : ?><i class="fluko-gpsr-pictograms__box"><?php endif; ?><input type="checkbox" class="<?php echo esc_attr('fluko-gpsr-pictograms__input' . ($kit ? ' fluko-check__input fluko-tile__input' : '')); ?>" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($name); ?>[]" value="<?php echo esc_attr((string) $pictogram->value); ?>" <?php checked(in_array($pictogram->value, $selected, true)); ?>><?php if ($boxed) : ?></i><?php endif; ?>
                    <img class="<?php echo esc_attr('fluko-gpsr-pictograms__image' . ($kit ? ' fluko-tile__media' : '')); ?>" src="<?php echo esc_url($this->pictograms->url($pictogram)); ?>" width="48" height="48" alt="">
                    <span class="<?php echo esc_attr('fluko-gpsr-pictograms__code' . ($kit ? ' fluko-tile__title' : '')); ?>"><?php echo esc_html($pictogram->code()); ?></span>
                    <span class="<?php echo esc_attr('fluko-gpsr-pictograms__label' . ($kit ? ' fluko-tile__text' : '')); ?>"><?php echo esc_html(Pictograms::label($pictogram)); ?></span>
                    <?php if (in_array($pictogram->value, $inherited, true)) : ?>
                        <span class="<?php echo esc_attr('fluko-gpsr-pictograms__note' . ($kit ? ' fluko-tile__note' : '')); ?>"><?php esc_html_e('Inherited', 'fluko-gpsr-for-woocommerce'); ?></span>
                    <?php endif; ?>
                </label>
            <?php endforeach; ?>
        </span>
        <?php
    }

    /**
     * Pictogram numbers out of a stored field value.
     *
     * @return list<int>
     */
    public static function numbers(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, 'is_int')) : [];
    }

    /**
     * Inherited pictograms in words, for the hint under the checkboxes.
     *
     * @param list<int> $numbers
     */
    public static function summary(array $numbers): string
    {
        return implode(', ', array_map(static fn(Pictogram $p): string => $p->code() . ' ' . Pictograms::label($p), Pictograms::from($numbers)));
    }
}
