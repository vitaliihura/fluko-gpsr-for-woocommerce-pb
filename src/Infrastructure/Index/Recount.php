<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Index;

use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Log\Logger;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Reassesses the whole catalogue in the background after a change that can
 * touch many products: a directory record, a brand, a category or the store
 * defaults. Action Scheduler runs it in batches, so a large catalogue never
 * blocks a request.
 *
 * Each run has a generation number. A newer change starts a new generation
 * from the first product, and batches of the old one stop when they see it.
 */
final class Recount implements Module
{
    public const HOOK = 'fluko_gpsr_recount';
    public const GROUP = 'fluko-gpsr';
    public const STATE_OPTION = 'fluko_gpsr_recount';

    /** Fires when a run reaches the last product, with its generation; the literal name is used in do_action. */
    public const FINISHED = 'fluko_gpsr_recount_finished';
    private const BATCH = 50;

    private bool $requested = false;

    public function __construct(
        private readonly Hooks $hooks,
        private readonly CompletenessIndex $index,
        private readonly Logger $logger,
    ) {}

    public function register(): void
    {
        $this->hooks->action(self::HOOK, [$this, 'runBatch'], 10, 2);
        // The first admin request after installation checks the existing
        // catalogue once; later runs follow changes.
        $this->hooks->action('admin_init', [$this, 'firstRun'], 10, 0);
    }

    public function firstRun(): void
    {
        if ($this->state()['generation'] === 0) {
            $this->request();
        }
    }

    /**
     * Starts a new run once per request, however many changes asked for it.
     */
    public function request(): void
    {
        if ($this->requested) {
            return;
        }

        $this->requested = true;
        $generation = $this->state()['generation'] + 1;

        update_option(self::STATE_OPTION, [
            'generation' => $generation,
            'started' => time(),
            'finished' => 0,
            'processed' => 0,
        ], false);

        // Action Scheduler accepts actions once its store is up; a change
        // made earlier in the request is scheduled when it is.
        if (did_action('action_scheduler_init') > 0) {
            as_enqueue_async_action(self::HOOK, [$generation, 0], self::GROUP);
        } else {
            add_action('action_scheduler_init', static function () use ($generation): void {
                as_enqueue_async_action(self::HOOK, [$generation, 0], self::GROUP);
            });
        }
    }

    public function runBatch(int $generation, int $afterId): void
    {
        $state = $this->state();

        if ($state['generation'] !== $generation) {
            return;
        }

        $ids = $this->nextIds($afterId);

        foreach ($ids as $id) {
            $this->index->refresh($id);
        }

        $state['processed'] += count($ids);

        if (count($ids) === self::BATCH) {
            as_enqueue_async_action(self::HOOK, [$generation, (int) end($ids)], self::GROUP);
        } else {
            $state['finished'] = time();
            $this->logger->info('Product safety recount finished.', ['products' => $state['processed']]);
        }

        update_option(self::STATE_OPTION, $state, false);

        if ($state['finished'] > 0) {
            do_action('fluko_gpsr_recount_finished', $generation);
        }
    }

    /**
     * A run counts only while its next batch waits in the queue: a batch that
     * was cancelled, failed or cleaned up would otherwise keep the run open.
     */
    public function isRunning(): bool
    {
        $state = $this->state();

        if ($state['started'] === 0 || $state['finished'] > 0) {
            return false;
        }

        return ! function_exists('as_has_scheduled_action') || as_has_scheduled_action(self::HOOK, null, self::GROUP);
    }

    /**
     * @return array{generation: int, started: int, finished: int, processed: int}
     */
    public function state(): array
    {
        $stored = get_option(self::STATE_OPTION, []);
        $stored = is_array($stored) ? $stored : [];

        return [
            'generation' => (int) ($stored['generation'] ?? 0),
            'started' => (int) ($stored['started'] ?? 0),
            'finished' => (int) ($stored['finished'] ?? 0),
            'processed' => (int) ($stored['processed'] ?? 0),
        ];
    }

    /**
     * Allows the next change in the same request to start a run again. Used
     * by long processes such as imports and by tests.
     */
    public function reset(): void
    {
        $this->requested = false;
    }

    /**
     * @return list<int>
     */
    private function nextIds(int $afterId): array
    {
        global $wpdb;

        // Paging by ID keeps every batch an index range scan, whatever the
        // catalogue size; an offset would get slower with every batch.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-off batch read, nothing to cache.
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status NOT IN ('trash', 'auto-draft') AND ID > %d ORDER BY ID ASC LIMIT %d",
            $afterId,
            self::BATCH,
        ));

        return array_values(array_map('intval', $ids));
    }
}
