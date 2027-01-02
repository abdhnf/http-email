<?php

namespace Tests\Feature;

use App\Jobs\SendEmailJob;
use App\Livewire\Compose;
use App\Models\Contact;
use App\Models\Email;
use App\Models\Provider;
use App\Models\Template;
use App\Routing\EmailRouter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/** Sending through a provider or route the caller names, with or without a template. */
class ChosenProviderTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        [, $this->token] = $this->apiKey('sending_access');
        $this->rule('default', ['A' => [1, 100], 'B' => [2, 100]], ['is_default' => true]);
        Template::create(['name' => 'welcome', 'subject' => 'Hi {{ name }}', 'html' => '<p>Hi {{ name }}</p>']);
    }

    private function send(array $more = [], array $headers = []): TestResponse
    {
        return $this->withToken($this->token)->postJson('/emails', $more + [
            'from' => 'a@acme.test', 'to' => 'user@example.com', 'template' => ['id' => 'welcome', 'variables' => ['name' => 'Raka']],
        ], $headers);
    }

    private function sent(TestResponse $response): Email
    {
        return Email::findOrFail($response->assertOk()->json('id'));
    }

    public function test_a_template_goes_through_the_chosen_provider(): void
    {
        $this->provider('C');
        $id = (string) Provider::where('name', 'C')->value('id');

        foreach ([['provider' => 'C'], ['provider' => 'c'], ['provider' => $id], ['provider' => (int) $id]] as $choice) {
            $email = $this->sent($this->send($choice));
            $this->assertSame(['sent', 'C', 'Hi Raka'], [$email->status, $email->provider->name, $email->subject]);
            $this->assertNull($email->routing_rule_id);
        }

        $this->assertSame('C', $this->sent($this->send(headers: ['X-Provider' => 'C']))->provider->name);
        $this->assertSame('B', $this->sent($this->send(['provider' => 'B'], ['X-Provider' => 'C', 'X-Route' => 'default']))->provider->name);
    }

    public function test_the_chosen_provider_is_never_replaced_by_another(): void
    {
        foreach (['down', 'reject', 'transient', 'quota'] as $trouble) {
            Provider::query()->update(['cooldown_until' => null]);
            $this->drivers->sent = [];
            $this->drivers->behave('B', $trouble);

            $this->assertSame('failed', $this->sent($this->send(['provider' => 'B']))->status, $trouble);
            $this->assertSame(['B'], array_column($this->drivers->sent, 0), $trouble);
        }
    }

    public function test_it_waits_for_the_chosen_provider_while_that_one_rests(): void
    {
        Queue::fake();
        Provider::where('name', 'A')->update(['cooldown_until' => now()->addMinutes(5)]);
        Provider::where('name', 'B')->update(['cooldown_until' => now()->addHour()]);
        $this->provider('C');
        $email = $this->sent($this->send(['provider' => 'B']));

        $router = app(EmailRouter::class);
        $this->assertCount(0, $router->candidates($email));
        $this->assertCount(0, $router->fallbackCandidates($email, collect()));
        $this->assertEqualsWithDelta(3600, now()->diffInSeconds($router->nextAvailability($email)), 5);
    }

    public function test_a_provider_paused_or_deleted_before_a_scheduled_send_fails_the_email(): void
    {
        foreach ([fn (Provider $p) => $p->update(['is_active' => false]), fn (Provider $p) => $p->delete()] as $change) {
            Queue::fake();
            $email = $this->sent($this->send(['provider' => 'B', 'scheduled_at' => 'in 1 hour']));
            $change(Provider::where('name', 'B')->first());

            $this->travel(2)->hours();
            app()->call([new SendEmailJob($email->id), 'handle']);

            $email->refresh();
            $this->assertSame('failed', $email->status);
            $this->assertStringContainsString('paused or was deleted', $email->failed_reason);
            $this->assertSame([], $this->drivers->sent);
            Provider::where('name', 'B')->update(['is_active' => true]);
        }
    }

    public function test_a_chosen_route_decides_the_order_and_still_falls_back(): void
    {
        $rule = $this->rule('promo', ['C' => [1, 100]]);

        $email = $this->sent($this->send(['route' => 'promo']));
        $this->assertSame(['C', $rule->id], [$email->provider->name, $email->routing_rule_id]);
        $this->assertSame('C', $this->sent($this->send(['route' => (string) $rule->id]))->provider->name);

        $this->drivers->behave('C', 'down');
        $this->assertSame('A', $this->sent($this->send(['route' => 'promo']))->provider->name);
    }

    public function test_an_unknown_or_unusable_choice_is_refused_and_nothing_is_stored(): void
    {
        $this->provider('Paused', ['is_active' => false]);
        $this->provider('Twin');
        $this->provider('Twin');
        $this->rule('off', ['A' => [1, 100]], ['is_active' => false]);

        foreach ([
            ['provider' => 'nope'], ['provider' => 'Paused'], ['provider' => 'Twin'], ['provider' => ['A']], ['provider' => true],
            ['route' => 'nope'], ['route' => 'off'], ['provider' => 'A', 'route' => 'default'],
        ] as $choice) {
            $this->send($choice)->assertStatus(422)->assertJson(['name' => 'validation_error']);
        }
        $this->send(headers: ['X-Provider' => 'nope'])->assertStatus(422);
        $this->assertSame(0, Email::count());

        // The header of existing integrations keeps its behaviour.
        $this->assertSame('A', $this->sent($this->send(headers: ['X-Route' => 'nope']))->provider->name);
    }

    public function test_every_email_of_a_batch_can_choose_its_own(): void
    {
        $mail = ['from' => 'a@acme.test', 'to' => 'user@example.com', 'subject' => 'Hi', 'text' => 'x'];
        $this->withToken($this->token)->postJson('/emails/batch', [$mail + ['provider' => 'B'], $mail])->assertOk();
        $this->assertSame(['B', 'A'], array_column($this->drivers->sent, 0));

        $this->withToken($this->token)->postJson('/emails/batch', [$mail, $mail + ['provider' => 'nope']])->assertStatus(422);
        $this->assertSame(2, Email::count());
    }

    public function test_internal_fields_cannot_be_set_from_outside(): void
    {
        $id = Provider::where('name', 'B')->value('id');
        $email = $this->sent($this->send(['delivery' => ['provider_id' => $id], 'forced_provider_id' => $id]));

        $this->assertNull($email->forced_provider_id);
        $this->assertSame('A', $email->provider->name);
    }

    public function test_the_lists_show_the_choices_without_credentials(): void
    {
        $this->withToken($this->token)->getJson('/providers')->assertStatus(401);
        [, $token] = $this->apiKey('email_access');
        $this->provider('Secret', ['config' => ['host' => 'localhost', 'password' => 'hunter2'], 'is_active' => false]);

        $providers = $this->withToken($token)->getJson('/providers')->assertOk()->assertDontSee('hunter2')->assertDontSee('localhost');
        $this->assertSame([['A', true], ['B', true], ['Secret', false]], array_map(fn ($p) => [$p['name'], $p['available']], $providers->json('data')));
        $this->withToken($token)->getJson('/v1/routes')->assertOk()->assertJsonPath('data.0.providers', ['A', 'B']);
    }

    public function test_a_failed_email_keeps_its_choice_when_retried_unless_another_is_named(): void
    {
        [, $token] = $this->apiKey('email_access');
        $rule = $this->rule('promo', ['C' => [1, 100]], ['conditions' => ['tag' => 'promo']]);
        $retry = function (array $body, Email $email) use ($token) {
            Email::query()->update(['status' => 'failed']);

            return $this->withToken($token)->postJson("/emails/{$email->id}/retry", $body);
        };
        $this->token = $token;
        $email = $this->sent($this->send(['provider' => 'B']));

        $retry([], $email)->assertOk();
        $this->assertSame('B', $email->fresh()->provider->name);

        $retry(['route' => 'promo'], $email)->assertOk();
        $this->assertSame(['C', null, (string) $rule->id], [$email->fresh()->provider->name, $email->fresh()->forced_provider_id, $email->fresh()->forced_route]);
        $this->withToken($token)->getJson("/emails/{$email->id}")->assertJson(['provider' => 'C', 'route' => 'promo']);

        $retry(['provider' => null], $email)->assertOk();
        $this->assertSame(['A', null, null], [$email->fresh()->provider->name, $email->fresh()->forced_provider_id, $email->fresh()->forced_route]);

        // A mistake changes nothing: the email stays failed.
        $retry(['provider' => 'nope'], $email)->assertStatus(422);
        $retry(['provider' => 'A', 'route' => 'promo'], $email)->assertStatus(422);
        $this->assertSame('failed', $email->fresh()->status);
    }

    public function test_the_send_page_offers_routes_and_providers(): void
    {
        $this->provider('Paused', ['is_active' => false]);
        $b = Provider::where('name', 'B')->value('id');
        $this->actingAs($this->owner());
        $page = fn (string $via) => Livewire::test(Compose::class)->set('from', 'a@acme.test')->set('to', 'user@example.com')
            ->set('subject', 'Hi')->set('text', 'x')->set('via', $via)->call('send');

        Livewire::test(Compose::class)->assertSee(['Automatic (routing rules)', 'Route: default', 'Provider: B'])->assertDontSee('Provider: Paused');
        $page("provider:{$b}")->assertHasNoErrors();
        $this->assertSame('B', Email::sole()->provider->name);

        foreach (['provider:'.Provider::where('name', 'Paused')->value('id'), 'provider:999999', 'route:B', 'B'] as $bad) {
            $page($bad)->assertHasErrors('via');
        }
        $this->assertSame(1, Email::count());

        // A name made of digits is never mistaken for an ID.
        $this->provider((string) $b);
        $page("provider:{$b}")->assertHasNoErrors();
        $this->assertSame(2, Email::where('forced_provider_id', $b)->count());
    }

    public function test_a_broadcast_goes_through_the_chosen_provider_only(): void
    {
        [, $token] = $this->apiKey();
        Contact::create(['email' => 'raka@example.com']);
        $create = fn (array $more) => $this->withToken($token)->postJson('/broadcasts', $more + ['segment_id' => 'all', 'from' => 'a@acme.test', 'subject' => 'News', 'text' => 'x']);

        $id = $create(['provider' => 'B'])->assertOk()->json('id');
        $this->withToken($token)->getJson("/broadcasts/{$id}")->assertJson(['provider' => 'B', 'route' => null]);
        $this->drivers->behave('B', 'down');
        $this->withToken($token)->postJson("/broadcasts/{$id}/send")->assertOk();
        $this->assertSame(['B'], array_values(array_unique(array_column($this->drivers->sent, 0))));
        $this->assertSame('failed', Email::sole()->status);

        $rule = $this->rule('promo', ['C' => [1, 100]]);
        $id = $create(['route' => (string) $rule->id])->assertOk()->json('id');
        $this->withToken($token)->getJson("/broadcasts/{$id}")->assertJson(['provider' => null, 'route' => 'promo']);

        $create(['provider' => 'nope'])->assertStatus(422);
        $create(['provider' => 'B', 'route' => 'promo'])->assertStatus(422);
    }
}
