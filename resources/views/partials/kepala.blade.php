<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#06292A">
<meta name="robots" content="noindex, nofollow">
@if (config('webpush.vapid.public_key'))
<meta name="vapid-public-key" content="{{ config('webpush.vapid.public_key') }}">
@endif
<link rel="icon" href="/ikon/favicon.svg" type="image/svg+xml">
<link rel="icon" href="/ikon/favicon-32.png" sizes="32x32" type="image/png">
<link rel="apple-touch-icon" href="/ikon/apple-touch-icon.png">
<link rel="manifest" href="/manifest.webmanifest">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Hilwa Kost">
