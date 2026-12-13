<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Migration;

use Fluko\Gpsr\Admin\FieldInput;
use Fluko\Gpsr\Domain\DomainException;
use Fluko\Gpsr\Domain\Field;
use Fluko\Gpsr\Domain\Level;
use Fluko\Gpsr\Infrastructure\Catalog\LayerStore;
use Fluko\Gpsr\Infrastructure\Directory\PartyRepository;
use Fluko\Gpsr\Infrastructure\Index\Recount;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Log\Logger;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Copies data of another GPSR plugin into this one.
 *
 * First a dry run: the whole source is read and the report says which
 * contacts would be created, how many values would be filled and what stays
 * behind. Then the transfer: contacts, brand and store values right away,
 * products in background batches. A value a product, brand or the store
 * already has here is never overwritten, and the source data is not touched,
 * so the other plugin keeps working until it is removed.
 */
final class Transfer implements Module
{
    public const HOOK = 'fluko_gpsr_transfer';
    public const STATE_OPTION = 'fluko_gpsr_transfer';
    private const BATCH = 50;
    private const SCAN = 200;

    /** @var array<string, Source> */
    private array $sources = [];

    /**
     * @param list<Source> $sources
     */
    public function __construct(
        private readonly Hooks $hooks,
        private readonly PartyRepository $parties,
        private readonly LayerStore $store,
        private readonly Recount $recount,
        private readonly Logger $logger,
        array $sources,
    ) {
        foreach ($sources as $source) {
            $this->sources[$source->id()] = $source;
        }
    }

    public function register(): void
    {
        $this->hooks->action(self::HOOK, [$this, 'runBatch'], 10, 3);
    }

    /**
     * @return array<string, Source>
     */
    public function sources(): array
    {
        return $this->sources;
    }

    public function source(string $id): ?Source
    {
        return $this->sources[$id] ?? null;
    }

    /**
     * Reads the whole source without writing anything.
     *
     * @return array{source: string, created: int, products: int, fill: array<string, int>, keep: array<string, int>, missing_documents: int, terms: int, defaults: list<string>, parties: list<array{key: string, role: string, data: array<string, string>, from_text: bool, existing: int, uses: int}>}
     */
    public function plan(Source $source): array
    {
        $plan = ['source' => $source->id(), 'created' => time(), 'products' => 0, 'fill' => [], 'keep' => [], 'missing_documents' => 0, 'terms' => 0, 'defaults' => [], 'parties' => []];
        $parties = [];
        $note = function (array $values, callable $hasOwn) use (&$plan, &$parties): bool {
            $fills = false;

            foreach ($values as $field => $value) {
                if ($value instanceof SourceParty) {
                    $key = $value->key();
                    $parties[$key] ??= ['party' => $value, 'uses' => 0];
                    $parties[$key]['uses']++;
                }

                if ($field === Field::Documents->value && is_array($value)) {
                    $plan['missing_documents'] += count($value) - count(self::documents($value));
                }

                if ($hasOwn($field)) {
                    $plan['keep'][$field] = ($plan['keep'][$field] ?? 0) + 1;
                } else {
                    $plan['fill'][$field] = ($plan['fill'][$field] ?? 0) + 1;
                    $fills = true;
                }
            }

            return $fills;
        };

        $after = 0;

        do {
            $batch = $source->products($after, self::SCAN);

            foreach ($batch as $id => $values) {
                $after = $id;
                $plan['products'] += $values === [] ? 0 : 1;
                $note($values, static fn(string $field): bool => self::own(get_post_meta($id, LayerStore::metaKey(Field::from($field)), true)));
            }

            wp_cache_flush_runtime();
        } while (count($batch) === self::SCAN);

        foreach ($source->terms() as $term) {
            $plan['terms'] += $note($term['values'], static fn(string $field): bool => self::own(get_term_meta($term['term'], LayerStore::metaKey(Field::from($field)), true))) ? 1 : 0;
        }

        $store = $this->store->store();

        foreach ($source->defaults() as $field => $value) {
            if ($note([$field => $value], static fn(string $field): bool => self::own($store->formValue(Field::from($field))))) {
                $plan['defaults'][] = $field;
            }
        }

        foreach ($parties as $key => $entry) {
            $party = $entry['party'];
            $existing = $this->parties->byName($party->role, $party->name());
            $plan['parties'][] = [
                'key' => $key,
                'role' => $party->role->value,
                'data' => $party->data,
                'from_text' => $party->fromText,
                'existing' => count($existing) === 1 ? $existing[0]->id : 0,
                'uses' => $entry['uses'],
            ];
        }

        return $plan;
    }

    /**
     * Writes brand and store values, then queues the products.
     */
    public function start(Source $source): bool
    {
        if ($this->isRunning()) {
            return false;
        }

        $state = [
            'run' => $this->state()['run'] + 1,
            'source' => $source->id(),
            'started' => time(),
            'finished' => 0,
            'products' => 0,
            'written' => 0,
            'kept' => 0,
            'missing_documents' => 0,
            'parties' => [],
            'created' => [],
        ];

        foreach ($source->terms() as $term) {
            $own = $this->store->term($term['term'], Level::Brand);
            $values = $this->resolve($term['values'], static fn(Field $field): bool => self::own($own->formValue($field)), $state);

            if ($values !== []) {
                $this->store->saveTerm($term['term'], $values);
            }
        }

        $store = $this->store->store();
        $values = $this->resolve($source->defaults(), static fn(Field $field): bool => self::own($store->formValue($field)), $state);

        if ($values !== []) {
            $this->store->saveStore($values);
        }

        update_option(self::STATE_OPTION, $state, false);
        as_enqueue_async_action(self::HOOK, [$source->id(), $state['run'], 0], Recount::GROUP);
        $this->logger->info('GPSR data transfer started.', ['source' => $source->id()]);

        return true;
    }

    public function runBatch(string $sourceId, int $run, int $afterId): void
    {
        $state = $this->state();
        $source = $this->source($sourceId);

        if ($source === null || $state['run'] !== $run || $state['finished'] > 0) {
            return;
        }

        $batch = $source->products($afterId, self::BATCH);

        foreach ($batch as $id => $values) {
            $afterId = $id;
            $values = $this->resolve($values, static fn(Field $field): bool => self::own(get_post_meta($id, LayerStore::metaKey($field), true)), $state);

            if ($values !== []) {
                $this->store->savePost($id, $values);
                $state['products']++;
            }
        }

        if (count($batch) === self::BATCH) {
            as_enqueue_async_action(self::HOOK, [$sourceId, $run, $afterId], Recount::GROUP);
        } else {
            $state['finished'] = time();
            $this->recount->request();
            $this->logger->info('GPSR data transfer finished.', ['source' => $sourceId, 'products' => $state['products'], 'values' => $state['written']]);
        }

        update_option(self::STATE_OPTION, $state, false);
    }

    /**
     * A transfer counts only while its next batch waits in the queue, so a
     * lost batch does not lock the Import tab.
     */
    public function isRunning(): bool
    {
        $state = $this->state();

        if ($state['started'] === 0 || $state['finished'] > 0) {
            return false;
        }

        return ! function_exists('as_has_scheduled_action') || as_has_scheduled_action(self::HOOK, null, Recount::GROUP);
    }

    /**
     * @return array{run: int, source: string, started: int, finished: int, products: int, written: int, kept: int, missing_documents: int, parties: array<string, int>, created: list<int>}
     */
    public function state(): array
    {
        $stored = get_option(self::STATE_OPTION, []);
        $stored = is_array($stored) ? $stored : [];

        return [
            'run' => (int) ($stored['run'] ?? 0),
            'source' => (string) ($stored['source'] ?? ''),
            'started' => (int) ($stored['started'] ?? 0),
            'finished' => (int) ($stored['finished'] ?? 0),
            'products' => (int) ($stored['products'] ?? 0),
            'written' => (int) ($stored['written'] ?? 0),
            'kept' => (int) ($stored['kept'] ?? 0),
            'missing_documents' => (int) ($stored['missing_documents'] ?? 0),
            'parties' => array_map('intval', is_array($stored['parties'] ?? null) ? $stored['parties'] : []),
            'created' => array_values(array_map('intval', is_array($stored['created'] ?? null) ? $stored['created'] : [])),
        ];
    }

    /**
     * Source values in the form LayerStore saves, for the fields that have
     * no value here yet. Contacts are looked up or created on first use.
     *
     * @param array<string, mixed>   $values
     * @param callable(Field): bool  $hasOwn
     * @param array<string, mixed>   $state
     *
     * @return array<string, mixed>
     */
    private function resolve(array $values, callable $hasOwn, array &$state): array
    {
        $resolved = [];

        foreach ($values as $key => $value) {
            $field = Field::tryFrom((string) $key);

            if ($field === null) {
                continue;
            }

            if ($hasOwn($field)) {
                $state['kept']++;
                continue;
            }

            $value = match (true) {
                $value instanceof SourceParty => $this->partyId($value, $state),
                $field === Field::Documents => implode(',', self::documents(is_array($value) ? $value : [])),
                $field === Field::Warnings => FieldInput::warnings(is_string($value) ? $value : ''),
                default => is_scalar($value) ? FieldInput::text((string) $value) : '',
            };

            if ($field === Field::Documents && is_array($values[$key])) {
                $state['missing_documents'] += count($values[$key]) - count(self::documents($values[$key]));
            }

            if ($value !== '' && $value !== 0) {
                $resolved[$field->value] = $value;
                $state['written']++;
            }
        }

        return $resolved;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function partyId(SourceParty $party, array &$state): int
    {
        $key = $party->key();

        if (isset($state['parties'][$key])) {
            return (int) $state['parties'][$key];
        }

        $existing = $this->parties->byName($party->role, $party->name());

        if (count($existing) >= 1) {
            $id = $existing[0]->id;
        } else {
            try {
                $id = $this->parties->save($party->party());
                $state['created'][] = $id;
            } catch (DomainException | \RuntimeException $error) {
                $this->logger->warning('A contact from the transfer could not be saved.', ['name' => $party->name(), 'error' => $error->getMessage()]);
                $id = 0;
            }
        }

        $state['parties'][$key] = $id;

        return $id;
    }

    /**
     * Attachment IDs for a list of IDs or URLs; what is not in the media
     * library is left out.
     *
     * @param array<mixed> $items
     *
     * @return list<int>
     */
    private static function documents(array $items): array
    {
        $ids = [];

        foreach ($items as $item) {
            $id = is_int($item) || (is_string($item) && ctype_digit($item)) ? (int) $item : (is_string($item) ? attachment_url_to_postid($item) : 0);

            if ($id > 0 && get_post_type($id) === 'attachment') {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    private static function own(mixed $value): bool
    {
        return is_scalar($value) && trim((string) $value) !== '';
    }
}
