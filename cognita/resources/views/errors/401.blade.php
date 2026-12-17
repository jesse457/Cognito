@include('errors.minimal', [
    'code' => 401,
    'title' => 'Your session has ended',
    'message' => 'Sign in again to continue where you left off.',
    'primaryLabel' => 'Sign in',
    'primaryUrl' => route('login'),
])
