<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * A directory record: a manufacturer, an EU responsible person or an
 * importer. One record serves any number of products.
 *
 * Fields are kept separate rather than as one address text, so the
 * storefront, feeds and checks can use each of them. The phone is optional
 * today and prepared for the European Product Act proposal, which adds it to
 * Article 19.
 */
final class Party
{
    public function __construct(
        public readonly int $id,
        public readonly PartyRole $role,
        public readonly string $name,
        public readonly string $tradeName = '',
        public readonly string $address1 = '',
        public readonly string $address2 = '',
        public readonly string $postcode = '',
        public readonly string $city = '',
        public readonly string $state = '',
        public readonly string $country = '',
        public readonly string $email = '',
        public readonly string $contactUrl = '',
        public readonly string $phone = '',
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $role = PartyRole::tryFrom((string) ($data['role'] ?? ''));

        if ($role === null) {
            throw new DomainException('Unknown party role.');
        }

        $text = static fn(string $key): string => trim((string) ($data[$key] ?? ''));

        return new self(
            id: (int) ($data['id'] ?? 0),
            role: $role,
            name: $text('name'),
            tradeName: $text('trade_name'),
            address1: $text('address_1'),
            address2: $text('address_2'),
            postcode: $text('postcode'),
            city: $text('city'),
            state: $text('state'),
            country: strtoupper($text('country')),
            email: $text('email'),
            contactUrl: $text('contact_url'),
            phone: $text('phone'),
        );
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'role' => $this->role->value,
            'name' => $this->name,
            'trade_name' => $this->tradeName,
            'address_1' => $this->address1,
            'address_2' => $this->address2,
            'postcode' => $this->postcode,
            'city' => $this->city,
            'state' => $this->state,
            'country' => $this->country,
            'email' => $this->email,
            'contact_url' => $this->contactUrl,
            'phone' => $this->phone,
        ];
    }

    public function withId(int $id): self
    {
        return self::fromArray(['id' => $id] + $this->toArray());
    }

    public function isInEea(): bool
    {
        return $this->country !== '' && Countries::isEea($this->country);
    }

    /**
     * @return list<PartyIssue>
     */
    public function issues(): array
    {
        $issues = [];

        if ($this->name === '') {
            $issues[] = PartyIssue::NameMissing;
        }

        if ($this->address1 === '' || $this->city === '') {
            $issues[] = PartyIssue::AddressMissing;
        }

        if (preg_match('/^[A-Z]{2}$/', $this->country) !== 1) {
            $issues[] = PartyIssue::CountryMissing;
        } elseif ($this->role !== PartyRole::Manufacturer && ! $this->isInEea()) {
            // A responsible person and an importer are by definition
            // established in the Union.
            $issues[] = PartyIssue::OutsideEea;
        }

        $emailValid = $this->email !== '' && filter_var($this->email, FILTER_VALIDATE_EMAIL) !== false;
        $urlValid = $this->contactUrl !== '' && self::isWebUrl($this->contactUrl);

        if ($this->email !== '' && ! $emailValid) {
            $issues[] = PartyIssue::EmailInvalid;
        }

        if ($this->contactUrl !== '' && ! $urlValid) {
            $issues[] = PartyIssue::ContactUrlInvalid;
        }

        // The Commission guidelines accept an email address or a contact
        // form as the electronic address; a phone or a plain website does
        // not count.
        if (! $emailValid && ! $urlValid) {
            $issues[] = PartyIssue::ElectronicAddressMissing;
        }

        return $issues;
    }

    public function isComplete(): bool
    {
        return $this->issues() === [];
    }

    private static function isWebUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        // A contact form is a web page; mailto and other schemes are not.
        return preg_match('#^https?://#i', $url) === 1;
    }
}
