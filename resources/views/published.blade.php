<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title }}</title>
        @viteReactRefresh
        @vite('resources/js/published.tsx')
    </head>
    <body class="published-body">
        <div id="published-site"></div>
        <script type="application/json" id="published-data">{!! Illuminate\Support\Js::encode($payload) !!}</script>
    </body>
</html>
