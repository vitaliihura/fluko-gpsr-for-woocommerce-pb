<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * Walks the layers from the most specific to the most general and takes each
 * field from the first layer that sets it and may pass it on.
 */
final class Resolver
{
    /**
     * @param list<Layer> $layers Most specific first.
     */
    public function resolve(array $layers): Resolution
    {
        $sources = [];

        foreach (Field::cases() as $field) {
            foreach ($layers as $layer) {
                if ($layer->has($field) && $field->inheritsFrom($layer->level)) {
                    $sources[$field->value] = $layer;
                    break;
                }
            }
        }

        return new Resolution($sources);
    }
}
