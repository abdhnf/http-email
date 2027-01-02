<?php

use App\Http\ApiReference;
use App\Http\Controllers\ContactDownloadController;
use App\Http\Controllers\EmailDownloadController;
use App\Http\Controllers\GoogleLoginController;
use App\Http\Controllers\InboundDownloadController;
use App\Http\Controllers\UnsubscribeController;
use App\Http\Middleware\EnsureIdentityIsConfirmed;
use App\Http\Middleware\EnsureMiniAppSession;
use App\Http\Middleware\EnsureTwoFactorIsSetUp;
use App\Http\Middleware\RefuseMiniAppSession;
use App\Livewire;
use App\Models\MailThread;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard/start');

// Public: unsubscribe must work from a mail client, without a dashboard session.
Route::get('/u/{token}', [UnsubscribeController::class, 'show'])->name('unsubscribe.show');
Route::post('/u/{token}', [UnsubscribeController::class, 'confirm'])->name('unsubscribe.confirm');

Route::middleware('guest')->group(function () {
    Route::get('/login', Livewire\Auth\Login::class)->name('login');
});

// Not for guests only: the account page connects Google through it as well.
Route::get('/login/google/callback', GoogleLoginController::class)->name('login.google');

Route::post('/logout', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect('/login');
})->middleware('auth')->name('logout');

// The Telegram Mini App. Its entrance is public: it checks what Telegram signed and then signs in.
Route::prefix('miniapp')->group(function () {
    Route::get('/', Livewire\Mini\Start::class)->name('mini');
    Route::middleware(EnsureMiniAppSession::class)->group(function () {
        Route::get('/inbox', Livewire\Mini\Inbox::class)->name('mini.inbox');
        Route::get('/new', Livewire\Mini\Compose::class)->name('mini.compose');
        Route::get('/inbox/{thread}', Livewire\Mini\Thread::class)->name('mini.thread')->whereUuid('thread');
        Route::get('/mailboxes', Livewire\Mini\Mailboxes::class)->name('mini.mailboxes');
        Route::get('/mailboxes/{mailbox}', Livewire\Mini\Members::class)->name('mini.members')->where('mailbox', '[0-9]{1,18}');
    });
    // Telegram's own downloader fetches this, without the session.
    Route::get('/files/{user}/{email}/{attachment}', [InboundDownloadController::class, 'forMiniApp'])->name('mini.attachment')
        ->middleware('signed:relative')->whereNumber('user')->whereUuid('email')->whereNumber('attachment');
});

Route::middleware(['auth', RefuseMiniAppSession::class, EnsureTwoFactorIsSetUp::class])->prefix('dashboard')->group(function () {
    // Landing page: the first section this user's role can open.
    Route::get('/start', function (Request $request) {
        foreach (['view_dashboard' => 'dashboard', 'view_emails' => 'emails', 'view_inbox' => 'inbox', 'send_emails' => 'compose', 'view_contacts' => 'contacts', 'view_templates' => 'templates', 'view_broadcasts' => 'broadcasts', 'manage_providers' => 'providers', 'manage_api_keys' => 'keys'] as $permission => $route) {
            if ($request->user()->can($permission)) {
                return redirect()->route($route);
            }
        }

        return redirect()->route('docs');
    })->name('home');

    Route::get('/', Livewire\Overview::class)->name('dashboard')->middleware('can:view_dashboard');

    Route::middleware('can:view_emails')->group(function () {
        Route::get('/emails', Livewire\Emails\Index::class)->name('emails');
        Route::get('/emails/{email}', Livewire\Emails\Show::class)->name('emails.show')->whereUuid('email');
    });
    Route::middleware('can:view_email_content')->group(function () {
        Route::get('/emails/{email}/eml', [EmailDownloadController::class, 'eml'])->name('emails.eml')->whereUuid('email');
        Route::get('/emails/{email}/attachments/{attachment}', [EmailDownloadController::class, 'attachment'])->name('emails.attachment')->whereUuid('email');
    });
    Route::get('/emails-export', [EmailDownloadController::class, 'export'])->name('emails.export')->middleware('can:export_emails');
    Route::get('/send', Livewire\Compose::class)->name('compose')->middleware('can:send_emails');

    // Permission opens the menu; membership of the mailbox is checked per query.
    Route::middleware('can:view_inbox')->group(function () {
        Route::get('/inbox', Livewire\Inbox\Index::class)->name('inbox');
        Route::get('/inbox/new', Livewire\Inbox\Compose::class)->name('inbox.compose')->middleware('can:send_emails');
        Route::get('/inbox/{thread}', Livewire\Inbox\Show::class)->name('inbox.show')->whereUuid('thread');
        // Links from before conversations had a uuid, for example in Telegram messages.
        Route::get('/inbox/{id}', fn (Request $request, int $id) => redirect()->route('inbox.show', MailThread::accessibleBy($request->user())->findOrFail($id)))->where('id', '[0-9]{1,18}');
        Route::get('/inbox/{email}/eml', [InboundDownloadController::class, 'eml'])->name('inbox.eml')->whereUuid('email');
        Route::get('/inbox/{email}/attachments/{attachment}', [InboundDownloadController::class, 'attachment'])->name('inbox.attachment')->whereUuid('email')->whereNumber('attachment');
    });
    Route::get('/mailboxes', Livewire\Mailboxes::class)->name('mailboxes')->middleware('can:manage_mailboxes');
    Route::get('/inbox/health', Livewire\InboxHealth::class)->name('inbox-health')->middleware('can:manage_mailboxes');

    Route::get('/inbox/workers', Livewire\InboundWorkers::class)->name('inbound-workers')->middleware('can:manage_settings');

    Route::middleware('can:view_contacts')->group(function () {
        Route::get('/contacts', Livewire\Contacts\Index::class)->name('contacts');
        Route::get('/contacts/export', [ContactDownloadController::class, 'export'])->name('contacts.export');
    });
    Route::middleware('can:manage_contacts')->group(function () {
        Route::get('/contacts/import', Livewire\Contacts\Import::class)->name('contacts.import');
        Route::get('/contacts/import/template', [ContactDownloadController::class, 'templateXlsx'])->name('contacts.template');
        Route::get('/contacts/import/template-csv', [ContactDownloadController::class, 'templateCsv'])->name('contacts.template.csv');
        Route::get('/contacts/imports/{import}/errors', [ContactDownloadController::class, 'importErrors'])->name('contacts.import.errors');
    });

    Route::middleware('can:view_templates')->group(function () {
        Route::get('/templates', Livewire\Templates\Index::class)->name('templates');
    });
    Route::middleware('can:manage_templates')->group(function () {
        Route::get('/templates/create', Livewire\Templates\Edit::class)->name('templates.create');
        Route::get('/templates/{template}/edit', Livewire\Templates\Edit::class)->name('templates.edit');
    });

    Route::middleware('can:view_broadcasts')->group(function () {
        Route::get('/broadcasts', Livewire\Broadcasts\Index::class)->name('broadcasts');
        Route::get('/broadcasts/{broadcast}', Livewire\Broadcasts\Show::class)->name('broadcasts.show')->whereUuid('broadcast');
    });
    Route::middleware('can:manage_broadcasts')->group(function () {
        Route::get('/broadcasts/create', Livewire\Broadcasts\Wizard::class)->name('broadcasts.create');
    });

    Route::get('/providers', Livewire\Providers::class)->name('providers')->middleware('can:manage_providers');
    Route::get('/routing', Livewire\Routing::class)->name('routing')->middleware('can:manage_routing');
    Route::get('/keys', Livewire\ApiKeys::class)->name('keys')->middleware('can:manage_api_keys');
    Route::get('/docs', Livewire\Docs::class)->name('docs');
    Route::get('/docs/openapi.json', fn () => response()->json(ApiReference::openApi(), 200, [
        'Content-Disposition' => 'attachment; filename="mailroute-openapi.json"',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))->name('docs.openapi');

    Route::withoutMiddleware(EnsureTwoFactorIsSetUp::class)->group(function () {
        Route::get('/account', Livewire\Account::class)->name('account')->middleware(EnsureIdentityIsConfirmed::class);
        Route::get('/account/confirm', Livewire\ConfirmIdentity::class)->name('account.confirm');
    });
    Route::get('/users', Livewire\Users::class)->name('users')->middleware('can:manage_users');
    Route::get('/roles', Livewire\Roles::class)->name('roles')->middleware('can:manage_roles');
    Route::get('/settings', Livewire\Settings::class)->name('settings')->middleware('can:manage_settings');
});
