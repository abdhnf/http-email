<?php

namespace Tests\Feature;

use App\Models\Contact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnsubscribeTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_only_shows_a_confirmation_page(): void
    {
        $contact = Contact::create(['email' => 'raka@example.test']);

        $this->get(route('unsubscribe.show', $contact->token))
            ->assertOk()
            ->assertSee('Berhenti berlangganan?')
            ->assertSee('raka@example.test');

        // Link scanners open every URL; nothing may change on a GET.
        $this->assertSame('subscribed', $contact->fresh()->status);
        $this->assertNull($contact->fresh()->unsubscribed_at);
    }

    public function test_post_unsubscribes_and_is_idempotent(): void
    {
        $contact = Contact::create(['email' => 'raka@example.test']);

        $this->post(route('unsubscribe.confirm', $contact->token))
            ->assertOk()
            ->assertSee('Berhasil berhenti berlangganan');

        $contact->refresh();
        $this->assertSame('unsubscribed', $contact->status);
        $this->assertNotNull($contact->unsubscribed_at);

        $this->post(route('unsubscribe.confirm', $contact->token))
            ->assertOk()
            ->assertSee('sudah berhenti berlangganan');
    }

    public function test_an_unknown_token_is_not_found(): void
    {
        $this->get('/u/does-not-exist')->assertNotFound();
        $this->post('/u/does-not-exist')->assertNotFound();
    }

    public function test_unsubscribing_does_not_touch_other_contacts(): void
    {
        $raka = Contact::create(['email' => 'raka@example.test']);
        $budi = Contact::create(['email' => 'budi@example.test']);

        $this->post(route('unsubscribe.confirm', $raka->token))->assertOk();

        $this->assertSame('unsubscribed', $raka->fresh()->status);
        $this->assertSame('subscribed', $budi->fresh()->status);
    }
}
