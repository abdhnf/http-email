<?php

namespace Tests\Feature;

use App\Models\Broadcast;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Template;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_builds_an_audience_and_a_finished_campaign(): void
    {
        $this->seed(DemoSeeder::class);

        $this->assertGreaterThan(5, Contact::count());
        $this->assertSame(3, ContactList::count());
        $this->assertSame(2, Template::count());
        $this->assertSame(2, Broadcast::count());

        $completed = Broadcast::where('status', 'completed')->firstOrFail();

        $this->assertGreaterThan(0, $completed->total);
        $this->assertSame($completed->total, $completed->sent + $completed->failed + $completed->skipped);
        $this->assertGreaterThan(0, $completed->sent);
        $this->assertSame($completed->total, $completed->recipients()->count());
        $this->assertNotNull($completed->finished_at);
    }

    public function test_it_refuses_to_run_against_the_public_schema(): void
    {
        config(['database.connections.pgsql.search_path' => 'public']);

        $this->expectException(\RuntimeException::class);

        $this->seed(DemoSeeder::class);
    }
}
