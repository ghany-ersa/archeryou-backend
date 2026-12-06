<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kebijakan privasi · ARCHERYOU</title>
    <link rel="icon" type="image/png" href="{{ asset('brand/favicon.png') }}">
    <style>
        body { font-family: system-ui, sans-serif; background: #02150e; color: #eef7f2; margin: 0; padding: 32px 20px; line-height: 1.55; }
        main { max-width: 680px; margin: 0 auto; }
        .brand { display: block; height: 40px; width: auto; margin-bottom: 24px; }
        h1 { font-size: 26px; } h2 { font-size: 19px; margin-top: 28px; color: #3ddc97; }
        li { margin: 4px 0; } .muted { color: #9fb9ad; font-size: 14px; }
    </style>
</head>
<body>
<main>
    <img class="brand" src="{{ asset('brand/logo-horizontal.png') }}" alt="ARCHERYOU">
    <h1>Kebijakan privasi</h1>
    <p class="muted">Berlaku sejak {{ $updated }}.</p>

    <h2>Data yang kami simpan</h2>
    <ul>
        <li><strong>Akun:</strong> nama, nomor telepon (atau email untuk akun yang dibuat admin), dan kata sandi dalam bentuk terenkripsi satu arah.</li>
        <li><strong>Profil atlet:</strong> tempat dan tanggal lahir, jenis kelamin, divisi, dan klub bila kamu bergabung.</li>
        <li><strong>Latihan:</strong> skor setiap panah, posisi panah di target face bila kamu membidik di layar, tanggal latihan, dan rencana latihan yang kamu buat.</li>
        <li><strong>Pemakaian aplikasi:</strong> catatan teknis seperti kapan kartu skor dibagikan atau rambahan terkirim, untuk mengukur dan memperbaiki aplikasi. Tidak ada iklan dan tidak ada pelacak pihak ketiga.</li>
    </ul>

    <h2>Siapa yang bisa melihatnya</h2>
    <ul>
        <li>Kamu sendiri, dari akunmu.</li>
        <li>Pelatih dan admin klub, <strong>hanya</strong> untuk latihan yang kamu catat selama menjadi anggota klub itu, setelah pelatih menyetujui permintaan bergabungmu. Latihan sebelum bergabung dan setelah keluar tidak terlihat oleh klub.</li>
        <li>Pengelola aplikasi, untuk menjalankan layanan dan membantu bila ada masalah.</li>
        <li>Kartu skor hanya dibagikan bila kamu sendiri yang membagikannya.</li>
    </ul>

    <h2>Menghapus akun</h2>
    <p>Di aplikasi: buka beranda, ketuk namamu, pilih <strong>Hapus akun</strong>, lalu masukkan kata sandi. Akun, profil atlet, semua latihan, rencana latihan, kehadiran, dan keanggotaan klub langsung dihapus dan tidak bisa dikembalikan.</p>
    <p>Riwayat perubahan skor (log audit) tetap disimpan tanpa nama atau akunmu, karena dibutuhkan untuk menjaga kebenaran hasil pertandingan dan latihan klub.</p>
    <p>Tidak bisa masuk ke aplikasi? Minta penghapusan ke {{ $contact }}. Kami akan memastikan bahwa permintaan itu memang dari pemilik akun sebelum menghapusnya.</p>

    <h2>Anak di bawah umur</h2>
    <p>Atlet di bawah 18 tahun sebaiknya mendaftar bersama orang tua atau wali, atau didaftarkan oleh klubnya.</p>

    <h2>Perubahan</h2>
    <p>Bila kebijakan ini berubah, tanggal di atas ikut diperbarui.</p>
</main>
</body>
</html>
