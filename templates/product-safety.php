<?php

/**
 * Product safety information under Article 19 of Regulation (EU) 2023/988.
 *
 * Override by copying to yourtheme/fluko-gpsr-for-woocommerce/product-safety.php.
 * Keep the outer element with data-fluko-gpsr and data-product: the script
 * that swaps the data when a customer picks a variation looks for them.
 *
 * @var array<string, mixed> $sheet     Data from Fluko\Gpsr\Frontend\SafetySheet.
 * @var string               $title     Heading text, empty for none.
 * @var string               $style     theme, brand or none.
 * @var bool                 $nosnippet Whether search engines skip the block.
 * @var int                  $product   Product ID the block belongs to.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$fluko_gpsr_heading = 'fluko-gpsr-title-' . $product;
?>
<section class="fluko-gpsr" data-fluko-gpsr data-fluko-style="<?php echo esc_attr($style); ?>" data-product="<?php echo esc_attr((string) $product); ?>"<?php echo $title !== '' ? ' aria-labelledby="' . esc_attr($fluko_gpsr_heading) . '"' : ''; ?><?php echo $nosnippet ? ' data-nosnippet' : ''; ?>>
    <?php if ($title !== '') : ?>
        <h2 class="fluko-gpsr__title" id="<?php echo esc_attr($fluko_gpsr_heading); ?>"><?php echo esc_html($title); ?></h2>
    <?php endif; ?>

    <?php if ($sheet['parties'] !== []) : ?>
        <div class="fluko-gpsr__parties">
            <?php foreach ($sheet['parties'] as $fluko_gpsr_party) : ?>
                <div class="fluko-gpsr__party">
                    <h3 class="fluko-gpsr__label"><?php echo esc_html($fluko_gpsr_party['label']); ?></h3>
                    <address class="fluko-gpsr__address">
                        <span class="fluko-gpsr__name"><?php echo esc_html($fluko_gpsr_party['name']); ?></span>
                        <?php if ($fluko_gpsr_party['trade_name'] !== '') : ?>
                            <span><?php echo esc_html($fluko_gpsr_party['trade_name']); ?></span>
                        <?php endif; ?>
                        <?php foreach ($fluko_gpsr_party['address'] as $fluko_gpsr_line) : ?>
                            <span><?php echo esc_html($fluko_gpsr_line); ?></span>
                        <?php endforeach; ?>
                        <?php if ($fluko_gpsr_party['email'] !== '') : ?>
                            <a href="<?php echo esc_url('mailto:' . antispambot($fluko_gpsr_party['email'])); ?>"><?php echo esc_html(antispambot($fluko_gpsr_party['email'])); ?></a>
                        <?php endif; ?>
                        <?php if ($fluko_gpsr_party['contact_url'] !== '') : ?>
                            <a href="<?php echo esc_url($fluko_gpsr_party['contact_url']); ?>" rel="noopener"><?php esc_html_e('Contact form', 'fluko-gpsr-for-woocommerce'); ?></a>
                        <?php endif; ?>
                        <?php if ($fluko_gpsr_party['phone'] !== '') : ?>
                            <span><?php echo esc_html($fluko_gpsr_party['phone']); ?></span>
                        <?php endif; ?>
                    </address>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($sheet['identifiers'] !== []) : ?>
        <dl class="fluko-gpsr__ids">
            <?php foreach ($sheet['identifiers'] as $fluko_gpsr_id) : ?>
                <div class="fluko-gpsr__id">
                    <dt><?php echo esc_html($fluko_gpsr_id['label']); ?></dt>
                    <dd><?php echo esc_html($fluko_gpsr_id['value']); ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    <?php endif; ?>

    <?php if ($sheet['warnings'] !== '' || $sheet['pictograms'] !== []) : ?>
        <div class="fluko-gpsr__warnings">
            <h3 class="fluko-gpsr__label"><?php esc_html_e('Warnings and safety information', 'fluko-gpsr-for-woocommerce'); ?></h3>
            <?php if ($sheet['pictograms'] !== []) : ?>
                <ul class="fluko-gpsr__pictograms">
                    <?php foreach ($sheet['pictograms'] as $fluko_gpsr_pictogram) : ?>
                        <li><img src="<?php echo esc_url($fluko_gpsr_pictogram['url']); ?>" width="64" height="64" alt="<?php echo esc_attr($fluko_gpsr_pictogram['code'] . ': ' . $fluko_gpsr_pictogram['label']); ?>" title="<?php echo esc_attr($fluko_gpsr_pictogram['label']); ?>" loading="lazy" decoding="async"></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if ($sheet['warnings'] !== '') : ?>
                <div class="fluko-gpsr__text"><?php echo wp_kses(wpautop($sheet['warnings']), Fluko\Gpsr\Frontend\SafetySheet::warningTags()); ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($sheet['documents'] !== []) : ?>
        <div class="fluko-gpsr__documents">
            <h3 class="fluko-gpsr__label"><?php esc_html_e('Safety documents', 'fluko-gpsr-for-woocommerce'); ?></h3>
            <ul>
                <?php foreach ($sheet['documents'] as $fluko_gpsr_document) : ?>
                    <li><a href="<?php echo esc_url($fluko_gpsr_document['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($fluko_gpsr_document['title']); ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php $fluko_gpsr_guarantee = $sheet['guarantee'] ?? null; ?>
    <?php if (is_array($fluko_gpsr_guarantee) && Fluko\Gpsr\Frontend\SafetySheet::hasGuarantee($fluko_gpsr_guarantee)) : ?>
        <div class="fluko-gpsr__guarantee">
            <h3 class="fluko-gpsr__label"><?php esc_html_e('Guarantee and repair', 'fluko-gpsr-for-woocommerce'); ?></h3>
            <?php if ($fluko_gpsr_guarantee['years'] !== '') : ?>
                <p class="fluko-gpsr__durability">
                    <strong class="fluko-gpsr__years"><?php echo esc_html($fluko_gpsr_guarantee['years_text']); ?></strong>
                    <span><?php esc_html_e('Producer guarantee of durability', 'fluko-gpsr-for-woocommerce'); ?><?php echo $fluko_gpsr_guarantee['producer'] !== '' ? ': ' . esc_html($fluko_gpsr_guarantee['producer']) : ''; ?><?php echo $fluko_gpsr_guarantee['model'] !== '' ? ', ' . esc_html($fluko_gpsr_guarantee['model']) : ''; ?></span>
                    <a href="<?php echo esc_url($fluko_gpsr_guarantee['url']); ?>" target="_blank" rel="noopener"><?php esc_html_e('What this guarantee covers', 'fluko-gpsr-for-woocommerce'); ?></a>
                </p>
            <?php endif; ?>
            <?php if ($fluko_gpsr_guarantee['software_updates'] !== '' || $fluko_gpsr_guarantee['repair_class'] !== '') : ?>
                <dl class="fluko-gpsr__ids">
                    <?php if ($fluko_gpsr_guarantee['software_updates'] !== '') : ?>
                        <div class="fluko-gpsr__id">
                            <dt><?php esc_html_e('Software updates', 'fluko-gpsr-for-woocommerce'); ?></dt>
                            <dd><?php echo esc_html($fluko_gpsr_guarantee['software_updates']); ?></dd>
                        </div>
                    <?php endif; ?>
                    <?php if ($fluko_gpsr_guarantee['repair_class'] !== '') : ?>
                        <div class="fluko-gpsr__id">
                            <dt><?php esc_html_e('Repairability class', 'fluko-gpsr-for-woocommerce'); ?></dt>
                            <dd><?php echo esc_html($fluko_gpsr_guarantee['repair_class']); ?></dd>
                        </div>
                    <?php endif; ?>
                </dl>
            <?php endif; ?>
            <?php if ($fluko_gpsr_guarantee['repair_info'] !== '') : ?>
                <div class="fluko-gpsr__text"><?php echo wp_kses(wpautop($fluko_gpsr_guarantee['repair_info']), Fluko\Gpsr\Frontend\SafetySheet::warningTags()); ?></div>
            <?php endif; ?>
            <?php if ($fluko_gpsr_guarantee['battery'] !== '') : ?>
                <div class="fluko-gpsr__battery"><strong><?php echo esc_html($fluko_gpsr_guarantee['battery_label']); ?>.</strong> <?php echo wp_kses($fluko_gpsr_guarantee['battery_text'], Fluko\Gpsr\Frontend\SafetySheet::warningTags()); ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if (is_array($fluko_gpsr_guarantee) && $fluko_gpsr_guarantee['notice_url'] !== '') : ?>
        <p class="fluko-gpsr__notice">
            <a href="<?php echo esc_url($fluko_gpsr_guarantee['notice_url']); ?>" target="_blank" rel="noopener"><?php esc_html_e('Your legal guarantee rights in the EU', 'fluko-gpsr-for-woocommerce'); ?></a>
        </p>
    <?php endif; ?>
</section>
