<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Atur kata sandi · ARCHERYOU</title>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <style>
        body { font-family: system-ui, sans-serif; background: #02150e; color: #eef7f2; margin: 0; padding: 32px 20px; }
        main { max-width: 360px; margin: 0 auto; }
        .brand { display: block; height: 40px; width: auto; margin-bottom: 24px; }
        label { display: block; margin: 16px 0 6px; }
        input, button { box-sizing: border-box; width: 100%; padding: 12px; font-size: 16px; border-radius: 10px; }
        input { background: #0b241b; color: inherit; border: 1px solid #2c5142; }
        button { margin-top: 20px; border: 0; background: #3ddc97; color: #02150e; font-weight: 700; }
        .error { color: #ff8a80; }
    </style>
</head>
<body>
<main>
    <img class="brand" src="{{ asset('brand/logo-horizontal.png') }}" alt="ARCHERYOU">
    @if ($done)
        <h1>Kata sandi sudah diganti</h1>
        <p>Buka aplikasi ARCHERYOU lalu masuk dengan kata sandi baru.</p>
    @else
        <h1>Atur kata sandi baru</h1>
        <p>Akun {{ $user->name }}</p>
        @error('password') <p class="error">{{ $message }}</p> @enderror
        <form method="post" action="{{ request()->fullUrl() }}">
            @csrf
            <label for="password">Kata sandi baru (minimal 8 karakter)</label>
            <input id="password" name="password" type="password" autocomplete="new-password" required minlength="8">
            <label for="password_confirmation">Ulangi kata sandi</label>
            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
            <button type="submit">Simpan</button>
        </form>
    @endif
</main>
</body>
</html>
