@props(['titre' => null, 'robots' => 'noindex'])
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="{{ $robots ?? 'noindex' }}">
    <title>{{ isset($titre) ? $titre.' — MCSD' : 'MCSD — '.config('mcsd.nom') }}</title>
    <link rel="preload" href="{{ asset('fonts/inter-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset_v('css/app.css') }}">
    <script src="{{ asset_v('js/app.js') }}" defer></script>
</head>
<body>
{{ $slot }}
</body>
</html>
