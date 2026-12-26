<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SendsInbound;
use Tests\TestCase;

class MimeParserTest extends TestCase
{
    use RefreshDatabase, SendsInbound;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mailbox('info@uns.test');
    }

    public function test_multipart_charsets_and_encoded_headers(): void
    {
        $email = $this->received($this->fixture('lengkap'));

        $this->assertSame('Siti Nurhaliza ✉', $email->from_name);
        $this->assertSame('siti@pengirim.test', $email->from_email);
        $this->assertSame('Résumé dan foto', $email->subject);
        $this->assertStringContainsString('Café terlampir.', $email->text);
        $this->assertStringContainsString('cid:logo123', $email->html);
        $this->assertSame('Café terlampir.', $email->snippet);
        $this->assertCount(2, $email->to);
        $this->assertStringContainsString('balas@pengirim.test', $email->reply_to[0]);
        $this->assertSame(['nol@pengirim.test', 'satu@pengirim.test'], $email->references);
        $this->assertTrue($email->failedDmarc(), 'the topmost Authentication-Results counts');
    }

    public function test_attachments_never_use_the_senders_path(): void
    {
        $email = $this->received($this->fixture('lengkap'));
        [$logo, $pdf] = $email->attachments->all();

        $this->assertSame(['logo.png', 'image/png', 'logo123'], [$logo->filename, $logo->content_type, $logo->content_id]);
        $this->assertStringNotContainsString('/', $pdf->filename);
        $this->assertSame("inbound-attachments/{$email->id}/1.bin", $pdf->path);
        $this->assertSame('Halo PDF', Storage::disk('local')->get($pdf->path));
    }

    public function test_nul_bytes_and_invalid_utf8_are_removed(): void
    {
        $email = $this->received($this->fixture('nul'));

        $this->assertSame('parsed', $email->status);
        $this->assertStringContainsString('sebelumsesudah', $email->text);
        $this->assertTrue(mb_check_encoding($email->text, 'UTF-8'));
    }

    public function test_garbage_does_not_break_anything(): void
    {
        $email = $this->received($this->fixture('rusak'));

        $this->assertContains($email->status, ['parsed', 'failed']);
        $this->assertNotNull($email->thread_id);
    }

    public function test_hostile_part_counts_are_capped(): void
    {
        $parts = str_repeat("--B\r\nContent-Type: application/octet-stream\r\nContent-Disposition: attachment; filename=a\r\n\r\nx\r\n", 1000);
        $email = $this->received("From: a@b.test\r\nContent-Type: multipart/mixed; boundary=B\r\n\r\n{$parts}--B--\r\n");

        $this->assertSame('parsed', $email->status);
        $this->assertLessThanOrEqual(200, $email->attachments()->count());
    }
}
