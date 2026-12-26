<?php

namespace Tests\Feature;

use App\Models\InboundEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class InboundMessageIdTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    public function test_equal_message_ids_never_overwrite_each_other(): void
    {
        $this->mailbox('info@uns.test');
        $a = $this->received($this->fixture('sederhana'));
        $b = $this->received(str_replace('Halo', 'Palsu', $this->fixture('sederhana')));

        $this->assertSame($a->message_id, $b->message_id);
        $this->assertStringContainsString('Halo', $a->fresh()->text);
        $this->assertStringContainsString('Palsu', $b->fresh()->text);
    }

    public function test_one_email_to_two_mailboxes_lands_in_both(): void
    {
        $this->mailbox('info@uns.test');
        $this->mailbox('dosen@uns.test');
        $this->received($this->fixture('lengkap'), 'info@uns.test');
        $this->received($this->fixture('lengkap'), 'dosen@uns.test');

        $this->assertSame(2, InboundEmail::distinct()->count('mailbox_id'));
    }
}
