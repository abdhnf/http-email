<?php

namespace App\Http\Controllers\Api;

use App\Models\ContactList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Segments are the contact lists of the dashboard, under the name Resend uses. */
class SegmentController extends ResourceController
{
    public function index(Request $request): JsonResponse
    {
        return $this->page($request, ContactList::withCount('contacts'), $this->present(...));
    }

    public function store(Request $request): JsonResponse
    {
        $data = Validator::make($this->body($request), [
            'name' => ['required', 'string', 'max:80', 'unique:contact_lists,name'],
            'description' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $segment = ContactList::create(['name' => trim($data['name']), 'description' => $data['description'] ?? null]);

        return response()->json(['object' => 'segment', 'id' => (string) $segment->id, 'name' => $segment->name]);
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->present($this->segment($id)->loadCount('contacts')));
    }

    public function destroy(string $id): JsonResponse
    {
        $segment = $this->segment($id);
        $segment->delete();

        return response()->json(['object' => 'segment', 'id' => (string) $segment->id, 'deleted' => true]);
    }

    private function present(ContactList $s): array
    {
        return [
            'object' => 'segment',
            'id' => (string) $s->id,
            'name' => $s->name,
            'description' => $s->description,
            'contacts' => $s->contacts_count,
            'created_at' => $this->time($s->created_at),
        ];
    }
}
