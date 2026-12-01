<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    {{--
        Shell Flutter Web. Aset Flutter ada di public/app/ (hasil scripts/build-web.sh),
        jadi <base> diarahkan ke sana: main.dart.js, assets/, canvaskit/, sqlite3.wasm,
        dan drift_worker.js semuanya di-resolve relatif terhadap base ini.
        Landing page-nya sendiri ada di Flutter (LandingScreen), supaya sama di web dan aplikasi.
    --}}
    <base href="{{ url('app') }}/">

    <meta charset="UTF-8">
    <meta content="IE=Edge" http-equiv="X-UA-Compatible">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Catat skor latihan panahan per rambahan, pantau statistik secara otomatis, dan bagikan hasilnya sebagai kartu ala Strava. Untuk atlet, pelatih, dan klub.">
    <meta name="theme-color" content="#07382C">

    {{-- Pratinjau saat tautan dibagikan (WhatsApp, Facebook, X). --}}
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:title" content="{{ config('app.name') }} — Scoring panahan untuk atlet, pelatih, dan klub">
    <meta property="og:description" content="Catat skor latihan per rambahan, pantau statistik otomatis, dan bagikan hasilnya sebagai kartu ala Strava.">
    <meta property="og:url" content="{{ url('/') }}">
    <meta property="og:image" content="{{ asset('brand/og-image.jpg') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">

    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black">
    <meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
    <link rel="apple-touch-icon" href="icons/Icon-192.png">
    <link rel="icon" type="image/png" href="favicon.png">
    <link rel="manifest" href="manifest.json">

    <title>{{ config('app.name') }} — Scoring panahan untuk atlet, pelatih, dan klub</title>

    <style>
        html, body { margin: 0; height: 100%; background: #040B08; }
        /* Layar muat selama Flutter Web diunduh; warnanya sama dengan landing page. */
        #splash {
            position: fixed; inset: 0; z-index: 10;
            display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 28px;
            background: radial-gradient(60% 45% at 50% 50%, rgba(61, 220, 151, .14), rgba(61, 220, 151, 0) 70%), #040B08;
            transition: opacity .35s ease;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #9DB3AA;
        }
        #splash.hide { opacity: 0; pointer-events: none; }
        #splash img { width: min(240px, 60vw); height: auto; }
        #splash .bar { width: 120px; height: 3px; border-radius: 3px; background: rgba(255, 255, 255, .08); overflow: hidden; }
        #splash .bar::after {
            content: ""; display: block; width: 40%; height: 100%; border-radius: inherit; background: #3DDC97;
            animation: splash-load 1.1s ease-in-out infinite;
        }
        @keyframes splash-load { from { transform: translateX(-100%); } to { transform: translateX(250%); } }
        @media (prefers-reduced-motion: reduce) { #splash .bar::after { animation: none; width: 100%; opacity: .5; } }
    </style>
</head>
<body>
@if (file_exists(public_path('app/flutter_bootstrap.js')))
    <div id="splash" role="status" aria-label="Memuat {{ config('app.name') }}">
        <img src="{{ asset('brand/logo-horizontal.png') }}" alt="{{ config('app.name') }}" width="240" height="44">
        <div class="bar"></div>
        <noscript>Aktifkan JavaScript untuk membuka {{ config('app.name') }}.</noscript>
    </div>
    <script>
        (function () {
            var splash = document.getElementById('splash');
            function hide() {
                if (!splash) return;
                var el = splash;
                splash = null;
                el.classList.add('hide');
                setTimeout(function () { el.remove(); }, 400);
            }
            // Dikirim engine Flutter Web setelah frame pertama tergambar.
            window.addEventListener('flutter-first-frame', hide, { once: true });
            // Cadangan: jangan sampai layar muat menutupi aplikasi bila event tidak datang.
            setTimeout(hide, 20000);
        })();
    </script>
    <script src="flutter_bootstrap.js" async></script>
@else
    <p style="font-family: sans-serif; padding: 2rem; color: #EAF4EF;">
        Build Flutter Web belum ada di <code>public/app/</code>.
        Jalankan <code>scripts/build-web.sh</code> dari root repo.
    </p>
@endif
</body>
</html>
