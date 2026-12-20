<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Kenali PT Idha Boga Pangan Mandiri, layanan katering harian untuk tim proyek di Sungai Baung.">
    <meta name="theme-color" content="#fbf4e4">
    <link rel="icon" type="image/png" href="{{ asset('pwa/icon-192.png') }}">
    <link rel="stylesheet" href="{{ asset('catering/company-profile.css') }}">
    <title>PT Idha Boga Pangan Mandiri · Layanan Katering Harian</title>
</head>
<body>
<a class="skip-link" href="#isi">Lewati ke isi</a>
<header class="site-header frame">
    <a class="wordmark" href="{{ route('catering.profile') }}"><span aria-hidden="true"></span>PT Idha Boga Pangan Mandiri</a>
    <nav aria-label="Navigasi profil">
        <a href="#tentang">Tentang</a>
        <a href="#cara-pesan">Cara pesan</a>
        @guest('web')
            <a class="outline-button" href="{{ route('login') }}">Masuk</a>
        @else
            <a class="outline-button" href="{{ route('catering.panel') }}">Buka panel</a>
        @endguest
    </nav>
</header>

<main id="isi" class="frame">
    <section class="hero" aria-labelledby="hero-title">
        <div class="hero-copy">
            <p class="eyebrow">PT IDHA BOGA PANGAN MANDIRI</p>
            <h1 id="hero-title">Katering harian<br class="hero-break"> untuk tim proyek.</h1>
            <p class="hero-lead">PT Idha Boga Pangan Mandiri membantu Mandor mengatur kebutuhan makan pekerja di Sungai Baung. Pilih paket dan jumlah porsi untuk sesi Siang atau Sore.</p>
            <div class="hero-actions">
                @guest('web')
                    <a class="primary-button" href="{{ route('catering.register') }}">Daftar sebagai Mandor <span aria-hidden="true">→</span></a>
                @else
                    <a class="primary-button" href="{{ route('catering.panel') }}">Buka panel <span aria-hidden="true">→</span></a>
                @endguest
                <a class="text-button" href="#cara-pesan">Lihat cara pesan</a>
            </div>
        </div>
        <figure class="hero-art">
            <div class="hero-photos">
                <img src="{{ asset('catering/company-meal-box.webp') }}" alt="Tampak dekat sajian nasi kotak dengan nasi, lauk, dan sayur" width="492" height="740" fetchpriority="high">
                <img src="{{ asset('catering/company-meal-batch.webp') }}" alt="Deretan nasi kotak yang sedang disiapkan" width="492" height="740" decoding="async">
            </div>
            <figcaption>Dokumentasi sajian PT Idha Boga Pangan Mandiri. Isi paket dapat berbeda.</figcaption>
        </figure>
    </section>

    <section id="tentang" class="profile-section about" aria-labelledby="about-title">
        <div>
            <p class="eyebrow">TENTANG KAMI</p>
            <h2 id="about-title">Kenali PT Idha Boga Pangan Mandiri</h2>
        </div>
        <div>
            <p>PT Idha Boga Pangan Mandiri menyediakan katering harian bagi pekerja proyek. Mandor mengoordinasikan jumlah porsi untuk tim di lokasinya.</p>
            <dl class="facts">
                <div><dt>Lokasi usaha</dt><dd>Sungai Baung, Air Sugihan<br>Ogan Komering Ilir, Sumatera Selatan</dd></div>
                <div><dt>Sesi katering</dt><dd>Siang dan Sore</dd></div>
            </dl>
        </div>
    </section>

    <section id="lokasi" class="profile-section" aria-labelledby="location-title">
        <h2 id="location-title">Lokasi operasional</h2>
        <div class="location-photos">
            <figure>
                <img src="{{ asset('catering/company-front.webp') }}" alt="Bagian depan lokasi operasional katering dengan teras, meja, dan etalase" width="960" height="540" loading="lazy" decoding="async">
                <figcaption>Tampak depan PT Idha Boga Pangan Mandiri</figcaption>
            </figure>
            <figure>
                <img src="{{ asset('catering/company-kitchen.webp') }}" alt="Kompor dan peralatan masak di dapur PT Idha Boga Pangan Mandiri" width="960" height="540" loading="lazy" decoding="async">
                <figcaption>Area dapur katering</figcaption>
            </figure>
        </div>
    </section>

    <section class="menu-section" aria-labelledby="menu-title">
        <div class="menu-intro">
            <p class="eyebrow">GAMBARAN LAYANAN</p>
            <h2 id="menu-title">Contoh paket</h2>
            <p>Komposisi di bawah hanya ilustrasi, bukan menu atau harga resmi. Paket yang bisa dipesan mengikuti tanggal dan sesi yang disiapkan Admin.</p>
        </div>
        <ul class="menu-examples">
            <li><span class="example-letter" aria-hidden="true">A</span><div><h3>Paket telur</h3><p>Contoh isi: nasi, telur, dan sayur.</p></div></li>
            <li><span class="example-letter" aria-hidden="true">B</span><div><h3>Paket ayam</h3><p>Contoh isi: nasi, ayam, dan sayur.</p></div></li>
        </ul>
    </section>

    <section id="cara-pesan" class="profile-section how" aria-labelledby="how-title">
        <p class="eyebrow">UNTUK MANDOR BARU</p>
        <h2 id="how-title">Cara mulai pesan</h2>
        <ol class="steps">
            <li><span aria-hidden="true">01</span><div><h3>Daftar sebagai Mandor</h3><p>Isi nama, email atau nomor HP, dan kata sandi.</p></div></li>
            <li><span aria-hidden="true">02</span><div><h3>Admin mengaktifkan akun</h3><p>Hubungi Admin yang menangani katering proyekmu untuk verifikasi. Setelah aktif, kamu bisa masuk.</p></div></li>
            <li><span aria-hidden="true">03</span><div><h3>Pilih sesi dan jumlah porsi</h3><p>Buka Pesan paket harian. Pilih tanggal, Siang atau Sore, lalu masukkan jumlah porsi paket yang tersedia.</p></div></li>
        </ol>
        @guest('web')
            <a class="primary-button" href="{{ route('catering.register') }}">Daftar sebagai Mandor <span aria-hidden="true">→</span></a>
        @else
            <a class="primary-button" href="{{ route('catering.panel') }}">Buka panel <span aria-hidden="true">→</span></a>
        @endguest
        <details>
            <summary>Bagaimana kalau paket belum tersedia?</summary>
            <p>Periksa tanggal dan sesi yang dipilih. Kalau belum ada paket aktif, tanyakan ke Admin katering proyekmu.</p>
        </details>
    </section>
</main>
<footer class="site-footer frame">
    <span>PT Idha Boga Pangan Mandiri</span>
    @guest('web')
        <a href="{{ route('login') }}">Masuk ke aplikasi</a>
    @else
        <a href="{{ route('catering.panel') }}">Kembali ke panel</a>
    @endguest
</footer>
</body>
</html>
