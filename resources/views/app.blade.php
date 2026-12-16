<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'light') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, interactive-widget=resizes-content">
        <link rel="icon" href="/studio-icons/favicon.ico" sizes="16x16 32x32 48x48">
        <link rel="icon" href="/studio-icons/favicon.svg" type="image/svg+xml" sizes="any">
        <link rel="apple-touch-icon" href="/studio-icons/apple-touch-icon.png" sizes="180x180">
        <link rel="manifest" href="/studio-icons/app.webmanifest" type="application/manifest+json">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                let appearance = '{{ $appearance ?? "light" }}';

                try {
                    if (!localStorage.getItem('appearance-light-default-v1')) {
                        localStorage.setItem('appearance', 'light');
                        localStorage.setItem('appearance-light-default-v1', '1');
                        document.cookie = 'appearance=light;path=/;max-age=31536000;SameSite=Lax';
                        appearance = 'light';
                        document.documentElement.classList.remove('dark');
                    }
                } catch (_) {
                    // Keep the cookie preference if browser storage is unavailable.
                }

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>


        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Arcane Sites') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
