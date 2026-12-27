<?php

namespace App\Models;

use App\Broadcasts\RenderedEmail;
use App\Broadcasts\TemplateRenderer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Template extends Model
{
    protected $fillable = ['name', 'channel', 'subject', 'html', 'text', 'variables', 'created_by'];

    protected function casts(): array
    {
        return ['variables' => 'array'];
    }

    protected static function booted(): void
    {
        static::saving(function (Template $template) {
            $template->variables = app(TemplateRenderer::class)->variables(
                implode("\n", [$template->subject ?? '', $template->html ?? '', $template->text ?? ''])
            );
        });
    }

    /** Find a template by id or by name; names are unique in the editor and the API. */
    public static function resolve(string $reference): ?self
    {
        $byId = ctype_digit($reference) && strlen($reference) <= 18 ? self::find((int) $reference) : null;

        return $byId ?? self::where('name', $reference)->first();
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Render with a flat variable map (contact fields plus broadcast context). */
    public function renderWith(array $variables): RenderedEmail
    {
        return app(TemplateRenderer::class)->render(
            (string) $this->subject,
            $this->html,
            $this->text,
            $variables
        );
    }

    public function usesUnsubscribeLink(): bool
    {
        return in_array('unsubscribe_url', $this->variables ?? [], true);
    }

    /** "Raka Pratama" from the sample data, or "sample <key>" for keys we have never seen. */
    public function previewVariables(array $customKeys = []): array
    {
        $variables = TemplateRenderer::sampleVariables();

        foreach ($customKeys as $key) {
            $variables[$key] ??= 'sample '.$key;
        }

        return $variables;
    }

    public function copy(): self
    {
        $base = Str::limit($this->name, 60, '');
        $name = $base.' (copy)';
        $suffix = 2;

        while (self::where('name', $name)->exists()) {
            $name = $base.' (copy '.$suffix++.')';
        }

        $copy = $this->replicate(['variables']);
        $copy->name = $name;
        $copy->created_by = auth()->id();
        $copy->save();

        return $copy;
    }
}
