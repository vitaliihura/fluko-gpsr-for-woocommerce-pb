<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * The economic operators Article 19 of Regulation (EU) 2023/988 names on a
 * product offer. The importer is not required there but is the usual
 * responsible person of a shop that imports goods itself.
 */
enum PartyRole: string
{
    case Manufacturer = 'manufacturer';
    case ResponsiblePerson = 'responsible_person';
    case Importer = 'importer';
}
