<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    {{--
        Shell Flutter Web. Aset Flutter ada di public/app/ (hasil scripts/build-web.sh),
        jadi <base> diarahkan ke sana: main.dart.js, assets/, canvaskit/, sqlite3.wasm,
        dan drift_worker.js semuanya di-resolve relatif terhadap base ini.
    --}}
    <base href="{{ url('app') }}/">

    <meta charset="UTF-8">
    <meta content="IE=Edge" http-equiv="X-UA-Compatible">
    <meta name="description" content="{{ config('app.name') }} — platform scoring dan manajemen panahan.">
    <meta name="theme-color" content="#07382C">

    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black">
    <meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
    <link rel="apple-touch-icon" href="icons/Icon-192.png">
    <link rel="icon" type="image/png" href="favicon.png">
    <link rel="manifest" href="manifest.json">

    <title>{{ config('app.name') }}</title>
</head>
<body style="margin: 0; background: #07382C;">
@if (file_exists(public_path('app/flutter_bootstrap.js')))
    <script src="flutter_bootstrap.js" async></script>
@else
    <p style="font-family: sans-serif; padding: 2rem;">
        Build Flutter Web belum ada di <code>public/app/</code>.
        Jalankan <code>scripts/build-web.sh</code> dari root repo.
    </p>
@endif
</body>
</html>
