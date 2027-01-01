<?php

namespace App\Http\Controllers;

use App\MiniApp\MiniApp;
use App\Models\InboundEmail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InboundDownloadController extends Controller
{
    /** The email exactly as it was received. */
    public function eml(Request $request, string $email): StreamedResponse
    {
        $found = $this->find($request, $email);
        $name = (Str::slug(Str::limit($found->subject ?? '', 60, '')) ?: 'email').'-'.substr($found->id, 0, 8).'.eml';

        return $this->download($found->raw_path, $name);
    }

    public function attachment(Request $request, string $email, int $attachment): StreamedResponse
    {
        $found = $this->find($request, $email)->attachments()->findOrFail($attachment);

        return $this->download($found->path, $found->filename);
    }

    /** The address is signed and short-lived, but the rights are looked up again when it is opened. */
    public function forMiniApp(MiniApp $miniApp, int $user, string $email, int $attachment): StreamedResponse
    {
        $user = User::with('telegramAccount')->findOrFail($user);
        abort_unless($miniApp->available() && $user->can('view_inbox') && $user->telegramAccount?->bot_id === $miniApp->botId(), 404);
        $found = InboundEmail::accessibleBy($user)->findOrFail($email)->attachments()->findOrFail($attachment);

        return $this->download($found->path, $found->filename);
    }

    /** Not found instead of forbidden: outsiders do not learn which emails exist. */
    private function find(Request $request, string $id): InboundEmail
    {
        return InboundEmail::accessibleBy($request->user())->findOrFail($id);
    }

    /** Always a download, never rendered, so HTML or SVG from a stranger cannot run in our origin. */
    private function download(string $path, string $name): StreamedResponse
    {
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
