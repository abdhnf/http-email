@include('errors.layout', [
    'code' => 503,
    'title' => 'Down for maintenance',
    'message' => 'mailroute is being updated. Reload the page in a few minutes.',
    'retry' => true,
])
