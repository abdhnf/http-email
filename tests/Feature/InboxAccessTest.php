<?php

namespace Tests\Feature;

use App\Livewire\Inbox\Index;
use App\Livewire\Inbox\Show;
use App\Livewire\Mailboxes;
use App\Models\Email;
use App\Models\InboundEmail;
use App\Models\Mailbox;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class InboxAccessTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    private User $member;

    private Mailbox $box;

    private InboundEmail $email;

    protected function setUp(): void
    {
        parent::setUp();
        $role = Role::create(['name' => 'Inbox', 'permissions' => ['view_inbox']]);
        $this->member = User::factory()->create(['role_id' => $role->id]);
        $this->box = $this->mailbox('info@uns.test', $this->member);
        $this->email = $this->received($this->fixture('lengkap'));
    }

    /** @return list<string> */
    private function urls(): array
    {
        $id = $this->email->id;

        return [
            "/dashboard/inbox/{$this->email->thread->uuid}",
            "/dashboard/inbox/{$id}/eml",
            "/dashboard/inbox/{$id}/attachments/{$this->email->attachments[1]->id}",
        ];
    }

    public function test_members_can_open_everything(): void
    {
        $this->actingAs($this->member)->get('/dashboard/start')->assertRedirect(route('inbox'));
        $this->get('/dashboard/inbox')->assertOk()->assertSee('Résumé dan foto');
        foreach ($this->urls() as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/dashboard/mailboxes')->assertForbidden();
    }

    public function test_non_members_get_404_even_as_owner(): void
    {
        $this->actingAs($this->owner());

        $this->get('/dashboard/inbox')->assertOk()->assertDontSee('Résumé')->assertSee('You are not in any mailbox yet');
        foreach ($this->urls() as $url) {
            $this->get($url)->assertNotFound();
        }
        Livewire::test(Index::class)->set('search', 'foto')->set('mailbox', (string) $this->box->id)->assertDontSee('Résumé');
    }

    public function test_membership_without_the_permission_is_not_enough(): void
    {
        $viewer = $this->userWithRole('Viewer');
        $this->box->members()->attach($viewer);
        $this->actingAs($viewer);

        foreach (['/dashboard/inbox', ...$this->urls()] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_losing_membership_stops_an_open_page(): void
    {
        $this->actingAs($this->member);
        $page = Livewire::test(Show::class, ['thread' => $this->email->thread->uuid])->assertOk();
        $this->box->members()->detach($this->member);

        $page->call('archive')->assertNotFound();
        $this->assertNull($this->email->fresh()->archived_at);
    }

    public function test_attachments_of_another_email_are_not_reachable(): void
    {
        $other = $this->received($this->fixture('lengkap'));

        $this->actingAs($this->member)->get("/dashboard/inbox/{$this->email->id}/attachments/{$other->attachments[0]->id}")->assertNotFound();
    }

    public function test_downloads_are_never_rendered(): void
    {
        $response = $this->actingAs($this->member)->get($this->urls()[2]);

        $response->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Type', 'application/octet-stream');
        $this->assertStringStartsWith('attachment', $response->headers->get('Content-Disposition'));
    }

    public function test_the_original_downloads_unchanged(): void
    {
        $this->assertSame($this->fixture('lengkap'), $this->actingAs($this->member)->get($this->urls()[1])->streamedContent());
    }

    public function test_folders_follow_the_conversation(): void
    {
        $this->actingAs($this->member);
        $show = fn () => Livewire::test(Show::class, ['thread' => $this->email->thread->uuid]);
        $sees = fn (string $folder) => str_contains(Livewire::withQueryParams(['folder' => $folder])->test(Index::class)->html(), 'Résumé dan foto');
        $where = fn () => array_values(array_filter(['inbox', 'starred', 'archive', 'trash'], $sees));

        $this->assertFalse($this->email->fresh()->is_read);
        $show()->call('toggleStar', $this->email->id);
        $this->assertTrue($this->email->fresh()->is_read);
        $this->assertSame(['inbox', 'starred'], $where());

        $show()->call('archive')->assertRedirect(route('inbox'));
        $this->assertSame(['starred', 'archive'], $where());

        $show()->call('trash');
        $this->assertSame(['trash'], $where());

        // A new answer brings the conversation back, without the trashed message.
        $this->received(str_replace('MIME-Version', "In-Reply-To: <dua@pengirim.test>\r\nMIME-Version", $this->fixture('sederhana')));
        $this->assertSame(['inbox'], $where());
        $show()->assertDontSee('jadwal.pdf')->assertSee('kapan jadwal ujian');

        $show()->call('restore');
        $show()->call('markUnread');
        $this->assertSame(1, InboundEmail::where('is_read', false)->count());
    }

    public function test_search_treats_wildcards_literally(): void
    {
        $this->actingAs($this->member);

        Livewire::test(Index::class)->set('search', 'café')->assertSee('Résumé')->set('search', '%')->assertDontSee('Résumé');
    }

    public function test_received_html_is_shown_without_remote_content(): void
    {
        $this->actingAs($this->member);
        $page = Livewire::test(Show::class, ['thread' => $this->email->thread->uuid]);

        $page->assertSee('img-src data:&quot;', false)->assertSee('data:image/png;base64,', false)->assertSee('Show images')
            ->assertSee('Be careful with this email')
            ->assertSee('sandbox="allow-popups allow-popups-to-escape-sandbox"', false);
        $page->call('showImages', $this->email->id)->assertSee('img-src data: https:&quot;', false)->assertDontSee('Show images');
    }

    public function test_only_open_messages_have_their_body_loaded(): void
    {
        $this->actingAs($this->member);
        $page = Livewire::test(Show::class, ['thread' => $this->email->thread->uuid])->assertSee('jadwal.pdf');

        $page->call('toggle', $this->email->id)->assertDontSee('jadwal.pdf')->assertSee('Café terlampir.');
        $closed = $page->viewData('messages')->first()['email'];
        $this->assertArrayNotHasKey('html', $closed->getAttributes());
        $this->assertArrayNotHasKey('text', $closed->getAttributes());

        $page->set('open', ['bukan-uuid'])->assertOk();
    }

    public function test_reply_from_the_page(): void
    {
        $this->provider('A');
        $this->actingAs($this->member);

        $page = Livewire::test(Show::class, ['thread' => $this->email->thread->uuid])
            ->call('compose', $this->email->id, 'reply')
            ->assertSet('subject', 'Re: Résumé dan foto')
            ->call('send')->assertHasErrors('body')
            ->set('body', '<p> </p>')->call('send')->assertHasErrors('body')
            ->set('body', '<p>Baik.</p>')->set('to', 'bukan-alamat')->call('send')->assertHasErrors('to')
            ->set('to', '"Siti, Tim" <balas@pengirim.test>')->call('send')->assertHasNoErrors()
            ->assertSet('composeFor', null)->assertSee('Baik.');
        $page->call('send');

        $sent = Email::sole();
        $this->assertSame(['"Siti, Tim" <balas@pengirim.test>'], $sent->to);
        $this->assertSame($this->member->id, $sent->sent_by_user_id);

        $this->box->members()->updateExistingPivot($this->member->id, ['can_reply' => false]);
        Livewire::test(Show::class, ['thread' => $this->email->thread->uuid])
            ->assertDontSee('Send reply')->call('compose', $this->email->id, 'reply')->assertForbidden();
    }

    public function test_mailboxes_are_managed_with_full_addresses(): void
    {
        $this->actingAs($this->owner());

        Livewire::test(Mailboxes::class)->call('create')
            ->set('address', 'info')->call('save')->assertHasErrors('address')
            ->set('address', 'info+x@lain.test')->call('save')->assertHasErrors('address')
            ->set('address', 'INFO@uns.test')->call('save')->assertHasErrors('address')
            ->set('address', 'Info@Lain.test')
            ->set("access.{$this->member->id}", 'read')
            ->call('save')->assertHasNoErrors()
            ->assertSee('info@lain.test')->assertSee('(read only)');

        $new = Mailbox::where('address', 'info@lain.test')->sole();
        $this->assertTrue($new->hasMember($this->member));
        $this->assertFalse($new->canReply($this->member));

        Livewire::test(Mailboxes::class)->call('delete', $this->box->id);
        $this->assertNotNull($this->box->fresh(), 'a mailbox with mail is kept');
        Livewire::test(Mailboxes::class)->call('delete', $new->id);
        $this->assertNull($new->fresh());
    }
}
