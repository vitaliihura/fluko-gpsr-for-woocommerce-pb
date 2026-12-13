<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Notifications;

use Fluko\Gpsr\Admin\Settings;
use Fluko\Gpsr\Infrastructure\Index\Recount;
use Fluko\Gpsr\Kernel\DailyCron;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Checks the whole catalogue again on a schedule and reports new gaps once
 * the check is through. The recount runs in the background; the report waits
 * for the run it started or any newer one, which covers the same products.
 */
final class ScheduledCheck implements Module
{
    public const STATE_OPTION = 'fluko_gpsr_check';

    /** A daily event can fire a little early; a week is a week minus this. */
    private const SLACK = 2 * HOUR_IN_SECONDS;

    public function __construct(
        private readonly Hooks $hooks,
        private readonly Recount $recount,
        private readonly GapNotice $notice,
    ) {}

    public function register(): void
    {
        $this->hooks->action(DailyCron::HOOK, [$this, 'tick'], 20, 0);
        $this->hooks->action(Recount::FINISHED, [$this, 'recountFinished'], 10, 1);
    }

    public function tick(): void
    {
        $schedule = (string) Settings::all()['check_schedule'];

        if ($schedule === 'off') {
            return;
        }

        $interval = ($schedule === 'daily' ? DAY_IN_SECONDS : WEEK_IN_SECONDS) - self::SLACK;
        $state = self::state();

        if ($state['started'] > 0 && time() - $state['started'] < $interval) {
            return;
        }

        $this->start();
    }

    public function start(): void
    {
        $this->recount->reset();
        $this->recount->request();

        $state = self::state();
        $state['started'] = time();
        $state['waiting'] = $this->recount->state()['generation'];
        update_option(self::STATE_OPTION, $state, false);
    }

    public function recountFinished(int $generation): void
    {
        $state = self::state();

        if ($state['waiting'] === 0 || $generation < $state['waiting']) {
            return;
        }

        $result = $this->notice->send();
        $state['waiting'] = 0;
        $state['finished'] = time();
        $state['new'] = $result['new'];
        $state['sent'] = $result['sent'];
        update_option(self::STATE_OPTION, $state, false);
    }

    /**
     * @return array{started: int, finished: int, waiting: int, new: int, sent: bool}
     */
    public static function state(): array
    {
        $stored = get_option(self::STATE_OPTION, []);
        $stored = is_array($stored) ? $stored : [];

        return [
            'started' => (int) ($stored['started'] ?? 0),
            'finished' => (int) ($stored['finished'] ?? 0),
            'waiting' => (int) ($stored['waiting'] ?? 0),
            'new' => (int) ($stored['new'] ?? 0),
            'sent' => (bool) ($stored['sent'] ?? false),
        ];
    }

    /**
     * When the next check starts, or 0 when the schedule is off.
     */
    public static function next(): int
    {
        $schedule = (string) Settings::all()['check_schedule'];

        if ($schedule === 'off') {
            return 0;
        }

        $started = self::state()['started'];
        $cron = (int) wp_next_scheduled(DailyCron::HOOK);

        // An overdue event runs with the next visit to the site.
        if ($cron > 0 && $cron < time()) {
            $cron = time();
        }

        if ($started === 0) {
            return $cron;
        }

        $due = $started + ($schedule === 'daily' ? DAY_IN_SECONDS : WEEK_IN_SECONDS) - self::SLACK;

        // The check starts on the first daily event after it is due.
        while ($cron > 0 && $cron < $due) {
            $cron += DAY_IN_SECONDS;
        }

        return $cron;
    }
}
