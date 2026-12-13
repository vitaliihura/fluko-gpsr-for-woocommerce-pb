<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

enum Status: string
{
    case Complete = 'complete';
    case Incomplete = 'incomplete';
    // Outside the regulation, for example food or medicines under
    // Article 2(2), or sold to businesses only.
    case Excluded = 'excluded';
}
