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
    /** What was already reported: {disconnected: bool, held: bool, failed: bool, failed_count: ?int} */
    private const STATE_KEY = 'inbound_alert_state';

    public function __construct(private readonly WorkerStatus $worker, private readonly Telegram $telegram) {}

    /** @return int messages sent */
    public function check(): int
    {
        $chat = (string) Setting::find('alert_telegram_chat_id')?->value;
        if ($chat === '' || ! $this->telegram->configured()) {
            // Turned on later, it starts from what is true then and not from an old event.
            Setting::whereKey(self::STATE_KEY)->delete();

            return 0;
        }

        $before = $state = (array) (Setting::find(self::STATE_KEY)?->value ?? []) + ['disconnected' => false, 'held' => false, 'failed' => false, 'failed_count' => null];
        $sent = 0;

        // Only what was delivered to Telegram counts as reported; the rest is tried again on the next run.
        $tell = function (string $text) use ($chat, &$sent): bool {
            $ok = $this->telegram->send($chat, $text."\n".'<a href="'.e(route('inbox-health')).'">Open Inbox health</a>');
            $sent += (int) $ok;

            return $ok;
        };

        $status = $this->worker->state();
        if ($status === 'disconnected' && ! $state['disconnected']) {
            $silence = Duration::short($this->worker->lastSeen()->diffInSeconds(now()));
            $state['disconnected'] = $tell("<b>Receiving: the Worker is disconnected</b>\nNo contact for {$silence}.");
        } elseif ($status === 'connected' && $state['disconnected']) {
            $state['disconnected'] = ! $tell('<b>Receiving: the Worker is connected again</b>');
        } elseif ($status === 'off') {
            $state['disconnected'] = false;
        }

        // An old report says nothing about now, so neither an alert nor an all-clear may rest on it.
        $report = $this->worker->report();
        if ($report && ! $report->stale()) {
            if ($report->held() && ! $state['held']) {
                $state['held'] = $tell("<b>Receiving: mail is held back in R2</b>\nWaiting: {$report->pending}. The oldest has waited ".Duration::short($report->oldestAge).'.');
            } elseif (! $report->held() && $state['held']) {
                $state['held'] = ! $tell("<b>Receiving: mail is getting through again</b>\nWaiting: {$report->pending}.");
            }

            $known = $state['failed_count'];
            if ($known !== null && $report->failed > $known) {
                if ($tell("<b>Receiving: mail was set aside in failed/</b>\nNew: ".($report->failed - $known).". Now in failed/: {$report->failed}.")) {
                    $state['failed'] = true;
                    $state['failed_count'] = $report->failed;
                }
            } elseif ($report->failed === 0 && $state['failed']) {
                if ($tell('<b>Receiving: failed/ is empty again</b>')) {
                    $state['failed'] = false;
                    $state['failed_count'] = 0;
                }
            } else {
                $state['failed_count'] = $report->failed;
            }
        }

        if ($state !== $before) {
            Setting::updateOrCreate(['key' => self::STATE_KEY], ['value' => $state]);
        }

        return $sent;
    }
}
