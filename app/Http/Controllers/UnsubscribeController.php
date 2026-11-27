<?php

namespace App\Http\Controllers;

use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public unsubscribe endpoint.
 *
 * GET only shows a confirmation page: mail scanners and link prefetchers open
 * every link, and they must not be able to unsubscribe a real person. POST
 * does the work, which is also what RFC 8058 one-click unsubscribe sends.
 */
class UnsubscribeController extends Controller
{
    public function show(string $token): View
    {
        $contact = Contact::where('token', $token)->firstOrFail();

        return view('unsubscribe.show', ['contact' => $contact, 'token' => $token]);
    }

    public function confirm(Request $request, string $token): View
    {
        $contact = Contact::where('token', $token)->firstOrFail();
        $already = $contact->status === 'unsubscribed';

        if (! $already) {
            $contact->unsubscribe();
        }

        return view('unsubscribe.done', ['contact' => $contact, 'already' => $already]);
    }
}
