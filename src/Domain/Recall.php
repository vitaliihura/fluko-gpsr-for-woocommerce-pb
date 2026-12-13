<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Domain;

defined('ABSPATH') || exit;

/**
 * A product safety recall: which products and batches, what the notice of
 * Article 36 of Regulation 2023/988 says, and how far the mailing got.
 */
final class Recall
{
    public const DRAFT = 'draft';
    public const ACTIVE = 'active';
    public const CLOSED = 'closed';

    /** Remedies of Article 37: the buyer picks one. */
    public const REMEDIES = ['repair', 'replacement', 'refund'];

    /**
     * @param list<int>    $products   Product or variation IDs; a product covers its variations.
     * @param list<string> $batches    Batch or serial numbers; empty means every batch.
     * @param list<string> $remedies   Values of REMEDIES.
     * @param array{sent: int, failed: int, started: string, finished: string, cursor: int} $mailing Cursor: the last order ID handled.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $company,
        public readonly array $products,
        public readonly array $batches,
        public readonly string $soldFrom,
        public readonly string $soldTo,
        public readonly string $idLocation,
        public readonly string $hazard,
        public readonly string $action,
        public readonly array $remedies,
        public readonly string $remedyNote,
        public readonly string $contact,
        public readonly bool $ordered,
        public readonly bool $stopSales,
        public readonly string $status,
        public readonly string $date,
        public readonly array $mailing = ['sent' => 0, 'failed' => 0, 'started' => '', 'finished' => '', 'cursor' => 0],
    ) {}

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    /**
     * A product is covered when it or its parent is named.
     */
    public function covers(int $productId, int $parentId = 0): bool
    {
        return in_array($productId, $this->products, true) || ($parentId > 0 && in_array($parentId, $this->products, true));
    }

    /**
     * Whether a sold unit with this batch is affected. Unknown batches
     * count: the shop cannot rule them out.
     */
    public function coversBatch(string $batch): bool
    {
        if ($this->batches === [] || trim($batch) === '') {
            return true;
        }

        foreach ($this->batches as $recalled) {
            if (strcasecmp(trim($batch), $recalled) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * What is missing before the notice can go out. Article 37 wants at
     * least two remedies unless the others are impossible, which the shop
     * then explains.
     *
     * @return list<string> Field keys.
     */
    public function missing(): array
    {
        $missing = [];

        foreach (['title' => $this->title, 'company' => $this->company, 'hazard' => $this->hazard, 'action' => $this->action, 'contact' => $this->contact] as $key => $value) {
            if (trim($value) === '') {
                $missing[] = $key;
            }
        }

        if ($this->products === []) {
            $missing[] = 'products';
        }

        if ($this->remedies === [] || (count($this->remedies) === 1 && trim($this->remedyNote) === '')) {
            $missing[] = 'remedies';
        }

        return $missing;
    }

    /**
     * @param array<string, mixed> $changes
     */
    public function with(array $changes): self
    {
        return self::fromArray($changes + $this->toArray());
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'company' => $this->company,
            'products' => $this->products,
            'batches' => $this->batches,
            'sold_from' => $this->soldFrom,
            'sold_to' => $this->soldTo,
            'id_location' => $this->idLocation,
            'hazard' => $this->hazard,
            'action' => $this->action,
            'remedies' => $this->remedies,
            'remedy_note' => $this->remedyNote,
            'contact' => $this->contact,
            'ordered' => $this->ordered,
            'stop_sales' => $this->stopSales,
            'status' => $this->status,
            'date' => $this->date,
            'mailing' => $this->mailing,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $text = static fn(string $key): string => is_scalar($data[$key] ?? null) ? trim((string) $data[$key]) : '';
        $date = static fn(string $key): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $text($key)) === 1 ? $text($key) : '';
        $list = static fn(string $key): array => is_array($data[$key] ?? null) ? $data[$key] : [];
        $mailing = $list('mailing');
        $status = $text('status');

        return new self(
            max(0, (int) ($data['id'] ?? 0)),
            $text('title'),
            $text('company'),
            array_values(array_unique(array_filter(array_map('intval', $list('products')), static fn(int $id): bool => $id > 0))),
            array_values(array_unique(array_filter(array_map(static fn($b): string => is_scalar($b) ? trim((string) $b) : '', $list('batches')), static fn(string $b): bool => $b !== ''))),
            $date('sold_from'),
            $date('sold_to'),
            $text('id_location'),
            $text('hazard'),
            $text('action'),
            array_values(array_intersect(self::REMEDIES, $list('remedies'))),
            $text('remedy_note'),
            $text('contact'),
            ! empty($data['ordered']),
            ! empty($data['stop_sales']),
            in_array($status, [self::DRAFT, self::ACTIVE, self::CLOSED], true) ? $status : self::DRAFT,
            $date('date'),
            [
                'sent' => (int) ($mailing['sent'] ?? 0),
                'failed' => (int) ($mailing['failed'] ?? 0),
                'started' => is_string($mailing['started'] ?? null) ? $mailing['started'] : '',
                'finished' => is_string($mailing['finished'] ?? null) ? $mailing['finished'] : '',
                'cursor' => max(0, (int) ($mailing['cursor'] ?? 0)),
            ],
        );
    }
}
