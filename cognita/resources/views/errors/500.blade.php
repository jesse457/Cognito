@include('errors.minimal', [
    'code' => 500,
    'title' => 'Something went wrong',
    'message' => 'An unexpected error stopped this page from loading. The problem has been logged. Try again in a moment.',
    'primaryLabel' => 'Try again',
    'reload' => true,
])
