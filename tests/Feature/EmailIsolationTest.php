<?php

namespace Tests\Feature;

use App\Inbound\ReplyComposer;
use App\Livewire\Compose;
use App\Models\Email;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\SendsInbound;
use Tests\TestCase;

/** Mail sent from the inbox lives in the emails table but belongs to its mailbox. */
class EmailIsolationTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    private User $member;

    private Email $reply;

    protected function setUp(): void
    {
        parent::setUp();
        $this->provider('A');
        $this->member = $this->owner();
        $this->mailbox('info@uns.test', $this->member);
        $inbound = $this->received($this->fixture('lengkap'));
        $this->reply = app(ReplyComposer::class)->send($inbound, $this->member, 'forward', ['to' => ['x@y.test'], 'cc' => [], 'subject' => 'Rahasia', 'body' => 'ISI-RAHASIA']);
    }

    public function test_the_public_api_never_shows_it(): void
    {
        [, $token] = $this->apiKey();
        $api = $this->withToken($token);

        $api->getJson('/emails')->assertOk()->assertJsonCount(0, 'data');
        $api->getJson("/emails/{$this->reply->id}")->assertNotFound();
        $api->patchJson("/emails/{$this->reply->id}", ['scheduled_at' => 'in 1 hour'])->assertNotFound();
        $api->postJson("/emails/{$this->reply->id}/cancel")->assertNotFound();
    }

    public function test_the_send_log_shows_the_content_to_members_only(): void
    {
        $url = "/dashboard/emails/{$this->reply->id}";
        $attachment = $this->reply->attachments()->first();

        $this->actingAs($this->member)->get($url)->assertOk()->assertSee('ISI-RAHASIA');
        $this->get("{$url}/eml")->assertOk();
        $this->get("{$url}/attachments/{$attachment->id}")->assertOk();

        $this->actingAs($this->owner());
        $this->get($url)->assertOk()->assertDontSee('ISI-RAHASIA');
        $this->get("/dashboard/emails?view={$this->reply->id}")->assertOk()->assertDontSee('ISI-RAHASIA');
        $this->get("{$url}/eml")->assertNotFound();
        $this->get("{$url}/attachments/{$attachment->id}")->assertNotFound();
        Livewire::withQueryParams(['from_email' => $this->reply->id])->test(Compose::class)->assertSet('subject', '');
    }

    public function test_it_is_kept_as_long_as_its_conversation(): void
    {
        $this->reply->forceFill(['created_at' => now()->subDays(60)])->save();
        $normal = Email::create(['from' => 'a@b.test', 'to' => ['c@d.test'], 'subject' => 's', 'status' => 'sent']);
        $normal->forceFill(['created_at' => now()->subDays(60)])->save();

        $this->artisan('emails:prune')->assertSuccessful();
        $this->assertNull($normal->fresh());
        $this->assertNotNull($this->reply->fresh());

        // Once the conversation is gone, the normal retention applies.
        $this->reply->mailbox->inboundEmails()->update(['trashed_at' => now()->subDays(31)]);
        $this->artisan('inbound:prune')->assertSuccessful();
        $this->artisan('emails:prune')->assertSuccessful();
        $this->assertNull($this->reply->fresh());
    }
}
