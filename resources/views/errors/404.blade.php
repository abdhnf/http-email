{{-- Unsubscribe links are opened by recipients, so they get the language of the unsubscribe pages. --}}
@include('errors.layout', request()->is('u/*') ? [
    'code' => 404,
    'lang' => 'id',
    'title' => 'Tautan tidak berlaku',
    'message' => 'Tautan berhenti berlangganan ini tidak dikenali. Buka lagi tautannya langsung dari email yang Anda terima.',
] : (request()->is('miniapp/inbox/*') ? [
    'code' => 404,
    'title' => 'You cannot open this conversation',
    'message' => 'It was deleted, or it belongs to a mailbox you are not a member of. Somebody who manages mailboxes can add you.',
] : [
    'code' => 404,
    'title' => 'Page not found',
    'message' => 'The address may be mistyped, or the item was deleted.',
]))
