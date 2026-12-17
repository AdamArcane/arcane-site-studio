<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title }}</title>
        @if ($description !== null)
            <meta name="description" content="{{ $description }}">
        @endif
        <link rel="canonical" href="{{ $canonical }}">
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
