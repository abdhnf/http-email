<?php

namespace Tests\Feature;

use App\Http\ApiReference;
use App\Models\ApiKey;
use App\Models\Broadcast;
use App\Models\Contact;
use App\Models\ContactList;
use App\Models\Email;
use App\Models\Provider;
use App\Models\RoutingRule;
use App\Models\Template;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** The docs page is only useful while it describes the API that is really there. */
class ApiReferenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_route_is_documented_with_the_key_it_needs(): void
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            $key = collect($route->gatherMiddleware())->first(fn ($m) => is_string($m) && str_starts_with($m, 'api.key'));
            if ($key === null || str_starts_with($route->uri(), 'v1/')) {
                continue;
            }
            $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
            $routes["{$method} /{$route->uri()}"] = ['api.key' => 'send', 'api.key:read' => 'read', 'api.key:full' => 'full'][$key];
        }

        $documented = collect(ApiReference::groups())->flatMap(fn ($g) => $g['endpoints'])
            ->mapWithKeys(fn ($e) => ["{$e['method']} {$e['path']}" => $e['key']])->all();

        ksort($routes);
        ksort($documented);
        $this->assertSame($routes, $documented);
    }

    /** Sends every example from the docs and compares the answer with the documented one. */
    public function test_every_example_works_and_answers_as_documented(): void
    {
        [, $token] = $this->apiKey();

        foreach (ApiReference::groups() as $group) {
            $requests = collect($group['endpoints'])->flatMap(fn ($e) => [$e, ...array_map(fn ($example) => ['example' => $example] + $e, array_values($e['variants'] ?? []))]);
            foreach ($requests as $endpoint) {
                Queue::fake();
                $name = "{$endpoint['method']} {$endpoint['path']} ".json_encode($endpoint['example'] ?? null);
                [$path, $example] = $this->prepare($endpoint);

                $response = $this->withToken($token)->json($endpoint['method'], $path, $example);

                $this->assertSame(200, $response->status(), $name.': '.$response->content());
                $this->assertSame($this->shape($endpoint['response']), $this->shape($response->json()), $name);
                Broadcast::query()->delete();
                Contact::query()->delete();
                ContactList::query()->delete();
                Template::query()->delete();
                RoutingRule::query()->delete();
                Provider::query()->delete();
            }
        }
    }

    public function test_the_docs_page_and_the_openapi_file_list_every_endpoint(): void
    {
        $this->actingAs($this->userWithRole('Viewer'));

        $page = $this->get('/dashboard/docs')->assertOk();
        $spec = $this->get('/dashboard/docs/openapi.json')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="mailroute-openapi.json"')->json();

        $ids = [];
        foreach (ApiReference::groups() as $group) {
            foreach ($group['endpoints'] as $endpoint) {
                $page->assertSee($endpoint['summary']);
                $ids[] = $spec['paths'][$endpoint['path']][strtolower($endpoint['method'])]['operationId'];
            }
        }
        $this->assertSame($ids, array_unique($ids));
    }

    public function test_the_openapi_file_needs_a_session(): void
    {
        $this->get('/dashboard/docs/openapi.json')->assertRedirect('/login');
    }

    /** Creates the records the example talks about and puts their real ids in place. */
    private function prepare(array $endpoint): array
    {
        $this->provider('Resend');
        $this->rule('transactional', ['Resend' => [1, 100]]);
        $segment = ContactList::create(['name' => 'Newsletter']);
        $contact = Contact::create(['email' => 'raka@example.com', 'name' => 'Raka Pratama', 'custom' => ['city' => 'Solo']]);
        $contact->lists()->attach($segment);
        $template = Template::create(['name' => 'order-shipped', 'subject' => 'Order {{ order }}', 'html' => '<p>{{ name }}</p>']);

        $action = str_replace('/broadcasts/{id}/', '', $endpoint['path']);
        $broadcast = Broadcast::create(['name' => 'News', 'subject' => 'News', 'html' => 'x', 'from' => 'a@acme.test', 'contact_list_id' => $segment->id,
            'status' => ['pause' => 'running', 'resume' => 'paused'][$action] ?? 'draft']);
        $email = Email::create(['api_key_id' => ApiKey::value('id'), 'from' => 'a@acme.test', 'to' => ['user@example.com'], 'subject' => 'Hello', 'html' => 'x',
            'status' => str_ends_with($endpoint['path'], '/retry') ? 'failed' : 'scheduled', 'scheduled_at' => now()->addHour()]);
        $email->attemptLogs()->create(['status' => 'failed', 'error_code' => '503']);

        $id = ['emails' => $email->id, 'templates' => $template->id, 'contacts' => 'raka@example.com', 'segments' => $segment->id, 'broadcasts' => $broadcast->id][explode('/', $endpoint['path'])[1]] ?? '';

        $example = $endpoint['example'] ?? [];
        if (isset($example['segment_id'])) {
            $example['segment_id'] = (string) $segment->id;
        }
        if (isset($example['segments'])) {
            $example['segments'] = [(string) $segment->id];
        }

        return [strtr($endpoint['path'], ['{id}' => $id, '{segment}' => $segment->id]), $example];
    }

    /** Field names of the answer; of a list, those of its first record. */
    private function shape(array $value): array
    {
        $keys = array_keys($value);
        sort($keys);
        $first = $value['data'][0] ?? null;

        return $first === null ? $keys : [$keys, $this->shape($first)];
    }
}
