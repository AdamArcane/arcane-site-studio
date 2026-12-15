<!DOCTYPE html>
<html lang="en" @class(['dark' => ($appearance ?? 'light') === 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <meta name="referrer" content="no-referrer">
        <title>Confirm email address · {{ config('app.name') }}</title>
        @fonts
        @vite(['resources/css/app.css'])
    </head>
    <body class="arcane-surface min-h-screen bg-background font-sans text-foreground antialiased">
        <main class="mx-auto max-w-md px-5 py-16 wrap-anywhere">
            <div class="space-y-4 rounded-xl border bg-card p-6">
                @if ($confirmed)
                    <h1 class="font-serif text-3xl tracking-tight">Address confirmed</h1>
                    <p>New messages from {{ $siteName }} will be emailed to {{ $email }}.</p>
                @else
                    <h1 class="font-serif text-3xl tracking-tight">Confirm this address</h1>
                    <p>Email new contact form messages from {{ $siteName }} to {{ $email }}?</p>
                    <form method="post" action="{{ $action }}">
                        @csrf
                        <button type="submit" class="w-full rounded-md bg-primary px-4 py-2.5 font-medium text-primary-foreground focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                            Yes, send them here
                        </button>
                    </form>
                    <p class="text-sm text-muted-foreground">If you did not expect this, close the page. Nothing will be sent.</p>
                @endif
            </div>
        </main>
    </body>
</html>
