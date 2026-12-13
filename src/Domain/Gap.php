<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * A point of Article 19 the product offer does not cover yet.
 */
enum Gap: string
{
    case Manufacturer = 'manufacturer';
    case ManufacturerIncomplete = 'manufacturer_incomplete';
    case ResponsiblePerson = 'responsible_person';
    case ResponsiblePersonIncomplete = 'responsible_person_incomplete';
    case Image = 'image';
    case Model = 'model';
    case Identifier = 'identifier';
    case Warnings = 'warnings';
}
