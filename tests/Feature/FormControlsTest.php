<?php

namespace Tests\Feature;

use App\Livewire\Compose;
use App\Livewire\Contacts;
use App\Models\Role;
use App\Models\RoutingRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

class FormControlsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role_id' => Role::where('name', 'Owner')->value('id')]));
    }

    /** With wire:navigate the browser opened the address of the file instead of saving it. */
    public function test_download_links_are_not_handled_as_page_visits(): void
    {
        $pages = [
            route('contacts') => [route('contacts.template'), route('contacts.template.csv')],
            route('contacts.import') => [route('contacts.template')],
        ];

        foreach ($pages as $page => $files) {
            $html = $this->get($page)->assertOk()->getContent();
            foreach ($files as $file) {
                preg_match_all('/<a href="'.preg_quote($file, '/').'"[^>]*>/', $html, $links);
                $this->assertNotEmpty($links[0], "$page has no link to $file");
                foreach ($links[0] as $link) {
                    $this->assertStringNotContainsString('wire:navigate', $link);
                }
            }
        }
    }

    public function test_the_select_shows_the_current_value_and_marks_it(): void
    {
        $id = RoutingRule::create(['name' => 'Newsletters', 'strategy' => 'failover', 'conditions' => [], 'is_active' => true, 'position' => 1])->id;

        Livewire::test(Compose::class)
            ->assertSeeHtml('data-value="" aria-selected="true"')
            ->set('via', "route:{$id}")
            ->assertSeeHtml('data-value="route:'.$id.'" aria-selected="true"')
            ->assertSeeHtml('data-value="" aria-selected="false"');
    }

    public function test_a_field_with_an_error_points_to_its_message(): void
    {
        Livewire::test(Contacts\Index::class)
            ->set('selected', ['1'])
            ->call('bulkAddToList')
            ->assertHasErrors('bulkListId')
            ->assertSeeHtml('aria-describedby="err-bulklistid"');
    }

    /** They look different in every browser; resources/views/components/ui has one for each. */
    public function test_the_dashboard_uses_no_native_pickers(): void
    {
        foreach (File::allFiles(resource_path('views/livewire')) as $view) {
            $this->assertDoesNotMatchRegularExpression(
                '/<select\b|<datalist\b|type="(date|time|datetime-local|number)"/',
                $view->getContents(),
                $view->getRelativePathname(),
            );
        }
    }
}
