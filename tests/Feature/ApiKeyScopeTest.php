<?php

namespace Tests\Feature;

use App\Livewire\ApiKeys;
use App\Models\ApiKey;
use App\Models\Email;
use App\Models\EmailAttempt;
use App\Models\Mailbox;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A key only reaches the emails it sent, so several apps can share one mailroute. */
class ApiKeyScopeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function email(?ApiKey $key, string $status = 'sent', array $attrs = []): Email
    {
        return Email::create([
            'api_key_id' => $key?->id, 'from' => 'a@acme.test', 'to' => ['b@example.com'], 'subject' => 'Hi', 'text' => 'Private text',
            'status' => $status, 'scheduled_at' => $status === 'scheduled' ? now()->addDay() : null, ...$attrs,
        ]);
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: array}> */
    public static function endpoints(): array
    {
        return [
            'get' => ['GET', '', 'sent', []],
            'attempts' => ['GET', '/attempts', 'sent', []],
            'reschedule' => ['PATCH', '', 'scheduled', ['scheduled_at' => 'in 2 hours']],
            'cancel' => ['POST', '/cancel', 'scheduled', []],
            'retry' => ['POST', '/retry', 'failed', []],
        ];
    }

    #[DataProvider('endpoints')]
    public function test_a_key_reaches_its_own_email_and_no_other(string $method, string $path, string $status, array $body): void
    {
        [$first, $firstToken] = $this->apiKey('email_access');
        [$second, $secondToken] = $this->apiKey('full_access');
        $dashboard = $this->email(null, $status);

        foreach ([[$first, $secondToken, $firstToken], [$second, $firstToken, $secondToken]] as [$key, $stranger, $owner]) {
            $email = $this->email($key, $status);
            EmailAttempt::create(['email_id' => $email->id, 'attempt' => 1, 'status' => 'failed', 'error_message' => 'Private error']);

            $refused = $this->withToken($stranger)->json($method, "/emails/{$email->id}{$path}", $body)->assertNotFound();
            $missing = $this->withToken($stranger)->json($method, '/emails/01a2b560-3262-73eb-8fe2-09c757a1b0d2'.$path, $body)->assertNotFound();
            $this->assertSame($missing->json(), $refused->json());
            $this->assertSame($status, $email->fresh()->status);

            $this->withToken($owner)->json($method, "/emails/{$email->id}{$path}", $body)->assertOk();
            $this->withToken($owner)->json($method, "/emails/{$dashboard->id}{$path}", $body)->assertNotFound();
        }

        $this->assertSame($status, $dashboard->fresh()->status);
    }

    public function test_the_list_and_its_cursor_stay_within_the_key(): void
    {
        [$first, $token] = $this->apiKey('email_access');
        [$second] = $this->apiKey('email_access');
        $mine = $this->email($first);
        $other = $this->email($second, attrs: ['subject' => 'Other']);
        $this->email(null);

        $this->assertSame([$mine->id], $this->withToken($token)->getJson('/emails')->assertOk()->json('data.*.id'));

        // An id of another key does nothing, exactly like an id that does not exist.
        $foreign = $this->withToken($token)->getJson("/emails?after={$other->id}")->assertOk()->json();
        $unknown = $this->withToken($token)->getJson('/emails?after=01a2b560-3262-73eb-8fe2-09c757a1b0d2')->assertOk()->json();
        $this->assertSame($unknown, $foreign);
        $this->withToken($token)->getJson('/emails?after=nope')->assertOk();
    }

    public function test_a_key_for_all_emails_sees_everything_but_inbox_replies(): void
    {
        [, $token] = ApiKey::generate('Reporting', 'email_access', true);
        [$other] = $this->apiKey('email_access');
        $visible = [$this->email($other), $this->email(null)];
        $mailbox = Mailbox::create(['address' => 'help@acme.test', 'name' => 'Help']);
        $reply = $this->email(null, 'failed', ['mailbox_id' => $mailbox->id]);

        $ids = $this->withToken($token)->getJson('/emails')->assertOk()->json('data.*.id');
        $this->assertEqualsCanonicalizing(array_column($visible, 'id'), $ids);

        foreach ([['GET', ''], ['GET', '/attempts'], ['POST', '/retry']] as [$method, $path]) {
            $this->withToken($token)->json($method, "/emails/{$reply->id}{$path}")->assertNotFound();
        }
    }

    public function test_existing_keys_follow_the_new_rule(): void
    {
        [$key] = $this->apiKey('full_access');

        $this->assertFalse($key->fresh()->reads_all_emails);
    }

    public function test_only_a_reader_of_content_can_create_a_key_for_all_emails(): void
    {
        $role = Role::create(['name' => 'Keys', 'permissions' => ['manage_api_keys', 'view_emails']]);
        $this->actingAs(User::factory()->create(['role_id' => $role->id]));

        Livewire::test(ApiKeys::class)->call('create')->assertDontSee('Also those sent with other keys')
            ->set('name', 'Sneaky')->set('readsAllEmails', true)->call('save')->assertHasErrors('readsAllEmails');
        $this->assertSame(0, ApiKey::count());

        $role->update(['permissions' => ['manage_api_keys', 'view_emails', 'view_email_content']]);
        $this->actingAs(auth()->user()->fresh());
        Livewire::test(ApiKeys::class)->call('create')->assertSee('Also those sent with other keys')
            ->set('name', 'Reporting')->set('readsAllEmails', true)->call('save')->assertHasNoErrors();
        $this->assertTrue(ApiKey::where('name', 'Reporting')->firstOrFail()->reads_all_emails);

        // Means nothing for a key that cannot read.
        Livewire::test(ApiKeys::class)->call('create')
            ->set('name', 'Sender')->set('readsAllEmails', true)->set('permission', 'sending_access')->call('save')->assertHasNoErrors();
        $this->assertFalse(ApiKey::where('name', 'Sender')->firstOrFail()->reads_all_emails);
    }
}
