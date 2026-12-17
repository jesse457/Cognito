@include('errors.minimal', [
    'code' => 429,
    'title' => 'Slow down for a moment',
    'message' => 'You are doing that too quickly. Wait a moment, then try again.',
    'primaryLabel' => 'Try again',
    'reload' => true,
])
