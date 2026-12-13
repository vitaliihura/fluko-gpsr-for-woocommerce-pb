<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

enum PartyIssue: string
{
    case NameMissing = 'name_missing';
    case AddressMissing = 'address_missing';
    case CountryMissing = 'country_missing';
    case OutsideEea = 'outside_eea';
    case EmailInvalid = 'email_invalid';
    case ContactUrlInvalid = 'contact_url_invalid';
    case ElectronicAddressMissing = 'electronic_address_missing';
}
