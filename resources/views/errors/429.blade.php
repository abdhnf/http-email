@include('errors.layout', [
    'code' => 429,
    'title' => 'Too many requests',
    'message' => 'Wait a minute, then reload the page.',
    'retry' => true,
])
