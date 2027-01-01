<?php

namespace Tests\Unit;

use App\Inbound\TelegramContent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TelegramContentTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function html(): array
    {
        return [
            'paragraphs and inline formatting' => [
                '<p>Halo <strong>Budi</strong>,</p><p>lihat <a href="https://a.test/?x=1&amp;y=2">ini</a><br>ya</p>',
                '<p>Halo <b>Budi</b>,</p><p>lihat <a href="https://a.test/?x=1&amp;y=2">ini</a><br>ya</p>',
            ],
            'lines and empty lines as Gmail writes them' => [
                '<div dir="ltr">satu<div>dua</div><div><br></div><div>tiga</div></div>',
                '<p>satu<br>dua<br><br>tiga</p>',
            ],
            'nested and numbered lists' => [
                '<ul><li>a<ul><li>b</li></ul></li><li><p>c</p><p>d</p></li></ul><ol start="3"><li>e</li><li>f</li></ol>',
                '<ul><li>a<ul><li>b</li></ul></li><li>c<br>d</li></ul><ol start="3"><li>e</li><li>f</li></ol>',
            ],
            'a table with data stays a table' => [
                '<table border="1"><tr><th>Hari</th><th>Jam</th></tr><tr><td><p>Senin</p></td><td>08.00</td></tr></table>',
                '<table bordered compact><tr><td><b>Hari</b></td><td><b>Jam</b></td></tr><tr><td>Senin</td><td>08.00</td></tr></table>',
            ],
            'a table for layout becomes text' => ['<table><tr><td>a</td><td>b</td></tr><tr><td>c</td></tr></table>', '<p>a<br>b<br>c</p>'],
            'a short quote, nested quotes flattened' => ['<p>x</p><blockquote>y<blockquote>z</blockquote></blockquote>', '<p>x</p><blockquote>y<br><br>z</blockquote>'],
            'what the reader does not see is left out' => [
                '<style>p{}</style><div style="display: none">preview</div><p>a&zwnj;&nbsp;&zwnj;&nbsp;b</p><script>alert(1)</script><img src="https://t.test/p.gif" alt="logo">',
                '<p>a b</p>',
            ],
            'markup from the sender stays text' => ['<p>&lt;b&gt;x&lt;/b&gt; &amp; y</p>', '<p>&lt;b&gt;x&lt;/b&gt; &amp; y</p>'],
            'only web links' => ['<p><a href="javascript:alert(1)">a</a> <a href="tg://user?id=1">b</a></p>', '<p>a b</p>'],
            'plain addresses become links' => ['<p>Buka https://a.test/b.</p>', '<p>Buka <a href="https://a.test/b">https://a.test/b</a>.</p>'],
            'no formatting inside code' => ['<p><code>a <b>b</b></code></p><pre>x  y'."\n".'  z</pre>', '<p><code>a b</code></p><pre>x  y'."\n".'  z</pre>'],
        ];
    }

    #[DataProvider('html')]
    public function test_html_becomes_what_telegram_knows(string $html, string $expected): void
    {
        $this->assertSame($expected, TelegramContent::of($html, 'unused')->rich());
    }

    public function test_plain_text_keeps_its_lines_and_folds_a_long_quote(): void
    {
        $content = TelegramContent::of(null, "Halo,\r\nbaris <dua>\n\nSalam\n> ".implode("\n> ", array_fill(0, 40, 'kalimat lama')));

        $this->assertStringStartsWith('<p>Halo,<br>baris &lt;dua&gt;</p><p>Salam</p><blockquote expandable>kalimat lama<br>', $content->rich());
        $this->assertFalse($content->truncated);
    }

    public function test_html_without_text_falls_back_to_the_plain_part(): void
    {
        $this->assertSame('<p>isi</p>', TelegramContent::of('<img src="https://t.test/a.png">', 'isi')->rich());
        $this->assertTrue(TelegramContent::of('<img src="https://t.test/a.png">', null)->isEmpty());
    }

    public function test_long_mail_is_cut_to_what_telegram_takes(): void
    {
        $long = TelegramContent::of(str_repeat('<p>'.str_repeat('kata 😀 ', 30).'</p>', 3000), null);
        $this->assertTrue($long->truncated);
        $this->assertLessThanOrEqual(30000, mb_strlen(strip_tags($long->rich())));

        $many = TelegramContent::of(str_repeat('<p>a</p>', 3000), null);
        $this->assertTrue($many->truncated);
        $this->assertLessThanOrEqual(400, substr_count($many->rich(), '<p>'));
    }

    public function test_the_simple_form_fits_and_says_when_something_is_missing(): void
    {
        foreach ([str_repeat('<p>'.str_repeat('kata 😀 ', 30).'</p>', 100), '<p>'.str_repeat('kata 😀 ', 2000).'</p>'] as $html) {
            [$text, $cut] = TelegramContent::of($html, null)->basic(3500);
            $this->assertTrue($cut);
            $this->assertNotSame('', $text);
            $this->assertLessThanOrEqual(3500, TelegramContent::units(html_entity_decode(strip_tags($text))));
        }

        [$text, $cut] = TelegramContent::of('<h1>Judul</h1><ul><li>a</li><li>b</li></ul><blockquote>c</blockquote>', null)->basic(3500);
        $this->assertSame(["<b>Judul</b>\n\n• a\n• b\n\n<blockquote expandable>c</blockquote>", false], [$text, $cut]);
    }
}
