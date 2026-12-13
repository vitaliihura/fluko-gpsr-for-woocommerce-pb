<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * Checks a resolved product against Article 19 of Regulation (EU) 2023/988:
 * (a) manufacturer with postal and electronic address, (b) an EU responsible
 * person when the manufacturer is outside the EEA, (c) a picture, the type
 * and another identifier, (d) warnings or safety information.
 *
 * The check helps a shop find missing data. It is not legal advice and does
 * not judge whether the texts themselves are adequate.
 */
final class Completeness
{
    public function __construct(private readonly PartyDirectory $directory) {}

    public function assess(Resolution $resolution, ProductFacts $facts): Assessment
    {
        if ($resolution->flag(Field::Excluded)) {
            return Assessment::excluded();
        }

        $gaps = [];
        $manufacturer = $this->party($resolution, Field::Manufacturer);

        if ($manufacturer === null) {
            $gaps[] = Gap::Manufacturer;
        } elseif (! $manufacturer->isComplete()) {
            $gaps[] = Gap::ManufacturerIncomplete;
        }

        // An unknown manufacturer country also asks for a responsible
        // person: without it nothing shows that one is not needed. An
        // importer is the first responsible person in the cascade of
        // Article 4(2) of Regulation (EU) 2019/1020, so it covers point (b).
        if ($manufacturer === null || ! $manufacturer->isInEea()) {
            $responsible = $this->party($resolution, Field::ResponsiblePerson)
                ?? $this->party($resolution, Field::Importer);

            if ($responsible === null) {
                $gaps[] = Gap::ResponsiblePerson;
            } elseif (! $responsible->isComplete()) {
                $gaps[] = Gap::ResponsiblePersonIncomplete;
            }
        }

        if (! $facts->hasImage) {
            $gaps[] = Gap::Image;
        }

        if ($resolution->text(Field::Model) === '' && $facts->type === '') {
            $gaps[] = Gap::Model;
        }

        $mpn = $resolution->text(Field::Mpn) !== '' ? $resolution->text(Field::Mpn) : $facts->mpn;

        if ($facts->gtin === '' && $mpn === '' && $facts->sku === '') {
            $gaps[] = Gap::Identifier;
        }

        if ($resolution->text(Field::Warnings) === '' && ! $resolution->flag(Field::NoWarnings)) {
            $gaps[] = Gap::Warnings;
        }

        return Assessment::of($gaps);
    }

    private function party(Resolution $resolution, Field $field): ?Party
    {
        $id = $resolution->partyId($field);

        return $id > 0 ? $this->directory->find($id) : null;
    }
}
