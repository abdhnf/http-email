@include('errors.layout', [
    'code' => 500,
    'title' => 'Something went wrong',
    'message' => 'The server could not finish this request. Try again, and check the application log if it keeps happening.',
    'retry' => true,
])
