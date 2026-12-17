@include('errors.minimal', [
    'code' => 419,
    'title' => 'Page expired',
    'message' => 'Your session expired while this page was open. Refresh the page to continue safely.',
    'primaryLabel' => 'Refresh page',
    'reload' => true,
])
