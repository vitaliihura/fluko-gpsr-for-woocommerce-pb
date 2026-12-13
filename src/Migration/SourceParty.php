<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Migration;

use Fluko\Gpsr\Domain\Party;
use Fluko\Gpsr\Domain\PartyRole;
use Fluko\Gpsr\Infrastructure\Directory\PartyRepository;

defined('ABSPATH') || exit;

/**
 * A contact as another plugin keeps it, before it is in the directory.
 */
final class SourceParty
{
    /**
     * @param array<string, string> $data Party fields without role and ID.
     * @param bool                  $fromText The fields were split out of free text and need a look.
     */
    public function __construct(
        public readonly PartyRole $role,
        public readonly array $data,
        public readonly bool $fromText = false,
    ) {}

    /**
     * Contacts with the same role and name are one directory record.
     */
    public function key(): string
    {
        return $this->role->value . '|' . PartyRepository::comparable($this->name());
    }

    public function name(): string
    {
        return trim((string) ($this->data['name'] ?? ''));
    }

    public function party(): Party
    {
        return Party::fromArray(['role' => $this->role->value] + $this->data);
    }
}
