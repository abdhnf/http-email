<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContactList;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** What the template, contact, segment and broadcast endpoints share: cursor lists, lookups and bodies. */
abstract class ResourceController extends Controller
{
    /** One page, newest first. `after` is the id of the last record the caller has. */
    protected function page(Request $request, Builder $query, callable $present): JsonResponse
    {
        $limit = min(100, max(1, (int) $request->query('limit', 20)));

        if (filled($after = $request->query('after'))) {
            $cursor = is_string($after) ? $this->byId($query->getModel()->newQuery(), $after) : null;
            if ($cursor === null) {
                $this->fail('after', 'Invalid `after`. It must be the `id` of a record in this list.');
            }
            $query->whereRaw('(created_at, id) < (?, ?)', [$cursor->getRawOriginal('created_at'), $cursor->getKey()]);
        }

        $rows = $query->orderByDesc('created_at')->orderByDesc('id')->limit($limit + 1)->get();

        return response()->json([
            'object' => 'list',
            'has_more' => $rows->count() > $limit,
            'data' => $rows->take($limit)->map($present)->values(),
        ]);
    }

    /** Null for an id of the wrong shape, which Postgres would otherwise answer with an error. */
    protected function byId(Builder $query, string $id): ?Model
    {
        $valid = $query->getModel()->getKeyType() === 'int'
            ? ctype_digit($id) && strlen($id) <= 18
            : preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $id) === 1;

        return $valid ? $query->find($id) : null;
    }

    protected function segment(string $id): ContactList
    {
        return $this->byId(ContactList::query(), $id) ?? abort(404, 'Segment not found');
    }

    /** The JSON object in the request. */
    protected function body(Request $request): array
    {
        $body = $request->json()->all();
        if ($body !== [] && array_is_list($body)) {
            $this->fail('body', 'The request body must be a JSON object.');
        }

        return $body;
    }

    protected function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /** Same notation as the email endpoints. */
    protected function time(?\DateTimeInterface $at): ?string
    {
        return $at?->format('Y-m-d H:i:s.uP');
    }
}
