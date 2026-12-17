@include('errors.minimal', [
    'code' => 503,
    'title' => 'Cognita is taking a short break',
    'message' => 'The service is temporarily unavailable, usually for maintenance. Please check back in a few minutes.',
    'primaryLabel' => 'Try again',
    'reload' => true,
])
