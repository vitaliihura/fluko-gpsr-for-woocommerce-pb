<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Frontend;

use Fluko\Gpsr\Domain\Pictogram;
use Fluko\Gpsr\Kernel\PluginInfo;

defined('ABSPATH') || exit;

/**
 * Names and image files of the GHS hazard pictograms. The SVG files are the
 * public domain drawings of Annex V, kept in assets/images/ghs.
 */
final class Pictograms
{
    public function __construct(private readonly PluginInfo $info) {}

    public function url(Pictogram $pictogram): string
    {
        return $this->info->url() . 'assets/images/ghs/' . strtolower($pictogram->code()) . '.svg';
    }

    public static function label(Pictogram $pictogram): string
    {
        return match ($pictogram) {
            Pictogram::Explosive => __('Explosive', 'fluko-gpsr-for-woocommerce'),
            Pictogram::Flammable => __('Flammable', 'fluko-gpsr-for-woocommerce'),
            Pictogram::Oxidising => __('Oxidising', 'fluko-gpsr-for-woocommerce'),
            Pictogram::CompressedGas => __('Gas under pressure', 'fluko-gpsr-for-woocommerce'),
            Pictogram::Corrosive => __('Corrosive', 'fluko-gpsr-for-woocommerce'),
            Pictogram::AcuteToxicity => __('Acute toxicity', 'fluko-gpsr-for-woocommerce'),
            Pictogram::Harmful => __('Harmful or irritant', 'fluko-gpsr-for-woocommerce'),
            Pictogram::HealthHazard => __('Serious health hazard', 'fluko-gpsr-for-woocommerce'),
            Pictogram::Environment => __('Hazardous to the environment', 'fluko-gpsr-for-woocommerce'),
        };
    }

    /**
     * @param list<int> $numbers
     *
     * @return list<Pictogram>
     */
    public static function from(array $numbers): array
    {
        return array_values(array_filter(array_map(static fn(int $n): ?Pictogram => Pictogram::tryFrom($n), $numbers)));
    }
}
