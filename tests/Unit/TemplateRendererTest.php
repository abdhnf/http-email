<?php

namespace Tests\Unit;

use App\Broadcasts\TemplateRenderer;
use PHPUnit\Framework\TestCase;

class TemplateRendererTest extends TestCase
{
    private TemplateRenderer $renderer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->renderer = new TemplateRenderer;
    }

    public function test_it_fills_known_variables(): void
    {
        $out = $this->renderer->render(
            'Halo {{ name }}',
            '<p>Halo {{name}}, ini untuk {{ custom.company }}</p>',
            'Halo {{ name }}',
            ['name' => 'Raka', 'company' => 'Lumen']
        );

        $this->assertSame('Halo Raka', $out->subject);
        $this->assertSame('<p>Halo Raka, ini untuk Lumen</p>', $out->html);
        $this->assertSame('Halo Raka', $out->text);
        $this->assertSame([], $out->missing);
        $this->assertEqualsCanonicalizing(['name', 'custom.company'], $out->used);
    }

    public function test_unknown_variables_become_empty_and_are_reported(): void
    {
        $out = $this->renderer->render(
            'Halo {{ namee }}',
            null,
            null,
            ['name' => 'Raka']
        );

        $this->assertSame('Halo', trim($out->subject));
        $this->assertSame(['namee'], $out->missing);
    }

    public function test_html_body_is_escaped_but_text_body_is_not(): void
    {
        $variables = ['name' => '<img src=x onerror=alert(1)>'];

        $out = $this->renderer->render('s', '<p>Halo {{ name }}</p>', 'Halo {{ name }}', $variables);

        $this->assertStringNotContainsString('<img', (string) $out->html);
        $this->assertStringContainsString('&lt;img', (string) $out->html);
        $this->assertStringContainsString('<img', (string) $out->text);
    }

    public function test_a_subject_cannot_carry_newlines(): void
    {
        $out = $this->renderer->render(
            "Halo {{ name }}\r\nBcc: victim@example.test",
            null,
            null,
            ['name' => "Raka\r\nBcc: evil@example.test"]
        );

        $this->assertStringNotContainsString("\n", $out->subject);
        $this->assertStringNotContainsString("\r", $out->subject);
    }

    public function test_the_subject_is_capped_at_the_column_length(): void
    {
        $out = $this->renderer->render(str_repeat('a', 1200), null, null, []);

        $this->assertSame(998, mb_strlen($out->subject));
    }

    public function test_it_does_not_evaluate_blade_directives(): void
    {
        $out = $this->renderer->render(
            's',
            '@php echo "boom"; @endphp {{ name }}',
            null,
            ['name' => 'Raka']
        );

        // Blade would have executed (or stripped) the directive; here it survives verbatim.
        $this->assertSame('@php echo "boom"; @endphp Raka', $out->html);
    }

    public function test_variables_are_listed_once_in_order(): void
    {
        $this->assertSame(
            ['name', 'email'],
            $this->renderer->variables('{{ name }} {{ email }} {{ name }}')
        );
    }

    public function test_custom_dot_notation_wins_over_a_literal_key(): void
    {
        $out = $this->renderer->render('s', '{{ custom.company }}', null, ['custom.company' => 'literal', 'company' => 'Lumen']);

        $this->assertSame('literal', $out->html);
    }

    public function test_sample_variables_cover_the_documented_names(): void
    {
        $sample = TemplateRenderer::sampleVariables();

        foreach (['email', 'name', 'broadcast_name', 'unsubscribe_url'] as $key) {
            $this->assertArrayHasKey($key, $sample);
        }
    }
}
