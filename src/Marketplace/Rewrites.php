<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Marketplace;

use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * The dashboard pages of the plugin are rewrite endpoints of Dokan, WCFM
 * and WC Vendors. A marketplace can be switched on long after this plugin,
 * so the rules are flushed once whenever the set of active marketplaces
 * changes, after the marketplaces register their own rules.
 */
final class Rewrites implements Module
{
    private const OPTION = 'fluko_gpsr_marketplace_rules';

    public function __construct(private readonly Hooks $hooks) {}

    public function register(): void
    {
        $this->hooks->action('init', [$this, 'maybeFlush'], 999, 0);
    }

    public function maybeFlush(): void
    {
        $active = implode(',', array_keys(array_filter([
            'dokan' => Dokan::active(),
            'wcfm' => Wcfm::active(),
            'wcvendors' => WcVendors::active(),
        ])));

        if (get_option(self::OPTION, '') === $active) {
            return;
        }

        update_option(self::OPTION, $active, true);

        if ($active !== '') {
            flush_rewrite_rules(false);
        }
    }
}
