<?php

namespace Tests\Feature;

use App\Livewire\Broadcasts\Index as Broadcasts;
use App\Livewire\Contacts\Index as Contacts;
use App\Livewire\Emails\Index as Emails;
use App\Livewire\Templates\Index as Templates;
use App\Models\Contact;
use App\Models\Email;
use App\Models\Template;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Behaviour every dashboard page promises: keyboard access, linked errors, honest empty states. */
class InterfaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_form_error_is_linked_to_its_field(): void
    {
        $this->actingAs($this->owner());

        Livewire::test(Contacts::class)->call('create')
            ->assertDontSeeHtml('aria-invalid="true"')
            ->set('form.email', 'not-an-address')->call('save')
            ->assertSeeHtml('aria-invalid="true" aria-describedby="err-form-email"')
            ->assertSeeHtml('id="err-form-email" role="alert"');
    }

    public function test_an_email_can_be_opened_without_a_mouse(): void
    {
        $this->actingAs($this->owner());
        $email = Email::create(['from' => 'a@b.test', 'to' => ['c@d.test'], 'subject' => 'S', 'html' => '<p>x</p>', 'status' => 'sent']);

        Livewire::test(Emails::class)
            ->assertSeeHtml('<button type="button" wire:click.stop="open(\''.$email->id.'\')"');
    }

    public function test_a_search_without_results_does_not_claim_the_page_is_empty(): void
    {
        $this->actingAs($this->owner());

        Livewire::test(Contacts::class)->assertSee('No contacts yet');
        Livewire::test(Templates::class)->assertSee('No templates yet');

        Contact::create(['email' => 'raka@example.com']);
        Template::create(['name' => 'News', 'subject' => 'S', 'html' => '<p>x</p>']);

        Livewire::test(Contacts::class)->set('search', 'zzz')->assertSee('No contacts match')->assertDontSee('No contacts yet');
        Livewire::test(Templates::class)->set('search', 'zzz')->assertSee('No templates match')->assertDontSee('No templates yet');
        // Filtering a page that really is empty still says so.
        Livewire::test(Broadcasts::class)->set('search', 'zzz')->assertSee('No broadcasts yet');
    }

    public function test_pages_offer_a_skip_link_and_their_own_title(): void
    {
        $this->actingAs($this->owner());
        $template = Template::create(['name' => 'News', 'subject' => 'S', 'html' => '<p>x</p>']);

        $this->get('/dashboard/templates/create')->assertOk()
            ->assertSee('<title>New template', false)->assertSee('href="#content"', false)->assertSee('id="content"', false);
        $this->get(route('templates.edit', $template))->assertOk()->assertSee('<title>Edit template', false);
    }

    public function test_an_unknown_address_gets_a_page_that_leads_back(): void
    {
        $this->get('/dashboard/nothing-here')->assertNotFound()->assertSee('Page not found')->assertSee('Back to the dashboard');
        // Recipients have no dashboard to go back to.
        $this->get('/u/unknown-token')->assertNotFound()->assertSee('Tautan tidak berlaku')->assertDontSee('dashboard/start');
    }
}
