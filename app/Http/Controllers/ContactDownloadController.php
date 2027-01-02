<?php

namespace App\Http\Controllers;

use App\Contacts\ContactTemplateWriter;
use App\Models\Contact;
use App\Models\ContactImport;
use App\Support\Clock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Everything on the contacts page that leaves the browser as a file: the styled
 * import template, the contact export and the per-import error report.
 */
class ContactDownloadController extends Controller
{
    private const XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function templateXlsx(ContactTemplateWriter $writer): BinaryFileResponse
    {
        Storage::disk('local')->makeDirectory('tmp');

        $path = Storage::disk('local')->path('tmp/'.Str::uuid().'.xlsx');
        $writer->writeXlsx($path);

        return response()
            ->download($path, 'mailroute-contacts-template.xlsx', [
                'Content-Type' => self::XLSX_MIME,
                'X-Content-Type-Options' => 'nosniff',
            ])
            ->deleteFileAfterSend(true);
    }

    public function templateCsv(ContactTemplateWriter $writer): BinaryFileResponse
    {
        Storage::disk('local')->makeDirectory('tmp');

        $path = Storage::disk('local')->path('tmp/'.Str::uuid().'.csv');
        $writer->writeCsv($path);

        return response()
            ->download($path, 'mailroute-contacts-template.csv', ['X-Content-Type-Options' => 'nosniff'])
            ->deleteFileAfterSend(true);
    }

    /** The contact list with the same filters as the page, as CSV. */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)
            ->with('lists:id,name')
            ->orderByDesc('id');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['email', 'name', 'status', 'lists', 'custom', 'source', 'subscribed_at', 'unsubscribed_at', 'created_at']);

            $query->chunk(500, function ($contacts) use ($out) {
                foreach ($contacts as $contact) {
                    fputcsv($out, array_map([EmailDownloadController::class, 'safeCell'], [
                        $contact->email,
                        $contact->name,
                        $contact->status,
                        $contact->lists->pluck('name')->implode(', '),
                        collect($contact->custom ?? [])->map(fn ($v, $k) => "{$k}={$v}")->implode('; '),
                        $contact->source,
                        Clock::local($contact->subscribed_at)?->toIso8601String(),
                        Clock::local($contact->unsubscribed_at)?->toIso8601String(),
                        Clock::local($contact->created_at)?->toIso8601String(),
                    ]));
                }
            });

            fclose($out);
        }, 'contacts-'.Clock::now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /** Rows that failed during one import, so they can be fixed and re-uploaded. */
    public function importErrors(ContactImport $import): StreamedResponse
    {
        return response()->streamDownload(function () use ($import) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['row', 'value', 'reason']);

            foreach ($import->errors ?? [] as $error) {
                fputcsv($out, array_map([EmailDownloadController::class, 'safeCell'], [
                    $error['row'] ?? '',
                    $error['value'] ?? '',
                    $error['reason'] ?? '',
                ]));
            }

            fclose($out);
        }, 'import-errors-'.$import->id.'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    private function filtered(Request $request): Builder
    {
        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $list = (string) $request->query('list', '');

        return Contact::query()
            ->when($status !== '' && in_array($status, Contact::STATUSES, true), fn (Builder $q) => $q->where('status', $status))
            ->when($list !== '', fn (Builder $q) => $q->whereHas('lists', fn (Builder $q) => $q->where('contact_lists.id', (int) $list)))
            ->when($search !== '', function (Builder $q) use ($search) {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $q->where(fn (Builder $q) => $q->where('email', 'ilike', $term)
                    ->orWhere('name', 'ilike', $term)
                    ->orWhereRaw('custom::text ilike ?', [$term]));
            });
    }
}
