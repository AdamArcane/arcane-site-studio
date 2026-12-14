<!DOCTYPE html>
<html lang="en" @class(['dark' => ($appearance ?? 'light') === 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title }} · {{ config('app.name') }}</title>
        @if (($appearance ?? 'light') === 'system')
            <script>
                if (window.matchMedia('(prefers-color-scheme: dark)').matches) {
                    document.documentElement.classList.add('dark');
                }
            </script>
        @endif
        @fonts
        @vite(['resources/css/app.css'])
    </head>
    <body class="arcane-surface min-h-screen bg-background font-sans text-foreground antialiased">
        <div class="mx-auto max-w-2xl px-5 py-8 sm:py-12">
            <header class="mb-8 text-sm">
                <a href="{{ route('home') }}" class="underline underline-offset-4">&larr; {{ config('app.name') }}</a>
            </header>
            <main class="leading-7 wrap-anywhere [&_a]:underline [&_a]:underline-offset-4 [&_h1]:font-serif [&_h1]:text-4xl [&_h1]:tracking-tight [&_h2]:mt-10 [&_h2]:font-serif [&_h2]:text-2xl [&_h2]:tracking-tight [&_li]:mt-1 [&_p]:mt-4 [&_ul]:mt-4 [&_ul]:list-disc [&_ul]:pl-6">
                {!! $body !!}
            </main>
        </div>
    </body>
</html>
