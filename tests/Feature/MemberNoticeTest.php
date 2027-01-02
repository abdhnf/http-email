<?php

namespace Tests\Feature;

use App\Inbound\Telegram;
use App\Livewire\Inbox\Index;
use App\Livewire\Mailboxes;
use App\Livewire\Mini\Inbox;
use App\Livewire\Mini\Members;
use App\Models\Mailbox;
use App\Models\MemberNotice;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\SendsInbound;
use Tests\TestCase;

/** Whoever manages mailboxes can add themself to any of them, but not without its members hearing about it. */
class MemberNoticeTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    private User $budi;

    private User $sari;

    private User $andi;

    private Mailbox $box;

    protected function setUp(): void
    {
        parent::setUp();
        $inbox = Role::create(['name' => 'Inbox', 'permissions' => ['view_inbox']])->id;
        $manager = Role::create(['name' => 'Manager', 'permissions' => ['view_inbox', 'manage_mailboxes']])->id;
        $this->budi = User::factory()->create(['name' => 'Budi', 'role_id' => $inbox]);
        $this->sari = User::factory()->create(['name' => 'Sari', 'role_id' => $inbox]);
        $this->andi = User::factory()->create(['name' => 'Andi', 'role_id' => $manager]);
        $this->box = $this->mailbox('keuangan@uns.test', $this->budi);
        $this->box->members()->attach($this->sari, ['can_reply' => false]);
    }

    /** @param array<int, string> $access */
    private function change(array $access, ?User $actor = null): void
    {
        $page = Livewire::actingAs($actor ?? $this->andi)->test(Mailboxes::class)->call('edit', $this->box->id);
        foreach ($access as $id => $level) {
            $page->set("access.{$id}", $level);
        }
        $page->call('save')->assertHasNoErrors();
    }

    /** @return list<string> */
    private function told(User $user): array
    {
        return MemberNotice::where('user_id', $user->id)->orderBy('id')->get()->map->sentence()->all();
    }

    public function test_members_hear_about_a_manager_who_lets_themself_in_and_out(): void
    {
        $this->change([$this->andi->id => 'read']);
        $this->change([$this->andi->id => 'none']);

        $sentence = 'Andi added themself to keuangan@uns.test and can read its mail.';
        $this->assertSame([$sentence], $this->told($this->budi));
        $this->assertSame([$sentence], $this->told($this->sari));
        $this->assertSame([], $this->told($this->andi));

        foreach ([Index::class, Inbox::class] as $page) {
            Livewire::actingAs($this->budi)->test($page)->assertSee($sentence);
            Livewire::actingAs($this->andi)->test($page)->assertDontSee($sentence);
        }
        // The list beside a conversation does not repeat it.
        Livewire::actingAs($this->budi)->test(Inbox::class, ['aside' => true])->assertDontSee($sentence);
    }

    public function test_emptying_the_mailbox_first_does_not_help(): void
    {
        $this->change([$this->budi->id => 'none', $this->sari->id => 'none']);
        $this->change([$this->andi->id => 'reply']);
        $this->change([$this->andi->id => 'none', $this->budi->id => 'reply', $this->sari->id => 'read']);
        $this->assertSame(['Andi removed you from keuangan@uns.test.'], $this->told($this->budi));

        // Shown without any mailbox as well. All in one step, they hear both.
        $this->change([$this->budi->id => 'none', $this->sari->id => 'none', $this->andi->id => 'reply']);
        $this->assertSame(['Andi removed you from keuangan@uns.test.', 'Andi removed you from keuangan@uns.test.', 'Andi added themself to keuangan@uns.test and can read its mail.'], $this->told($this->sari));
        foreach ([Index::class, Inbox::class] as $page) {
            Livewire::actingAs($this->sari)->test($page)->assertSee('You are not in any mailbox yet')->assertSee('Andi removed you from');
        }
    }

    public function test_the_mini_app_tells_them_too(): void
    {
        $dewi = User::factory()->create(['name' => 'Dewi', 'role_id' => $this->budi->role_id]);
        Livewire::actingAs($this->andi)->test(Members::class, ['mailbox' => $this->box->id])
            ->set("access.{$dewi->id}", 'read')->call('save')->assertHasNoErrors();

        $this->assertSame(['Andi added Dewi to keuangan@uns.test, who can now read its mail.'], $this->told($this->budi));
        $this->assertSame([], $this->told($dewi));
    }

    public function test_other_changes_are_not_announced(): void
    {
        $this->change([$this->sari->id => 'reply']);
        $this->change([]);
        $this->box->members()->attach($this->andi, ['can_reply' => true]);
        $this->change([$this->andi->id => 'none']);
        Livewire::actingAs($this->andi)->test(Mailboxes::class)->call('create')
            ->set('address', 'baru@uns.test')->set("access.{$this->budi->id}", 'reply')->call('save')->assertHasNoErrors();

        $this->assertSame(0, MemberNotice::count());
    }

    /** @param array<string, mixed> $fields */
    private function telegram(array $fields): void
    {
        $page = Livewire::actingAs($this->andi)->test(Mailboxes::class)->call('edit', $this->box->id);
        foreach ($fields as $name => $value) {
            $page->set($name, $value);
        }
        $page->call('save')->assertHasNoErrors();
    }

    public function test_members_hear_about_mail_going_to_another_telegram_chat(): void
    {
        $text = 'Andi set up Telegram for keuangan@uns.test: new mail goes to chat -1009, with its text.';
        $this->telegram(['telegram_chat_id' => '-1009']);
        $this->assertSame([$text], $this->told($this->budi));
        $this->assertSame([$text], $this->told($this->sari));

        // Less than before, or the same group: nothing to tell.
        $this->telegram(['telegram_content' => false]);
        $this->telegram(['telegram_topic_id' => '7']);
        $this->telegram(['display_name' => 'Keuangan']);
        $this->assertCount(1, $this->told($this->budi));

        $this->telegram(['telegram_chat_id' => '-1008']);
        $this->telegram(['telegram_content' => true]);
        $this->telegram(['telegram_chat_id' => '', 'telegram_topic_id' => '']);
        $this->assertSame([
            $text,
            'Andi set up Telegram for keuangan@uns.test: the sender and subject of new mail go to chat -1008.',
            'Andi set up Telegram for keuangan@uns.test: new mail goes to chat -1008, with its text.',
        ], $this->told($this->budi));
        Livewire::actingAs($this->budi)->test(Index::class)->assertSee($text);
    }

    public function test_telegram_for_members_removed_in_the_same_step_and_for_the_manager(): void
    {
        $this->box->members()->attach($this->andi, ['can_reply' => true]);
        $this->telegram(['telegram_chat_id' => '-1009', "access.{$this->budi->id}" => 'none']);

        $this->assertSame(['Andi set up Telegram for keuangan@uns.test: new mail goes to chat -1009, with its text.', 'Andi removed you from keuangan@uns.test.'], $this->told($this->budi));
        $this->assertSame([], $this->told($this->andi));
    }

    public function test_creating_a_topic_in_another_chat_is_told_at_once(): void
    {
        Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_thread_id' => 77]])]);
        Telegram::storeToken('123:abc');
        $form = Livewire::actingAs($this->andi)->test(Mailboxes::class)->call('edit', $this->box->id)->set('telegram_chat_id', '-1009')
            ->call('createTopic')->assertSee('created and saved');
        $this->assertCount(1, $this->told($this->budi));

        // Saving the form afterwards does not repeat it.
        $form->call('save')->assertHasNoErrors();
        $this->assertCount(1, $this->told($this->budi));
    }

    public function test_dismissing_covers_only_what_was_shown_and_only_ones_own(): void
    {
        $this->change([$this->andi->id => 'read']);
        $page = Livewire::actingAs($this->budi)->test(Index::class)->assertSee('Andi added themself');
        $shown = MemberNotice::where('user_id', $this->budi->id)->max('id');
        $this->change([$this->andi->id => 'none']);
        $this->change([$this->andi->id => 'read']);

        $this->actingAs($this->budi);
        $page->call('dismissNotices', $shown);
        $this->assertCount(1, $this->told($this->budi));
        $this->assertCount(2, $this->told($this->sari));

        $page->call('dismissNotices', PHP_INT_MAX)->assertDontSee('Andi added themself');
        $this->assertCount(2, $this->told($this->sari));
    }

    public function test_it_outlives_the_account_that_was_added(): void
    {
        $this->change([$this->andi->id => 'read']);
        $this->andi->delete();

        Livewire::actingAs($this->budi)->test(Index::class)->assertSee('Andi added themself to keuangan@uns.test');
    }
}
