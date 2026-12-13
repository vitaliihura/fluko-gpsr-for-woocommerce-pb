<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Admin;

use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\PartyRole;
use Fluko\Gpsr\Domain\Resolution;
use Fluko\Gpsr\Infrastructure\Directory\PartyRepository;

defined('ABSPATH') || exit;

/**
 * Options of the directory selects on products, variations, terms and the
 * store defaults, with the inherited value in the empty option.
 */
final class Choices
{
    /** @var array<string, list<\Fluko\Gpsr\Domain\Party>> */
    private array $byRole = [];

    public function __construct(private readonly PartyRepository $parties) {}

    public static function roleOf(Field $field): PartyRole
    {
        return match ($field) {
            Field::ResponsiblePerson => PartyRole::ResponsiblePerson,
            Field::Importer => PartyRole::Importer,
            default => PartyRole::Manufacturer,
        };
    }

    /**
     * @param int $seller  Offer only the seller's own and shared contacts.
     * @param int $current The value stored now, kept in the list.
     *
     * @return array<int|string, string> Value => label, the empty value first. Numeric keys turn into integers.
     */
    public function parties(Field $field, ?Resolution $inherited = null, int $seller = 0, int $current = 0): array
    {
        $role = self::roleOf($field);
        $options = ['' => $this->inheritLabel($field, $inherited)];
        $list = $seller > 0 ? $this->parties->forSeller($seller, $role) : ($this->byRole[$role->value] ??= $this->parties->all($role));

        foreach ($list as $party) {
            $options[(string) $party->id] = Labels::party($party);
        }

        // A seller keeps a contact the shop picked for the product, even one
        // it cannot pick itself.
        $kept = $current > 0 && ! array_key_exists($current, $options) ? $this->parties->find($current) : null;

        if ($kept !== null) {
            $options[(string) $kept->id] = Labels::party($kept);
        }

        return $options;
    }

    /**
     * The empty choice of a yes or no select: the inherited value and its
     * source, or the default.
     */
    public static function flagInherit(Field $field, ?Resolution $inherited, string $whenFalse, string $whenTrue): string
    {
        $source = $inherited?->source($field);

        if ($source === null) {
            return __('Default', 'fluko-gpsr-for-woocommerce') . ': ' . $whenFalse;
        }

        /* translators: 1: inherited value, 2: where it comes from. */
        return sprintf(__('Inherited: %1$s, from %2$s', 'fluko-gpsr-for-woocommerce'), $inherited->flag($field) ? $whenTrue : $whenFalse, Labels::source($source));
    }

    /**
     * Options for yes or no values that can also inherit.
     *
     * @return array<string, string>
     */
    public static function flag(string $inherit, string $yes, string $no): array
    {
        return ['' => $inherit, 'yes' => $yes, 'no' => $no];
    }

    /**
     * Choices of a select whose empty value inherits: "Inherited: X, from
     * brand Acme" when a lower level sets it, otherwise $notSet.
     *
     * @param array<string, string> $options Value => label.
     *
     * @return array<string, string>
     */
    public static function inheriting(Field $field, ?Resolution $inherited, array $options, string $notSet): array
    {
        $value = $inherited?->get($field);
        $first = $notSet;

        if (is_string($value) && isset($options[$value])) {
            /* translators: 1: inherited value, 2: where it comes from. */
            $first = sprintf(__('Inherited: %1$s, from %2$s', 'fluko-gpsr-for-woocommerce'), $options[$value], Labels::source($inherited->source($field)));
        }

        return ['' => $first] + $options;
    }

    /**
     * @return array<string, string>
     */
    public static function repairClasses(): array
    {
        $options = [];

        foreach (['A', 'B', 'C', 'D', 'E'] as $class) {
            /* translators: %s: repairability class letter, A to E. */
            $options[$class] = sprintf(__('Class %s', 'fluko-gpsr-for-woocommerce'), $class);
        }

        return $options;
    }

    public function inheritLabel(Field $field, ?Resolution $inherited): string
    {
        if ($inherited === null) {
            return __('Not set', 'fluko-gpsr-for-woocommerce');
        }

        $party = $this->parties->find($inherited->partyId($field));

        if ($party === null) {
            return __('Not set', 'fluko-gpsr-for-woocommerce');
        }

        /* translators: 1: contact name, 2: where it comes from, for example "brand Acme". */
        return sprintf(__('Inherited: %1$s, from %2$s', 'fluko-gpsr-for-woocommerce'), $party->name, Labels::source($inherited->source($field)));
    }

    public static function inheritedText(Field $field, ?Resolution $inherited): string
    {
        if ($inherited === null || $inherited->text($field) === '') {
            return '';
        }

        /* translators: 1: where it comes from, 2: the inherited text. */
        return sprintf(__('Inherited from %1$s: %2$s', 'fluko-gpsr-for-woocommerce'), Labels::source($inherited->source($field)), $inherited->text($field));
    }
}
