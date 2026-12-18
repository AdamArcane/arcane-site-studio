<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title }}</title>
        @if ($description !== null)
            <meta name="description" content="{{ $description }}">
        @endif
        @if ($hidden ?? false)
            <meta name="robots" content="noindex, nofollow">
        @endif
        <link rel="canonical" href="{{ $canonical }}">
        @if (($favicon ?? null) !== null)
            <link rel="icon" href="{{ $favicon['url'] }}" type="{{ $favicon['type'] }}">
        @endif
        <meta property="og:type" content="website">
        <meta property="og:title" content="{{ $title }}">
        @if ($description !== null)
            <meta property="og:description" content="{{ $description }}">
        @endif
        <meta property="og:url" content="{{ $canonical }}">
        @if (($share ?? null) !== null)
            <meta property="og:site_name" content="{{ $share['siteName'] }}">
            <meta property="og:image" content="{{ $share['image'] }}">
            <meta name="twitter:card" content="summary_large_image">
            <meta name="twitter:image" content="{{ $share['image'] }}">
        @else
            <meta name="twitter:card" content="summary">
        @endif
        {{ $fonts }}
        @viteReactRefresh
        @vite('resources/js/published.tsx')
    </head>
    <body class="published-body">
        <div id="published-site">{!! $html !!}</div>
        <script type="application/json" id="published-data">{!! Illuminate\Support\Js::encode($payload) !!}</script>
        @if ($css !== null)
            {{-- Last, so an owner's rules win over the site's own at equal weight. --}}
            <style id="custom-css">{!! $css !!}</style>
        @endif
    </body>
</html>
