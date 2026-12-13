<?php

/**
 * Product safety recall notice, in the structure of the template in the
 * Annex to Implementing Regulation (EU) 2024/1435.
 *
 * Override by copying to yourtheme/fluko-gpsr-for-woocommerce/recall-notice.php.
 * Keep every part: Article 36 of Regulation (EU) 2023/988 requires them.
 * Email clients ignore stylesheets, so the email version carries inline
 * styles. On the product page the notice is wide: block themes put it at
 * the top of the template, next to the wide product layout.
 *
 * @var array<string, mixed> $notice  Data from Fluko\Gpsr\Frontend\RecallNotice::data().
 * @var string               $context page, product or email.
 * @var string               $intro   Text above the notice in the email.
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

$fluko_gpsr_mail = $context === 'email';
$fluko_gpsr_style = static fn(string $css): string => $fluko_gpsr_mail ? ' style="' . esc_attr($css) . '"' : '';
?>
<article class="fluko-gpsr-recall fluko-gpsr-recall--<?php echo esc_attr($context); ?><?php echo $context === 'product' ? ' alignwide' : ''; ?>" id="fluko-gpsr-recall-<?php echo esc_attr((string) $notice['id']); ?>"<?php echo $fluko_gpsr_style('border: 3px solid #c8102e; margin: 0 0 24px; font-family: Arial, Helvetica, sans-serif; color: #1d1d1b;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the closure.?>>
    <?php if ($intro !== '') : ?>
        <p class="fluko-gpsr-recall__intro"<?php echo $fluko_gpsr_style('margin: 0; padding: 16px 20px; background: #fff7f7;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php echo esc_html($intro); ?></p>
    <?php endif; ?>
    <header class="fluko-gpsr-recall__head"<?php echo $fluko_gpsr_style('padding: 16px 20px; background: #c8102e; color: #ffffff;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>>
        <p class="fluko-gpsr-recall__headline"<?php echo $fluko_gpsr_style('margin: 0; font-size: 22px; font-weight: bold; letter-spacing: 0.04em; text-transform: uppercase;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php echo esc_html($notice['headline']); ?></p>
        <?php if ($notice['date'] !== '') : ?>
            <p class="fluko-gpsr-recall__date"<?php echo $fluko_gpsr_style('margin: 4px 0 0; font-size: 14px;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php echo esc_html($notice['date']); ?></p>
        <?php endif; ?>
    </header>
    <div class="fluko-gpsr-recall__body"<?php echo $fluko_gpsr_style('padding: 16px 20px;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>>
        <p class="fluko-gpsr-recall__lead"<?php echo $fluko_gpsr_style('margin: 0 0 12px; font-size: 18px; font-weight: bold;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php echo esc_html($notice['lead']); ?></p>
        <?php if ($notice['image'] !== '') : ?>
            <img class="fluko-gpsr-recall__image" src="<?php echo esc_url($notice['image']); ?>" alt="<?php echo esc_attr(implode(', ', $notice['products'])); ?>" width="160"<?php echo $fluko_gpsr_style('display: block; max-width: 160px; height: auto; margin: 0 0 12px;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>>
        <?php endif; ?>
        <dl class="fluko-gpsr-recall__facts"<?php echo $fluko_gpsr_style('margin: 0 0 16px;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>>
            <?php
            $fluko_gpsr_facts = [
                __('Product', 'fluko-gpsr-for-woocommerce') => implode(', ', $notice['products']),
                __('Brand', 'fluko-gpsr-for-woocommerce') => implode(', ', $notice['brands']),
                __('Batch or serial numbers', 'fluko-gpsr-for-woocommerce') => $notice['batches'] !== [] ? implode(', ', $notice['batches']) : __('All batches', 'fluko-gpsr-for-woocommerce'),
                __('Where to find the number', 'fluko-gpsr-for-woocommerce') => $notice['id_location'],
                __('Sold', 'fluko-gpsr-for-woocommerce') => $notice['sold'],
            ];

foreach ($fluko_gpsr_facts as $fluko_gpsr_label => $fluko_gpsr_value) :
    if ($fluko_gpsr_value === '') {
        continue;
    }
    ?>
                <dt<?php echo $fluko_gpsr_style('margin: 8px 0 0; font-weight: bold;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php echo esc_html($fluko_gpsr_label); ?></dt>
                <dd<?php echo $fluko_gpsr_style('margin: 0;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php echo esc_html($fluko_gpsr_value); ?></dd>
            <?php endforeach; ?>
        </dl>

        <h3 class="fluko-gpsr-recall__title"<?php echo $fluko_gpsr_style('margin: 16px 0 6px; font-size: 16px; text-transform: uppercase;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php esc_html_e('Why is this product dangerous?', 'fluko-gpsr-for-woocommerce'); ?></h3>
        <p<?php echo $fluko_gpsr_style('margin: 0;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php echo nl2br(esc_html($notice['hazard'])); ?></p>

        <h3 class="fluko-gpsr-recall__title"<?php echo $fluko_gpsr_style('margin: 16px 0 6px; font-size: 16px; text-transform: uppercase;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php esc_html_e('What to do', 'fluko-gpsr-for-woocommerce'); ?></h3>
        <p class="fluko-gpsr-recall__stop"<?php echo $fluko_gpsr_style('margin: 0;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><strong><?php echo esc_html($notice['stop']); ?></strong></p>
        <p<?php echo $fluko_gpsr_style('margin: 6px 0 0;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php echo nl2br(esc_html($notice['action'])); ?></p>

        <h3 class="fluko-gpsr-recall__title"<?php echo $fluko_gpsr_style('margin: 16px 0 6px; font-size: 16px; text-transform: uppercase;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php esc_html_e('Remedies for consumers', 'fluko-gpsr-for-woocommerce'); ?></h3>
        <?php if ($notice['remedies'] !== []) : ?>
            <ul<?php echo $fluko_gpsr_style('margin: 0; padding-left: 20px;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>>
                <?php foreach ($notice['remedies'] as $fluko_gpsr_remedy) : ?>
                    <li><?php echo esc_html($fluko_gpsr_remedy); ?></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if ($notice['remedy_note'] !== '') : ?>
            <p<?php echo $fluko_gpsr_style('margin: 6px 0 0;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php echo nl2br(esc_html($notice['remedy_note'])); ?></p>
        <?php endif; ?>
        <p<?php echo $fluko_gpsr_style('margin: 6px 0 0;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php echo esc_html($notice['free']); ?></p>

        <h3 class="fluko-gpsr-recall__title"<?php echo $fluko_gpsr_style('margin: 16px 0 6px; font-size: 16px; text-transform: uppercase;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php esc_html_e('Contact', 'fluko-gpsr-for-woocommerce'); ?></h3>
        <p<?php echo $fluko_gpsr_style('margin: 0;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>>
            <?php if ($notice['contact_url'] !== '') : ?>
                <a href="<?php echo esc_url($notice['contact_url'], ['http', 'https', 'mailto', 'tel']); ?>"><?php echo esc_html($notice['contact']); ?></a>
            <?php else : ?>
                <?php echo esc_html($notice['contact']); ?>
            <?php endif; ?>
        </p>
        <?php if ($notice['ordered']) : ?>
            <p<?php echo $fluko_gpsr_style('margin: 12px 0 0; font-size: 14px;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php esc_html_e('This recall follows a decision of the market surveillance authority.', 'fluko-gpsr-for-woocommerce'); ?></p>
        <?php endif; ?>
    </div>
    <footer class="fluko-gpsr-recall__share"<?php echo $fluko_gpsr_style('padding: 12px 20px; background: #f3f3f3; font-weight: bold;'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped?>><?php echo esc_html($notice['share']); ?></footer>
</article>
