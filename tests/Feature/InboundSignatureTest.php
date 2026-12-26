<?php

namespace Tests\Feature;

use App\Models\InboundEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class InboundSignatureTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    public function test_wrong_or_missing_signature_is_refused(): void
    {
        $this->mailbox('info@uns.test');

        $this->deliver('x', secret: 'other')->assertStatus(401)->assertJson(['name' => 'invalid_signature']);
        $this->get('/inbound/mailboxes')->assertStatus(401);
        $this->assertSame(0, InboundEmail::count());
    }

    public function test_signature_expires_after_five_minutes_in_both_directions(): void
    {
        $this->mailbox('info@uns.test');

        $this->deliver('x', at: now()->getTimestamp() - 301)->assertStatus(401);
        $this->deliver('x', at: now()->getTimestamp() + 301)->assertStatus(401);
        $this->deliver('x', at: now()->getTimestamp() - 290)->assertStatus(202);
    }

    public function test_an_empty_secret_turns_receiving_off_instead_of_matching(): void
    {
        config(['mailroute.inbound_secret' => '']);
        $this->deliver('x', secret: '')->assertStatus(503);

        // A leftover previous secret does not keep the endpoint open either.
        config(['mailroute.inbound_secret_previous' => 'old']);
        $this->deliver('x', secret: 'old')->assertStatus(503);
    }

    public function test_previous_secret_works_during_a_rotation(): void
    {
        config(['mailroute.inbound_secret_previous' => 'old']);
        $this->signed('GET', '/inbound/mailboxes', secret: 'old')->assertOk();
        $this->signed('GET', '/inbound/mailboxes')->assertOk();

        config(['mailroute.inbound_secret_previous' => null]);
        $this->signed('GET', '/inbound/mailboxes', secret: 'old')->assertStatus(401);
    }

    public function test_mailbox_list_only_has_active_addresses(): void
    {
        $this->mailbox('info@uns.test');
        $this->mailbox('lama@uns.test', attrs: ['is_active' => false]);

        $this->signed('GET', '/inbound/mailboxes')->assertExactJson(['mailboxes' => ['info@uns.test']]);
    }
}
