@php
    $status = (int) ($code ?? 500);
    $title = $title ?? 'Something went wrong';
    $message = $message ?? 'Please try again in a moment.';
    $appName = config('app.name', 'Cognita');
    $homeUrl = auth()->check() ? route('dashboard') : route('welcome');
    $primaryLabel = $primaryLabel ?? 'Back to Cognita';
    $primaryUrl = $primaryUrl ?? $homeUrl;
    $reload = $reload ?? false;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#f5f8f9">
    <title>{{ $status }} — {{ $title }} · {{ $appName }}</title>
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <script>
        (() => {
            try {
                const mode = localStorage.getItem('cognita.theme') || 'system';
                const dark = mode === 'dark' || (mode === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
                const root = document.documentElement;
                root.classList.toggle('dark', dark);
                root.dataset.theme = dark ? 'dark' : 'light';
                root.style.colorScheme = dark ? 'dark' : 'light';
            } catch {
                // If storage is unavailable, the page uses the system theme.
            }
        })();
    </script>
    @vite('resources/css/app.css')
</head>
<body class="min-h-[100dvh] bg-canvas text-ink antialiased">
    <div class="flex min-h-[100dvh] flex-col">
        <header class="px-5 py-5 sm:px-8">
            <a href="{{ $homeUrl }}" class="inline-flex items-center gap-2.5 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand">
                <span class="brand-mark" aria-hidden="true">C</span>
                <span class="text-[15px] font-semibold tracking-[-0.01em]">{{ $appName }}</span>
            </a>
        </header>

        <main class="flex flex-1 items-center justify-center px-5 pb-16">
            <div class="w-full max-w-[30rem]">
                <section class="card card-pad shadow-card sm:p-7">
                    <p class="eyebrow">Error {{ $status }}</p>
                    <p class="mono mt-5 text-[56px] leading-none tracking-[-0.05em] text-ink sm:text-[64px]">{{ $status }}</p>
                    <h1 class="mt-4 text-[22px] leading-tight font-semibold tracking-[-0.02em] sm:text-[24px]">{{ $title }}</h1>
                    <p class="mt-2 text-[13.5px] leading-relaxed text-ink-muted">{{ $message }}</p>
                    <p class="mt-5 rounded-lg bg-surface-sunken px-3 py-2 text-[12px] text-ink-muted">
                        Error code: <span class="mono text-ink">{{ $status }}</span>
                    </p>
                    <div class="mt-6 flex flex-wrap gap-2">
                        @if ($reload)
                            <button type="button" class="btn btn-primary" onclick="window.location.reload()">{{ $primaryLabel }}</button>
                        @else
                            <a href="{{ $primaryUrl }}" class="btn btn-primary">{{ $primaryLabel }}</a>
                        @endif
                        <button
                            type="button"
                            class="btn btn-outline"
                            onclick="if (window.history.length > 1) { window.history.back(); } else { window.location.href = '{{ $homeUrl }}'; }"
                        >Go back</button>
                    </div>
                </section>

                <p class="meta mt-4 text-center">
                    If this keeps happening, share error code {{ $status }} with support.
                </p>
            </div>
        </main>
    </div>
</body>
</html>
