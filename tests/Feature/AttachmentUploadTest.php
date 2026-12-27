<?php

namespace Tests\Feature;

use App\Livewire\Compose;
use App\Livewire\Inbox\Show;
use App\Models\Email;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class AttachmentUploadTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->provider('A');
        $this->actingAs($this->user = $this->owner());
    }

    private function file(string $name, string $content = 'isi'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    public function test_send_email_delivers_the_attached_files(): void
    {
        Livewire::test(Compose::class)
            ->set('from', 'a@uns.test')->set('to', 'b@luar.test')->set('subject', 'Lampiran')->set('html', '<p>Halo</p>')
            ->set('files', [$this->file('Jadwal Rapat.txt', 'senin')])
            ->set('files', [$this->file('data.csv', "a,b\n1,2")])
            ->assertSee('Jadwal Rapat.txt')->assertSee('data.csv')
            ->call('send')->assertHasNoErrors();

        $email = Email::sole();
        $this->assertSame(['Jadwal Rapat.txt', 'data.csv'], $email->attachments()->orderBy('id')->pluck('filename')->all());
        $first = $email->attachments()->orderBy('id')->first();
        $this->assertSame('senin', Storage::disk('local')->get($first->path));
        $this->assertSame(5, (int) $first->size);
        $this->assertSame('sent', $email->status);
    }

    public function test_a_file_can_be_removed_before_sending(): void
    {
        $page = Livewire::test(Compose::class)->set('files', [$this->file('satu.txt')])->set('files', [$this->file('dua.txt')]);
        $page->call('_removeUpload', 'files', $page->get('files')[0]->getFilename())->assertDontSee('satu.txt')->assertSee('dua.txt');
    }

    public function test_files_over_the_total_limit_and_empty_files_are_refused(): void
    {
        $page = Livewire::test(Compose::class)
            ->set('files', [UploadedFile::fake()->create('besar.bin', 15 * 1024)])->assertHasNoErrors()
            ->set('files', [UploadedFile::fake()->create('lagi.bin', 15 * 1024)])->assertHasErrors('files')->assertSee('lagi.bin was not added');
        $this->assertCount(1, $page->get('files'));

        $page->set('files', [$this->file('kosong.txt', '')])->assertHasErrors('files')->assertSee('kosong.txt is empty');
        $this->assertCount(1, $page->get('files'));
    }

    public function test_a_reply_carries_the_attached_file(): void
    {
        $this->mailbox('info@uns.test', $this->user);
        $email = $this->received($this->fixture('sederhana'));

        Livewire::test(Show::class, ['thread' => $email->thread->uuid])
            ->call('compose', $email->id, 'reply')
            ->set('body', '<p>Terlampir.</p>')
            ->set('files', [$this->file('surat.pdf', '%PDF-1.4 isi')])
            ->call('send')->assertHasNoErrors()
            ->assertSet('files', []);

        $this->assertSame(['surat.pdf'], Email::sole()->attachments->pluck('filename')->all());
    }

    public function test_a_forward_keeps_the_original_attachments_and_adds_the_new_file(): void
    {
        $this->mailbox('info@uns.test', $this->user);
        $email = $this->received($this->fixture('lengkap'));
        $original = $email->attachments()->orderBy('id')->pluck('filename')->all();
        $this->assertNotEmpty($original);

        Livewire::test(Show::class, ['thread' => $email->thread->uuid])
            ->call('compose', $email->id, 'forward')
            ->set('to', 'rekan@luar.test')->set('body', '<p>Tolong dicek.</p>')
            ->set('files', [$this->file('catatan.txt')])
            ->call('send')->assertHasNoErrors();

        $sent = Email::sole()->attachments()->orderBy('id')->get();
        $this->assertSame([...$original, 'catatan.txt'], $sent->pluck('filename')->all());
        $sent->each(fn ($a) => $this->assertTrue(Storage::disk('local')->exists($a->path)));
        $this->assertSame($sent->count(), $sent->pluck('path')->unique()->count());
    }

    public function test_discarding_a_reply_drops_its_files(): void
    {
        $this->mailbox('info@uns.test', $this->user);
        $email = $this->received($this->fixture('sederhana'));

        Livewire::test(Show::class, ['thread' => $email->thread->uuid])
            ->call('compose', $email->id, 'reply')
            ->set('files', [$this->file('salah.txt')])
            ->call('discard')->assertSet('files', []);
    }
}
