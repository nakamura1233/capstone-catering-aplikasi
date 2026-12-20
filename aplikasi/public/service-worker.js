const OFFLINE_PAGE = `<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#fff9ec">
<title>Tidak ada koneksi · PT Idha Boga Pangan Mandiri</title>
<style>
:root{color-scheme:light;font:1rem/1.55 system-ui,sans-serif;background:#fff9ec;color:#242215}
body{margin:0} main{max-width:30rem;margin:10vh auto;padding:1.25rem}
section{background:white;border:1px solid #dfd5ba;border-radius:.65rem;padding:1.5rem}
h1{font-size:1.6rem;line-height:1.2} a{color:#614a09;font-weight:700} a:focus-visible{outline:3px solid #694500;outline-offset:3px}
</style>
</head>
<body><main><section aria-labelledby="offline-title">
<p>PT Idha Boga Pangan Mandiri</p>
<h1 id="offline-title">Tidak ada koneksi</h1>
<p>Pesanan, rekap, dan pengantaran hanya tersedia saat terhubung. Aplikasi tidak menyimpan atau menjadwalkan transaksi offline.</p>
<p>Setelah kembali terhubung, periksa status transaksi sebelum mengirim ulang.</p>
<a href="">Coba lagi</a>
</section></main></body>
</html>`;

self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);
    if (request.method !== 'GET' || request.mode !== 'navigate' || url.origin !== self.location.origin || url.pathname.split('/').includes('api')) return;

    // Jangan simpan halaman akun di CacheStorage atau ambil dari HTTP cache.
    // POST dilewatkan tanpa antrean; hanya kegagalan jaringan untuk halaman GET
    // yang mendapat layar offline. Respons 4xx/5xx server tetap apa adanya.
    event.respondWith(fetch(request, { cache: 'no-store' }).catch(() => new Response(OFFLINE_PAGE, {
        status: 503,
        headers: { 'Content-Type': 'text/html; charset=UTF-8', 'Cache-Control': 'no-store' },
    })));
});
