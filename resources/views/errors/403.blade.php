@include('errors.layout', [
    'code' => 403,
    'title' => 'You cannot open this page',
    'message' => 'Your role does not include it. Ask an administrator if you need access.',
])
