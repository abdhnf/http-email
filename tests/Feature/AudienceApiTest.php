<?php

namespace Tests\Feature;

use App\Livewire\ApiKeys;
use App\Models\ApiKey;
use App\Models\Broadcast;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Email;
use App\Models\Template;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class AudienceApiTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        [, $this->token] = $this->apiKey();
        $this->provider('Primary');
    }

    private function api(string $method, string $path, array $body = []): TestResponse
    {
        return $this->withToken($this->token)->json($method, $path, $body);
    }

    private function contact(string $email, ?ContactList $list = null, array $attrs = []): Contact
    {
        $contact = Contact::create(['email' => $email] + $attrs);
        $list && $contact->lists()->attach($list);

        return $contact;
    }

    // Keys

    public function test_only_full_access_reaches_the_audience(): void
    {
        foreach (['sending_access', 'email_access'] as $permission) {
            [, $token] = $this->apiKey($permission);
            foreach (['templates', 'contacts', 'segments', 'broadcasts', 'v1/contacts'] as $path) {
                $this->withToken($token)->getJson("/{$path}")->assertStatus(401)->assertJson(['name' => 'restricted_api_key']);
            }
        }

        [, $email] = $this->apiKey('email_access');
        $this->withToken($email)->getJson('/emails')->assertOk();
    }

    public function test_the_migration_keeps_older_keys_at_email_only(): void
    {
        [$full] = $this->apiKey('full_access');
        [$sending] = $this->apiKey('sending_access');

        (require database_path('migrations/2026_12_27_000001_limit_existing_api_keys_to_email.php'))->up();

        $this->assertSame('email_access', $full->refresh()->permission);
        $this->assertSame('sending_access', $sending->refresh()->permission);
    }

    public function test_a_user_cannot_create_a_key_that_reaches_further_than_they_do(): void
    {
        $this->actingAs($this->userWithRole('Developer'));
        Livewire::test(ApiKeys::class)->call('create')->assertDontSee('Emails, plus contacts')
            ->set('name', 'App')->set('permission', 'full_access')->call('save')->assertHasErrors('permission');

        $this->actingAs($this->owner());
        Livewire::test(ApiKeys::class)->call('create')
            ->set('name', 'Owner app')->set('permission', 'full_access')->call('save')->assertHasNoErrors();
        $this->assertSame('full_access', ApiKey::where('name', 'Owner app')->value('permission'));
    }

    // Emails

    public function test_an_email_can_be_sent_from_a_template(): void
    {
        $template = Template::create(['name' => 'order-shipped', 'subject' => 'Order {{ order }}', 'html' => '<p>Hi {{ name }}</p>', 'text' => 'Hi {{ name }}']);
        $payload = fn (array $ref, array $more = []) => ['from' => 'a@acme.test', 'to' => 'user@example.com', 'template' => $ref] + $more;
        [, $sending] = $this->apiKey('sending_access');

        $id = $this->withToken($sending)->postJson('/emails', $payload(['id' => 'order-shipped', 'variables' => ['name' => '<b>Raka</b>', 'order' => 7]]))->assertOk()->json('id');
        $email = Email::find($id);
        $this->assertSame('Order 7', $email->subject);
        $this->assertSame('<p>Hi &lt;b&gt;Raka&lt;/b&gt;</p>', $email->html);
        $this->assertSame('Hi <b>Raka</b>', $email->text);

        // A subject of your own wins, and then the variables of the template's subject are not needed.
        $id = $this->api('POST', '/emails', $payload(['id' => (string) $template->id, 'variables' => ['name' => 'Raka']], ['subject' => 'Mine']))->assertOk()->json('id');
        $this->assertSame('Mine', Email::find($id)->subject);

        foreach ([
            'Missing template variables: order.' => $payload(['id' => 'order-shipped', 'variables' => ['name' => 'Raka']]),
            'Template not found.' => $payload(['id' => 'nope']),
            'Use either `template` or `html` and `text`, not both.' => $payload(['id' => 'order-shipped'], ['html' => 'x']),
            'Invalid `template` field. It must be an object with the `id` of a template.' => ['template' => 'order-shipped', 'to' => 'user@example.com'],
        ] as $message => $body) {
            $this->api('POST', '/emails', $body)->assertStatus(422)->assertJson(['message' => $message]);
        }
        $this->api('POST', '/emails/batch', [$payload(['id' => 'nope'])])->assertStatus(422);
    }

    public function test_a_failed_email_is_retried_once(): void
    {
        $make = fn (array $attrs) => Email::create($attrs + ['api_key_id' => ApiKey::value('id'), 'from' => 'a@acme.test', 'to' => ['user@example.com'], 'subject' => 'Hello', 'text' => 'x']);
        $email = $make(['status' => 'failed', 'failed_reason' => 'Down']);

        $this->api('POST', "/emails/{$email->id}/retry")->assertOk()->assertJson(['id' => $email->id]);
        $this->assertSame('sent', $email->refresh()->status);
        $this->assertNull($email->failed_reason);

        $this->api('POST', "/emails/{$email->id}/retry")->assertStatus(422);
        $this->api('GET', "/emails/{$email->id}/attempts")->assertOk()->assertJsonPath('data.0.provider', 'Primary')->assertJsonPath('data.0.status', 'sent');
        $this->api('POST', '/emails/nope/retry')->assertStatus(404)->assertJson(['message' => 'Email not found']);
    }

    public function test_paging_does_not_skip_emails_of_the_same_second(): void
    {
        $this->travelTo(now()->startOfSecond());
        foreach (range(1, 5) as $i) {
            Email::create(['api_key_id' => ApiKey::value('id'), 'from' => 'a@acme.test', 'to' => ['user@example.com'], 'subject' => "Mail {$i}", 'text' => 'x', 'status' => $i === 5 ? 'failed' : 'sent']);
        }

        $seen = [];
        $after = '';
        do {
            $page = $this->api('GET', "/emails?limit=2&after={$after}")->assertOk()->json();
            $seen = [...$seen, ...array_column($page['data'], 'id')];
            $after = end($seen);
        } while ($page['has_more']);

        $this->assertCount(5, array_unique($seen));
        $this->assertCount(1, $this->api('GET', '/emails?status=failed')->json('data'));
        $this->api('GET', '/emails?status=nope')->assertStatus(422);
    }

    // Templates

    public function test_templates_are_validated_as_they_will_be_stored(): void
    {
        $id = $this->api('POST', '/templates', ['name' => 'welcome', 'subject' => 'Hi {{ name }}', 'html' => '<p>{{ city }}</p>'])->assertOk()->json('id');

        $this->api('GET', '/templates/welcome')->assertOk()->assertJson(['id' => $id, 'variables' => ['name', 'city']]);
        $this->api('PATCH', "/templates/{$id}", ['subject' => 'Hello'])->assertOk();
        $this->assertSame('<p>{{ city }}</p>', Template::find($id)->html);

        $this->api('PATCH', "/templates/{$id}", ['html' => null])->assertStatus(422)->assertJson(['message' => 'Missing `html` or `text` field.']);
        $this->api('POST', '/templates', ['name' => 'welcome', 'subject' => 'x', 'text' => 'x'])->assertStatus(422);
        $this->api('POST', '/templates', [['name' => 'x']])->assertStatus(422)->assertJson(['message' => 'The request body must be a JSON object.']);

        $this->api('DELETE', "/templates/{$id}")->assertOk();
        $this->api('GET', "/templates/{$id}")->assertStatus(404)->assertJson(['name' => 'not_found', 'message' => 'Template not found']);
    }

    // Contacts and segments

    public function test_creating_a_contact_twice_updates_it_and_merges_properties(): void
    {
        $list = ContactList::create(['name' => 'News']);
        $id = $this->api('POST', '/contacts', ['email' => 'Raka@Example.com', 'first_name' => 'Raka', 'last_name' => 'Pratama', 'properties' => ['City' => 'Solo', 'plan' => 'pro'], 'segments' => [['id' => $list->id]]])
            ->assertOk()->json('id');
        $this->assertSame($id, $this->api('POST', '/contacts', ['email' => 'raka@example.com', 'properties' => ['plan' => null, 'age' => 30]])->assertOk()->json('id'));

        $this->api('GET', '/contacts/RAKA@example.com')->assertOk()->assertJson([
            'id' => $id, 'email' => 'raka@example.com', 'name' => 'Raka Pratama', 'unsubscribed' => false, 'properties' => ['city' => 'Solo', 'age' => '30'],
        ])->assertJsonMissingPath('properties.plan');
        $this->assertCount(1, $this->api('GET', "/contacts?segment_id={$list->id}")->json('data'));

        $this->api('PATCH', "/contacts/{$id}", ['last_name' => 'Wijaya'])->assertOk();
        $this->assertSame('Raka Wijaya', Contact::find($id)->name);
    }

    public function test_creating_a_contact_again_never_resubscribes_it(): void
    {
        $contact = $this->contact('raka@example.com');
        $contact->unsubscribe();

        $this->api('POST', '/contacts', ['email' => 'raka@example.com', 'unsubscribed' => false])->assertOk();
        $this->assertSame('unsubscribed', $contact->refresh()->status);

        $this->api('PATCH', '/contacts/raka@example.com', ['unsubscribed' => false])->assertOk();
        $this->assertSame('subscribed', $contact->refresh()->status);
        $this->api('PATCH', '/contacts/raka@example.com', ['unsubscribed' => true])->assertOk();
        $this->assertSame('unsubscribed', $contact->refresh()->status);
    }

    public function test_bad_contact_input_is_refused_and_nothing_is_stored(): void
    {
        foreach ([
            ['email' => 'nope'], ['name' => 'No address'],
            ['email' => 'a@example.com', 'properties' => ['email' => 'x']],
            ['email' => 'a@example.com', 'properties' => ['Solo']],
            ['email' => 'a@example.com', 'properties' => ['city' => ['nested' => 1]]],
        ] as $body) {
            $this->api('POST', '/contacts', $body)->assertStatus(422)->assertJson(['name' => 'validation_error']);
        }
        $this->api('POST', '/contacts', ['email' => 'a@example.com', 'segments' => ['999']])->assertStatus(404)->assertJson(['message' => 'Segment not found']);
        $this->assertSame(0, Contact::count());

        foreach (['/contacts/abc', '/contacts/99999999999999999999999', '/segments/abc', '/broadcasts/1', '/contacts/nobody@example.com'] as $path) {
            $this->api('GET', $path)->assertStatus(404)->assertJson(['name' => 'not_found']);
        }
        $this->api('GET', '/contacts?after=abc')->assertStatus(422);
        $this->api('GET', '/v1/nothing')->assertStatus(404)->assertJson(['name' => 'not_found']);
    }

    // Broadcasts

    private function draft(array $overrides = []): TestResponse
    {
        return $this->api('POST', '/broadcasts', $overrides + ['from' => 'a@acme.test', 'subject' => 'News for {{ name }}', 'html' => '<p>Hi {{ name }}</p>']);
    }

    public function test_a_draft_reaches_only_its_segment_and_only_once(): void
    {
        $list = ContactList::create(['name' => 'News']);
        $this->contact('in@example.com', $list, ['name' => 'Ina']);
        $this->contact('out@example.com');
        $this->contact('gone@example.com', $list)->unsubscribe();

        $id = $this->draft(['segment_id' => (string) $list->id])->assertOk()->assertJson(['status' => 'draft'])->json('id');
        $this->assertSame(0, Email::count());

        $this->api('POST', "/broadcasts/{$id}/send")->assertOk();
        $this->assertSame([['in@example.com']], Email::pluck('to')->all());
        $this->assertSame('News for Ina', Email::value('subject'));

        $this->api('POST', "/broadcasts/{$id}/send")->assertStatus(422);
        $this->api('DELETE', "/broadcasts/{$id}")->assertStatus(422);
        $this->assertSame(1, Email::count());
    }

    public function test_reaching_everyone_has_to_be_asked_for(): void
    {
        $this->contact('one@example.com');
        $this->contact('two@example.com');

        $this->draft()->assertStatus(422)->assertJson(['message' => 'Missing `segment_id` field. Use "all" to reach every subscribed contact.']);
        $this->draft(['segment_id' => 'all', 'send' => true])->assertOk();
        $this->assertSame(2, Email::count());
    }

    /** A broadcast without a list goes to everyone, so losing the list must not widen a draft. */
    public function test_deleting_a_segment_cancels_its_drafts(): void
    {
        $list = ContactList::create(['name' => 'News']);
        $this->contact('in@example.com', $list);
        $this->contact('out@example.com');
        $id = $this->draft(['segment_id' => (string) $list->id])->json('id');

        $this->api('DELETE', "/segments/{$list->id}")->assertOk();
        $this->api('POST', "/broadcasts/{$id}/send")->assertStatus(422);
        $this->assertSame('canceled', Broadcast::find($id)->status);
        $this->assertSame(0, Email::count());
    }

    public function test_a_broadcast_can_be_scheduled_and_canceled(): void
    {
        $this->contact('one@example.com');
        Template::create(['name' => 'news', 'subject' => 'From template', 'text' => 'Hi']);

        $this->draft(['segment_id' => 'all', 'scheduled_at' => 'in 1 hour'])->assertStatus(422);
        $id = $this->api('POST', '/broadcasts', ['segment_id' => 'all', 'from' => 'a@acme.test', 'template_id' => 'news'])->assertOk()->json('id');
        $this->assertSame('From template', Broadcast::find($id)->subject);

        $this->api('POST', "/broadcasts/{$id}/send", ['scheduled_at' => '2020-01-01'])->assertStatus(422);
        $this->api('POST', "/broadcasts/{$id}/send", ['scheduled_at' => 'in 1 hour'])->assertOk()->assertJson(['status' => 'scheduled']);
        $this->api('POST', "/broadcasts/{$id}/pause")->assertStatus(422);
        $this->api('POST', "/broadcasts/{$id}/cancel")->assertOk()->assertJson(['status' => 'canceled']);
        $this->assertSame(0, Email::count());
    }

    public function test_an_empty_segment_is_not_sent_and_leaves_no_broadcast_behind(): void
    {
        $list = ContactList::create(['name' => 'Empty']);

        $this->draft(['segment_id' => (string) $list->id, 'send' => true])->assertStatus(422)->assertJson(['message' => 'This segment has no subscribed contacts.']);
        $this->assertSame(0, Broadcast::count());
    }
}
