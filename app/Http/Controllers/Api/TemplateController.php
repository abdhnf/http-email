<?php

namespace App\Http\Controllers\Api;

use App\Models\Template;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class TemplateController extends ResourceController
{
    public function index(Request $request): JsonResponse
    {
        return $this->page($request, Template::query(), fn (Template $t) => $this->present($t, false));
    }

    public function store(Request $request): JsonResponse
    {
        return $this->save(new Template(['channel' => 'email']), $this->body($request));
    }

    public function show(string $id): JsonResponse
    {
        return response()->json($this->present($this->find($id)));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        return $this->save($this->find($id), $this->body($request));
    }

    public function duplicate(string $id): JsonResponse
    {
        return response()->json(['object' => 'template', 'id' => (string) $this->find($id)->copy()->id]);
    }

    public function destroy(string $id): JsonResponse
    {
        $template = $this->find($id);
        $template->delete();

        return response()->json(['object' => 'template', 'id' => (string) $template->id, 'deleted' => true]);
    }

    /** Validates the template as it will be stored, so a partial update cannot leave it without a body. */
    private function save(Template $template, array $body): JsonResponse
    {
        $fields = ['name', 'subject', 'html', 'text'];
        $data = array_merge($template->only($fields), array_intersect_key($body, array_flip($fields)));
        $data = array_map(fn ($value) => is_string($value) && trim($value) === '' ? null : $value, $data);

        Validator::make($data, [
            'name' => ['required', 'string', 'max:120', Rule::unique('templates', 'name')->ignore($template->id)],
            'subject' => ['required', 'string', 'max:998'],
            'html' => ['nullable', 'string', 'required_without:text'],
            'text' => ['nullable', 'string', 'required_without:html'],
        ], [
            'html.required_without' => 'Missing `html` or `text` field.',
            'text.required_without' => 'Missing `html` or `text` field.',
        ])->validate();

        $template->fill(array_merge($data, ['name' => trim($data['name']), 'subject' => trim($data['subject'])]))->save();

        return response()->json(['object' => 'template', 'id' => (string) $template->id]);
    }

    private function present(Template $t, bool $full = true): array
    {
        $out = [
            'object' => 'template',
            'id' => (string) $t->id,
            'name' => $t->name,
            'subject' => $t->subject,
            'variables' => $t->variables ?? [],
            'created_at' => $this->time($t->created_at),
            'updated_at' => $this->time($t->updated_at),
        ];

        return $full ? $out + ['html' => $t->html, 'text' => $t->text] : $out;
    }

    private function find(string $id): Template
    {
        return Template::resolve($id) ?? abort(404, 'Template not found');
    }
}
