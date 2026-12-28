<?php

namespace Tests\Support;

use App\Inbound\SignatureVerifier;
use App\Models\InboundEmail;
use App\Models\InboundWorker;
use App\Models\Mailbox;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Plays the part of the Cloudflare Worker. */
trait SendsInbound
{
    protected string $inboundSecret = 'test-secret';

    /** Null for the built-in Worker, which sends no ID. */
    protected ?string $inboundWorkerId = null;

    protected function setUpSendsInbound(): void
    {
        Storage::fake('local');
        config(['mailroute.inbound_secret' => $this->inboundSecret, 'mailroute.inbound_secret_previous' => null]);
    }

    protected function addWorker(string $name, array $domains, array $attrs = []): InboundWorker
    {
        $worker = new InboundWorker(['name' => $name, 'domains' => $domains]);
        $worker->renewSecret();
        $worker->forceFill($attrs)->save();

        return $worker;
    }

    /** From here on, requests come from this Worker; null is the built-in one. */
    protected function actingAsWorker(?InboundWorker $worker): static
    {
        $this->inboundWorkerId = $worker?->public_id;
        $this->inboundSecret = $worker ? $worker->secret : 'test-secret';

        return $this;
    }

    protected function mailbox(string $address, ?User $member = null, bool $canReply = true, array $attrs = []): Mailbox
    {
        $mailbox = Mailbox::create(['address' => $address] + $attrs);
        if ($member) {
            $mailbox->members()->attach($member, ['can_reply' => $canReply]);
        }

        return $mailbox;
    }

    protected function fixture(string $name): string
    {
        return file_get_contents(base_path("tests/Fixtures/inbound/{$name}.eml"));
    }

    protected function deliver(string $raw, string $to = 'info@uns.test', array $envelope = [], ?string $secret = null, ?int $at = null): TestResponse
    {
        $header = rtrim(strtr(base64_encode(json_encode($envelope + [
            'delivery_id' => (string) Str::uuid(),
            'from' => 'budi@pengirim.test',
            'to' => $to,
            'size' => strlen($raw),
            'md5' => md5($raw),
            'received_at' => now()->toIso8601String(),
        ])), '+/', '-_'), '=');

        return $this->signed('POST', '/inbound/email', $header, $raw, $secret, $at);
    }

    protected function signed(string $method, string $path, string $envelope = '', string $body = '', ?string $secret = null, ?int $at = null): TestResponse
    {
        $timestamp = (string) ($at ?? now()->getTimestamp());

        return $this->call($method, $path, server: ($this->inboundWorkerId === null ? [] : ['HTTP_X_MAILROUTE_WORKER' => $this->inboundWorkerId]) + [
            'CONTENT_TYPE' => 'message/rfc822',
            'HTTP_X_MAILROUTE_TIMESTAMP' => $timestamp,
            'HTTP_X_MAILROUTE_ENVELOPE' => $envelope,
            'HTTP_X_MAILROUTE_SIGNATURE' => SignatureVerifier::sign($secret ?? $this->inboundSecret, $method, $path, $timestamp, $envelope),
        ], content: $body);
    }

    protected function received(string $raw, string $to = 'info@uns.test', array $envelope = []): InboundEmail
    {
        return InboundEmail::findOrFail($this->deliver($raw, $to, $envelope)->assertStatus(202)->json('id'));
    }
}
