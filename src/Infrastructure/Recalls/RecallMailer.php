<?php

declare(strict_types=1);

namespace Fluko\Gpsr\Infrastructure\Recalls;

use Fluko\Gpsr\Domain\Recall;
use Fluko\Gpsr\Frontend\RecallNotice;
use Fluko\Gpsr\Kernel\Hooks;
use Fluko\Gpsr\Kernel\Module;

defined('ABSPATH') || exit;

/**
 * Sends the recall notice to every affected buyer, one email per order, in
 * batches through Action Scheduler so a large mailing does not time out.
 * Each order records the outcome in its meta and gets an order note; that
 * is the log of who was told and when (Article 35(1)).
 */
final class RecallMailer implements Module
{
    public const HOOK = 'fluko_gpsr_recall_mail';
    public const GROUP = 'fluko-gpsr';
    public const META_PREFIX = '_fluko_gpsr_recall_';

    private const BATCH = 20;

    public function __construct(
        private readonly Hooks $hooks,
        private readonly RecallRepository $recalls,
        private readonly AffectedOrders $affected,
        private readonly RecallNotice $notice,
    ) {}

    public function register(): void
    {
        $this->hooks->action(self::HOOK, [$this, 'runBatch'], 10, 1);
    }

    public static function metaKey(int $recallId): string
    {
        return self::META_PREFIX . $recallId;
    }

    /**
     * Starts or resumes the mailing. With $retry, orders that failed
     * before are tried again: the cursor goes back to the start and only
     * orders without a sent mark get an email.
     */
    public function start(Recall $recall, bool $retry = false): void
    {
        if (! $recall->isActive()) {
            return;
        }

        $mailing = $recall->mailing;

        if ($retry) {
            $mailing['cursor'] = 0;
            $mailing['failed'] = 0;
        }

        $mailing['started'] = $mailing['started'] !== '' ? $mailing['started'] : gmdate('c');
        $mailing['finished'] = '';
        $this->recalls->save($recall->with(['mailing' => $mailing]));

        if (! $this->isRunning($recall->id)) {
            $this->queue($recall->id);
        }
    }

    public function isRunning(int $recallId): bool
    {
        return function_exists('as_has_scheduled_action') && as_has_scheduled_action(self::HOOK, [$recallId], self::GROUP);
    }

    /**
     * Orders after the cursor: those the mailing has not reached yet.
     */
    public function pendingCount(Recall $recall): int
    {
        return count(array_filter($this->affected->orderIds($recall), static fn(int $id): bool => $id > $recall->mailing['cursor']));
    }

    public function runBatch(int $recallId): void
    {
        $recall = $this->recalls->get($recallId);

        if ($recall === null || ! $recall->isActive()) {
            return;
        }

        $ids = array_values(array_filter($this->affected->orderIds($recall), static fn(int $id): bool => $id > $recall->mailing['cursor']));
        $mailing = $recall->mailing;

        foreach (array_slice($ids, 0, self::BATCH) as $orderId) {
            $mailing['cursor'] = $orderId;
            $order = wc_get_order($orderId);

            if (! $order instanceof \WC_Order || str_starts_with((string) $order->get_meta(self::metaKey($recall->id)), 'sent')) {
                continue;
            }

            $lines = AffectedOrders::linesOf($recall, $order);

            if ($lines === []) {
                continue;
            }

            $ok = $this->send($recall, $order, $lines);
            $order->update_meta_data(self::metaKey($recall->id), ($ok ? 'sent ' : 'failed ') . gmdate('c'));
            $order->save_meta_data();
            $order->add_order_note($ok
                /* translators: 1: recall title, 2: email address. */
                ? sprintf(__('Product safety recall notice "%1$s" sent to %2$s.', 'fluko-gpsr-for-woocommerce'), $recall->title, $order->get_billing_email())
                /* translators: 1: recall title, 2: email address. */
                : sprintf(__('Product safety recall notice "%1$s" could not be sent to %2$s. Contact the buyer another way.', 'fluko-gpsr-for-woocommerce'), $recall->title, $order->get_billing_email() !== '' ? $order->get_billing_email() : '-'));
            $ok ? ++$mailing['sent'] : ++$mailing['failed'];
        }

        $more = count($ids) > self::BATCH;

        if (! $more) {
            $mailing['finished'] = gmdate('c');
        }

        // Re-read: the shop may have edited the recall while this batch ran.
        $this->recalls->save(($this->recalls->get($recallId) ?? $recall)->with(['mailing' => $mailing]));

        if ($more) {
            $this->queue($recallId);
        }
    }

    /**
     * @param list<array<string, mixed>> $lines
     */
    public function send(Recall $recall, \WC_Order $order, array $lines): bool
    {
        $to = $order->get_billing_email();

        if ($to === '' || ! function_exists('WC')) {
            return false;
        }

        $products = implode(', ', array_unique(array_map(static fn(array $line): string => (string) $line['product'], $lines)));
        $created = $order->get_date_created();
        $intro = sprintf(
            /* translators: 1: product names, 2: order number, 3: order date. */
            __('You bought %1$s from us in order %2$s on %3$s. This product is recalled because it can be dangerous. Please read this notice and follow the steps below.', 'fluko-gpsr-for-woocommerce'),
            $products,
            $order->get_order_number(),
            $created !== null ? wc_format_datetime($created) : '',
        );
        /* translators: %s: recall title. */
        $subject = sprintf(__('Product safety recall: %s', 'fluko-gpsr-for-woocommerce'), $recall->title);
        $mailer = WC()->mailer();
        $body = $mailer->wrap_message(__('Product safety recall', 'fluko-gpsr-for-woocommerce'), $this->notice->render($recall, 'email', $intro));

        return (bool) $mailer->send($to, $subject, $body);
    }

    /**
     * The next batch. A running batch queues its successor itself, so no
     * duplicate check here.
     */
    private function queue(int $recallId): void
    {
        if (function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action(self::HOOK, [$recallId], self::GROUP);

            return;
        }

        $this->runBatch($recallId);
    }
}
