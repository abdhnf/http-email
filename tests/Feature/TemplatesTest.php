<?php

namespace Tests\Feature;

use App\Livewire\Templates\Edit;
use App\Livewire\Templates\Index;
use App\Models\Contact;
use App\Models\Template;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TemplatesTest extends TestCase
{
    use RefreshDatabase;

    private function template(array $attrs = []): Template
    {
        return Template::create(array_merge([
            'name' => 'Newsletter',
            'subject' => 'Halo {{ name }}',
            'html' => '<p>Hai {{ name }} dari {{ broadcast_name }}</p>',
            'text' => 'Hai {{ name }}',
        ], $attrs));
    }

    public function test_permissions_split_read_from_write(): void
    {
        $this->actingAs($this->userWithRole('Viewer'));
        $this->get('/dashboard/templates')->assertForbidden();

        $this->actingAs($this->userWithRole('Developer'));
        $this->get('/dashboard/templates')->assertOk();
        $this->get('/dashboard/templates/create')->assertForbidden();

        $this->actingAs($this->owner());
        $this->get('/dashboard/templates/create')->assertOk();
    }

    public function test_saving_a_template_stores_its_variables(): void
    {
        $this->actingAs($this->owner());

        Livewire::test(Edit::class)
            ->set('name', 'Newsletter November')
            ->set('subject', 'Halo {{ name }}')
            ->set('html', '<p>{{ name }} — {{ custom.kota }}</p>')
            ->set('text', 'Halo {{ name }}')
            ->call('save')
            ->assertHasNoErrors();

        $template = Template::firstOrFail();
        $this->assertSame('Newsletter November', $template->name);
        $this->assertEqualsCanonicalizing(['name', 'custom.kota'], $template->variables);
        $this->assertTrue($template->usesUnsubscribeLink() === false);
    }

    public function test_a_template_name_must_be_unique(): void
    {
        $this->actingAs($this->owner());
        $this->template();

        Livewire::test(Edit::class)
            ->set('name', 'Newsletter')
            ->set('subject', 'Subjek lain')
            ->set('html', '<p>x</p>')
            ->call('save')
            ->assertHasErrors(['name']);
    }

    public function test_editing_loads_the_existing_content(): void
    {
        $this->actingAs($this->owner());
        $template = $this->template();

        Livewire::test(Edit::class, ['template' => $template])
            ->assertSet('name', 'Newsletter')
            ->assertSet('subject', 'Halo {{ name }}')
            ->set('subject', 'Halo {{ name }}, edisi baru')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Halo {{ name }}, edisi baru', $template->fresh()->subject);
    }

    public function test_the_preview_escapes_contact_data(): void
    {
        $this->actingAs($this->owner());
        Contact::create(['email' => 'raka@example.test', 'name' => '<script>alert(1)</script>']);

        $template = $this->template(['html' => '<p>{{ name }}</p>']);

        Livewire::test(Edit::class, ['template' => $template])
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_unknown_variables_are_flagged(): void
    {
        $this->actingAs($this->owner());
        $template = $this->template(['subject' => 'Halo {{ namee }}']);

        Livewire::test(Edit::class, ['template' => $template])
            ->assertViewHas('unknown', fn (array $unknown) => in_array('namee', $unknown, true));
    }

    public function test_inserting_a_variable_goes_to_the_selected_field(): void
    {
        $this->actingAs($this->owner());

        Livewire::test(Edit::class)
            ->set('subject', 'Halo')
            ->call('setTarget', 'subject')
            ->call('insert', 'name')
            ->assertSet('subject', 'Halo {{ name }}')
            ->call('setTarget', 'html')
            ->set('html', '<p>')
            ->call('insert', 'company')
            ->assertSet('html', '<p> {{ company }}')
            ->assertSet('subject', 'Halo {{ name }}');
    }

    public function test_duplicating_and_deleting_from_the_index(): void
    {
        $this->actingAs($this->owner());
        $template = $this->template();

        Livewire::test(Index::class)->call('duplicate', $template->id);

        $this->assertSame(2, Template::count());
        $this->assertStringContainsString('(copy)', Template::orderByDesc('id')->firstOrFail()->name);

        Livewire::test(Index::class)->call('delete', $template->id);
        $this->assertSame(1, Template::count());
    }

    public function test_the_index_lists_templates_with_their_variables(): void
    {
        $this->actingAs($this->owner());
        $this->template();

        $this->get('/dashboard/templates')
            ->assertOk()
            ->assertSee('Newsletter')
            ->assertSee('No unsubscribe link in the body');
    }

    public function test_the_editor_offers_custom_contact_columns(): void
    {
        $this->actingAs($this->owner());
        Contact::create(['email' => 'raka@example.test', 'custom' => ['kota' => 'Bandung']]);
        $template = $this->template();

        Livewire::test(Edit::class, ['template' => $template])
            ->assertViewHas('customKeys', fn (array $keys) => in_array('kota', $keys, true));
    }

    public function test_template_pages_never_leak_php_source(): void
    {
        $this->actingAs($this->owner());
        $template = $this->template();

        foreach (['/dashboard/templates', "/dashboard/templates/{$template->id}/edit"] as $url) {
            $body = $this->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString('<?php', $body, "PHP source leaked on {$url}");
            $this->assertStringNotContainsString('e(variables)', $body, "Blade escape leaked on {$url}");
        }

        $this->get('/dashboard/templates')->assertSee('Subject and body with placeholders', false);
    }

    public function test_a_new_custom_field_is_offered_immediately(): void
    {
        $this->actingAs($this->owner());
        $template = $this->template();

        // Prime the cache with an empty list, the way a first page view would.
        $this->assertSame([], \App\Broadcasts\ContactFields::customKeys());

        Contact::create(['email' => 'raka@example.test', 'custom' => ['kota' => 'Bandung']]);

        $this->assertContains('kota', \App\Broadcasts\ContactFields::customKeys());
        $this->assertContains('kota', Livewire::test(Edit::class, ['template' => $template])->viewData('customKeys'));
    }

    public function test_the_editor_opens_a_full_size_preview(): void
    {
        $this->actingAs($this->owner());

        Livewire::test(Edit::class)
            ->set('name', 'Preview uji')
            ->set('subject', 'Halo {{ name }}')
            ->set('html', '<p>Hai {{ name }}</p>')
            ->call('openPreview')
            ->assertSet('showPreview', true)
            ->assertSee('Preview email');
    }
}
