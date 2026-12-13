<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

interface PartyDirectory
{
    public function find(int $id): ?Party;
}
