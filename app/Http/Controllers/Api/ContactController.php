<?php

namespace App\Http\Controllers\Api;

use App\Models\Contact;
use App\Models\ContactList;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Contacts can be addressed by id or by email, as in Resend. */
class ContactController extends ResourceController
{
    private const MAX_PROPERTIES = 50;

    public function index(Request $request): JsonResponse
    {
        $query = Contact::query();

        if (filled($status = $request->query('status'))) {
            if (! in_array($status, Contact::STATUSES, true)) {
                $this->fail('status', 'Invalid `status`. Use one of: '.implode(', ', Contact::STATUSES).'.');
            }
            $query->where('status', $status);
        }
        if (filled($segment = $request->query('segment_id'))) {
            $id = $this->segment(is_string($segment) ? $segment : '')->id;
            $query->whereHas('lists', fn ($q) => $q->where('contact_lists.id', $id));
        }

        return $this->page($request, $query, $this->present(...));
    }

    /** Creates the contact, or updates the one that already has this address. */
    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($this->body($request));

        try {
            $contact = $this->upsert($data);
        } catch (UniqueConstraintViolationException) {
            // Another request created the same address in between; this one now updates it.
            $contact = $this->upsert($data);
        }

        return response()->json(['object' => 'contact', 'id' => (string) $contact->id]);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->present($this->find($id)));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $contact = $this->find($id);
        $data = $this->validated($this->body($request), $contact);

        DB::transaction(function () use ($contact, $data) {
            $this->fill($contact, $data)->save();
            if (isset($data['unsubscribed'])) {
                $data['unsubscribed'] ? $contact->unsubscribe() : $this->resubscribe($contact);
            }
        });

        return response()->json(['object' => 'contact', 'id' => (string) $contact->id]);
    }

    public function destroy(string $id): JsonResponse
    {
        $contact = $this->find($id);
        $contact->delete();

        return response()->json(['object' => 'contact', 'id' => (string) $contact->id, 'deleted' => true]);
    }

    public function segments(string $id): JsonResponse
    {
        $segments = $this->find($id)->lists()->orderBy('name')->get();

        return response()->json([
            'object' => 'list',
            'data' => $segments->map(fn (ContactList $s) => ['object' => 'segment', 'id' => (string) $s->id, 'name' => $s->name]),
        ]);
    }

    public function addSegment(string $id, string $segment): JsonResponse
    {
        $contact = $this->find($id);
        $list = $this->segment($segment);
        $contact->lists()->syncWithoutDetaching([$list->id]);

        return response()->json(['object' => 'segment', 'id' => (string) $list->id]);
    }

    public function removeSegment(string $id, string $segment): JsonResponse
    {
        $contact = $this->find($id);
        $list = $this->segment($segment);
        $contact->lists()->detach($list->id);

        return response()->json(['object' => 'segment', 'id' => (string) $list->id, 'deleted' => true]);
    }

    private function upsert(array $data): Contact
    {
        return DB::transaction(function () use ($data) {
            $contact = Contact::where('email', $data['email'])->first() ?? new Contact(['email' => $data['email'], 'source' => 'api']);
            $this->fill($contact, $data)->save();

            // Signup forms send "unsubscribed": false for everyone. That must not bring back somebody who
            // opted out earlier; only an explicit PATCH does.
            if ($data['unsubscribed'] ?? false) {
                $contact->unsubscribe();
            }
            if ($data['segments'] ?? []) {
                $contact->lists()->syncWithoutDetaching($data['segments']);
            }

            return $contact;
        });
    }

    private function resubscribe(Contact $contact): void
    {
        if (! $contact->isSubscribed()) {
            $contact->resubscribe();
        }
    }

    /** `name` wins over first_name and last_name, which are joined because one name is stored. */
    private function fill(Contact $contact, array $data): Contact
    {
        if (isset($data['email'])) {
            $contact->email = $data['email'];
        }

        if (array_key_exists('name', $data)) {
            $contact->name = trim((string) $data['name']) ?: null;
        } elseif (array_key_exists('first_name', $data) || array_key_exists('last_name', $data)) {
            [$first, $last] = $this->splitName($contact->name);
            $contact->name = trim(trim((string) ($data['first_name'] ?? (array_key_exists('first_name', $data) ? '' : $first))).' '
                .trim((string) ($data['last_name'] ?? (array_key_exists('last_name', $data) ? '' : $last)))) ?: null;
        }

        if (isset($data['properties'])) {
            $custom = array_filter(array_merge($contact->custom ?? [], $data['properties']), fn ($value) => $value !== null);
            if (count($custom) > self::MAX_PROPERTIES) {
                $this->fail('properties', 'A contact can have at most '.self::MAX_PROPERTIES.' properties.');
            }
            $contact->custom = $custom === [] ? null : $custom;
        }

        return $contact;
    }

    private function validated(array $body, ?Contact $contact = null): array
    {
        if (is_string($body['email'] ?? null)) {
            $body['email'] = Contact::normalizeEmail($body['email']);
        }

        // Accepts Resend's [{"id": "1"}] as well as ["1"].
        if (is_array($body['segments'] ?? null)) {
            $body['segments'] = array_map(fn ($s) => is_array($s) ? ($s['id'] ?? null) : $s, array_values($body['segments']));
        }

        $data = Validator::make($body, [
            'email' => [$contact ? 'sometimes' : 'required', 'required', 'string', 'email', 'max:320', ...($contact ? [Rule::unique('contacts', 'email')->ignore($contact->id)] : [])],
            'name' => ['nullable', 'string', 'max:255'],
            'first_name' => ['nullable', 'string', 'max:120'],
            'last_name' => ['nullable', 'string', 'max:120'],
            'unsubscribed' => ['nullable', 'boolean'],
            'properties' => ['nullable', 'array'],
            'segments' => ['nullable', 'array', 'max:100'],
        ])->validate();

        if (isset($data['properties'])) {
            $data['properties'] = $this->properties($data['properties']);
        }
        if ($contact === null && isset($data['segments'])) {
            $data['segments'] = array_map(fn ($id) => $this->segment(is_scalar($id) ? (string) $id : '')->id, $data['segments']);
        }

        return $data;
    }

    /** @return array<string, ?string> null removes the property */
    private function properties(array $properties): array
    {
        $out = [];
        foreach ($properties as $name => $value) {
            $key = Contact::customKey((string) $name);
            if ($key === '' || is_int($name)) {
                $this->fail('properties', 'Invalid `properties` field. It must be an object with names such as "city".');
            }
            if (in_array($key, ['email', 'name'], true)) {
                $this->fail('properties', "\"{$key}\" is already a standard field.");
            }
            if ($value !== null && ! is_scalar($value)) {
                $this->fail('properties', "The property \"{$key}\" must be text or a number.");
            }
            $out[$key] = $value === null ? null : mb_substr(is_bool($value) ? ($value ? 'true' : 'false') : (string) $value, 0, 1000);
        }

        return $out;
    }

    /** @return array{0: ?string, 1: ?string} */
    private function splitName(?string $name): array
    {
        $parts = preg_split('/\s+/', trim((string) $name), 2) ?: [];

        return [($parts[0] ?? '') ?: null, $parts[1] ?? null];
    }

    private function present(Contact $c): array
    {
        [$first, $last] = $this->splitName($c->name);

        return [
            'object' => 'contact',
            'id' => (string) $c->id,
            'email' => $c->email,
            'name' => $c->name,
            'first_name' => $first,
            'last_name' => $last,
            'unsubscribed' => ! $c->isSubscribed(),
            'status' => $c->status,
            'properties' => (object) ($c->custom ?? []),
            'created_at' => $this->time($c->created_at),
        ];
    }

    private function find(string $id): Contact
    {
        $contact = str_contains($id, '@')
            ? Contact::where('email', Contact::normalizeEmail($id))->first()
            : $this->byId(Contact::query(), $id);

        return $contact ?? abort(404, 'Contact not found');
    }
}
