<?php

namespace App\Inbound;

use App\Models\Setting;
use App\Support\Duration;

/**
 * Telegram messages about receiving itself, for whoever runs the server. One message when something breaks and
 * one when it works again. They hold numbers and a link, never anything about the mail.
 */
class InboundAlerts
{
    /** What was already reported, per Worker. */
    private const NOTHING_REPORTED = ['disconnected' => false, 'held' => false, 'failed' => false, 'failed_count' => null];

    public function __construct(private readonly WorkerRegistry $workers, private readonly Telegram $telegram) {}

    /** @return int messages sent */
    public function check(): int
    {
        $chat = (string) Setting::find('alert_telegram_chat_id')?->value;
        // A disabled Worker is silent on purpose.
        $workers = $this->workers->all()->reject(fn (WorkerStatus $w) => $w->state() === 'disabled');

        if ($chat === '' || ! $this->telegram->configured()) {
            // Turned on later, it starts from what is true then and not from an old event.
            $workers->filter(fn (WorkerStatus $w) => $w->alertState() !== [])->each(fn (WorkerStatus $w) => $w->putAlertState(null));

            return 0;
        }

        return $workers->sum(fn (WorkerStatus $w) => $this->checkWorker($w, $chat));
    }

    /** @return int messages sent */
    private function checkWorker(WorkerStatus $worker, string $chat): int
    {
        $before = $state = $worker->alertState() + self::NOTHING_REPORTED;
        $sent = 0;

        // Only what was delivered to Telegram counts as reported; the rest is tried again on the next run.
        $tell = function (string $title, string $details = '') use ($worker, $chat, &$sent): bool {
            $ok = $this->telegram->send($chat, implode("\n", array_filter([
                "<b>Receiving: {$title}</b>",
                'Worker: '.e($worker->name()),
                $details,
                '<a href="'.e(route('inbox-health')).'">Open Inbox health</a>',
            ])))->ok;
            $sent += (int) $ok;

            return $ok;
        };

        $status = $worker->state();
        if ($status === 'disconnected' && ! $state['disconnected']) {
            $silence = Duration::short($worker->lastSeen()->diffInSeconds(now()));
            $state['disconnected'] = $tell('the Worker is disconnected', "No contact for {$silence}.");
        } elseif ($status === 'connected' && $state['disconnected']) {
            $state['disconnected'] = ! $tell('the Worker is connected again');
        } elseif ($status === 'off') {
            $state['disconnected'] = false;
        }

        // An old report says nothing about now, so neither an alert nor an all-clear may rest on it.
        $report = $worker->report();
        if ($report && ! $report->stale()) {
            if ($report->held() && ! $state['held']) {
                $state['held'] = $tell('mail is held back in R2', "Waiting: {$report->pending}. The oldest has waited ".Duration::short($report->oldestAge).'.');
            } elseif (! $report->held() && $state['held']) {
                $state['held'] = ! $tell('mail is getting through again', "Waiting: {$report->pending}.");
            }

            $known = $state['failed_count'];
            if ($known !== null && $report->failed > $known) {
                if ($tell('mail was set aside in failed/', 'New: '.($report->failed - $known).". Now in failed/: {$report->failed}.")) {
                    $state['failed'] = true;
                    $state['failed_count'] = $report->failed;
                }
            } elseif ($report->failed === 0 && $state['failed']) {
                if ($tell('failed/ is empty again')) {
                    $state['failed'] = false;
                    $state['failed_count'] = 0;
                }
            } else {
                $state['failed_count'] = $report->failed;
            }
        }

        if ($state !== $before) {
            $worker->putAlertState($state);
        }

        return $sent;
    }
}
