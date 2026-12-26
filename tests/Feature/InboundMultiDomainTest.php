<?php

namespace Tests\Feature;

use App\Inbound\ReplyComposer;
use App\Support\Address;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class InboundMultiDomainTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    public function test_the_same_name_on_two_domains_is_two_mailboxes(): void
    {
        $a = $this->mailbox('info@uns.test');
        $b = $this->mailbox('info@lain.test');

        $this->assertSame($a->id, $this->received($this->fixture('sederhana'), 'info@uns.test')->mailbox_id);
        // The To header still says uns.test: only the envelope counts.
        $this->assertSame($b->id, $this->received($this->fixture('sederhana'), 'info@lain.test')->mailbox_id);
    }

    public function test_the_local_part_alone_never_matches(): void
    {
        $this->mailbox('budi@uns.test');

        $this->deliver($this->fixture('sederhana'), 'budi@lain.test')->assertStatus(404);
    }

    public function test_tags_and_capitals_match(): void
    {
        $box = $this->mailbox('info@uns.test');

        $email = $this->received($this->fixture('sederhana'), 'INFO+Berita@UNS.test');
        $this->assertSame($box->id, $email->mailbox_id);
        $this->assertSame('INFO+Berita@UNS.test', $email->envelope_to);
    }

    public function test_replies_use_the_domain_of_their_mailbox(): void
    {
        $this->provider('A');
        $user = $this->owner();
        $this->mailbox('info@uns.test', $user);
        $this->mailbox('info@lain.test', $user, attrs: ['display_name' => 'Info Lain']);
        $email = $this->received($this->fixture('sederhana'), 'info@lain.test');

        $sent = app(ReplyComposer::class)->send($email, $user, 'reply', ['to' => ['budi@pengirim.test'], 'cc' => [], 'subject' => 'Re: x', 'body' => 'Baik']);

        $this->assertSame('info@lain.test', Address::emailOnly($sent->from));
        $this->assertSame(['info@lain.test'], $sent->reply_to);
    }

    public function test_addresses_are_normalised_like_in_the_worker(): void
    {
        foreach (json_decode(file_get_contents(base_path('tests/Fixtures/inbound/addresses.json')), true) as [$input, $expected]) {
            $this->assertSame($expected, Address::mailbox($input), $input);
        }
    }
}
