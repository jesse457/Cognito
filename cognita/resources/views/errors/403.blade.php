@include('errors.minimal', [
    'code' => 403,
    'title' => 'You do not have access',
    'message' => 'Your account does not have permission to view this page. If you think this is a mistake, ask an administrator.',
    'primaryLabel' => 'Back to your dashboard',
])
