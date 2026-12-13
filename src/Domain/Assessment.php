<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

final class Assessment
{
    /**
     * @param list<Gap> $gaps
     */
    private function __construct(
        public readonly Status $status,
        public readonly array $gaps,
    ) {}

    public static function excluded(): self
    {
        return new self(Status::Excluded, []);
    }

    /**
     * @param list<Gap> $gaps
     */
    public static function of(array $gaps): self
    {
        $unique = [];

        foreach (Gap::cases() as $gap) {
            if (in_array($gap, $gaps, true)) {
                $unique[] = $gap;
            }
        }

        return new self($unique === [] ? Status::Complete : Status::Incomplete, $unique);
    }

    /**
     * A variable product is only as complete as its weakest variation.
     * Excluded variations do not count; a product whose parts are all
     * excluded is excluded itself.
     *
     * @param list<self> $parts
     */
    public static function combine(array $parts): self
    {
        $counted = array_values(array_filter($parts, static fn(self $part) => $part->status !== Status::Excluded));

        if ($parts !== [] && $counted === []) {
            return self::excluded();
        }

        $gaps = [];

        foreach ($counted as $part) {
            array_push($gaps, ...$part->gaps);
        }

        return self::of($gaps);
    }

    /**
     * @return list<string>
     */
    public function gapCodes(): array
    {
        return array_map(static fn(Gap $gap) => $gap->value, $this->gaps);
    }
}
