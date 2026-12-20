# Aplikasi Capstone Catering

Fondasi Laravel 13 untuk sistem pengendalian pesanan, serah terima, dan piutang katering. PHP minimal 8.3 (lihat `composer.json`). Aplikasi berada di subfolder ini agar terpisah dari dokumen laporan, diagram, dan desain Figcraft.

## Perubahan R8.1 — riwayat dan privasi

- Tambahan dari katalog sebelum batas waktu dan finalisasi langsung memperbarui pesanan. Riwayat baru mencatat pelaku, waktu, jumlah awal, tambahan, dan hasil dalam transaksi yang sama. Status API `applied` berarti langsung diterapkan, bukan disetujui Admin. `base_version=0` menandai pra-final; tidak ada keputusan Admin maupun versi final baru. Perubahan sebelum pembaruan ini tidak direkonstruksi.
- Dapur mengemas berdasarkan **Pesanan #ID**, bukan nama Mandor. Nomor yang sama ada di rincian terbitan Admin dan tugas Pengantar. Jangan tulis nama atau kontak penerima di catatan Dapur.
- Mandor dapat membaca detail sesi Pagi lama tetapi tidak dapat mengubah tujuan, membuat pesanan Pagi baru, atau menambah porsinya. Tidak diperlukan migrasi tambahan.

## Uji aplikasi lokal lewat Nginx + MySQL

Buka **http://127.0.0.1:8088/** untuk profil publik PT Idha Boga Pangan Mandiri, atau **http://127.0.0.1:8088/masuk** untuk langsung masuk. Profil publik menjelaskan layanan dan cara mendaftar tanpa membaca katalog atau data pesanan. Compose menerbitkan hanya port Nginx di loopback; PHP dan MySQL tidak punya port host. Stack menggunakan volume MySQL pengembangan yang sama, bukan basis data demo sementara. Nginx hanya mem-proxy ke Laravel dan tidak memasang direktori sumber. Konfigurasi ini untuk laptop pengembangan, **bukan untuk produksi**.

Dari `aplikasi/`, dengan `vendor/`, `.env` berisi `APP_KEY`, dan `.env.mysql` lokal sudah tersedia:

```bash
export LOCAL_UID="$(id -u)" LOCAL_GID="$(id -g)"
lokal() { docker compose --env-file .env.mysql -f compose.yaml -f compose.nginx.yaml "$@"; }
lokal up -d --wait nginx
bash scripts/check-nginx-local.sh
```

Jika ini salinan baru, pasang dependensi dengan Composer, buat `.env` dari `.env.example` dengan izin `0600`, jalankan `php artisan key:generate` sekali, buat `.env.mysql` mengikuti bagian MySQL di bawah, lalu jalankan migrasi MySQL sebelum memakai panel. Jangan mengganti kunci atau password di lingkungan yang sudah berisi data hanya untuk mengikuti langkah instalasi baru.

Untuk membuat Admin lokal bila belum ada, jalankan perintah berikut dari shell yang sama. Pilih peran `admin`, pakai akun uji, dan ketik kata sandi pada prompt tersembunyi; jangan menaruhnya di command line atau Git:

```bash
lokal exec web-local php artisan catering:account
```

Setelah masuk, Admin dapat membuat akun staf dan paket. Mandor bisa mendaftar dengan nama dan salah satu kontak (email atau nomor HP), atau mengisi keduanya. Sebelum mengaktifkan akun, Admin mencocokkan identitas dan kontak melalui jalur yang sudah dikenal. Aplikasi tidak mengirim OTP. Sesudah aktif, Mandor masuk dengan salah satu kontak yang sudah terdaftar dan kata sandinya. Akun lama tetap bisa memakai email setelah diaktifkan. Untuk fixture sintetis yang sudah siap tanpa mengisi basis data pengembangan, jalankan `bash scripts/demo-pengantaran.sh --paket` secara terpisah pada port 18080; data demo itu dihapus saat dihentikan. Untuk menghentikan Nginx lokal tanpa menghapus data, jalankan `lokal stop nginx web-local db`.

### Pemeriksaan sebelum commit manual

Dari akar repo, cek daftar staging dahulu. Jangan pakai `git add .` atau `git add -f`:

```bash
git add --dry-run -- .gitignore aplikasi/
# Jika daftar sudah sesuai:
git add -- .gitignore aplikasi/
python3 aplikasi/scripts/check-git-secrets.py --only-app
git diff --cached --name-status
```

Skrip memeriksa path rahasia di index/riwayat lokal dan beberapa pola kunci/password pada file staged. Ini bukan audit lengkap konten biner atau riwayat rahasia. Pastikan `.env`, `.env.mysql`, database, foto privat, dan token tidak masuk commit; `.env.example` boleh ikut hanya sebagai templat. **Riwayat repo capstone sudah memuat artefak mitra**: seleksi staging di atas tidak menghapus riwayat lama. Jangan membuat repo ini publik; untuk repo publik, gunakan repo kode saja tanpa menyalin riwayat atau artefak mitra.

## Jalankan fondasi lewat Docker tanpa Nginx

Dari direktori `aplikasi/`, siapkan dependensi dan database SQLite **lokal** untuk menjalankan fondasi Laravel tanpa jaringan Compose (opsional):

```bash
docker run --rm --user "$(id -u):$(id -g)" \
  -e COMPOSER_HOME=/tmp/composer -v "$PWD:/app" -w /app \
  --entrypoint sh composer:2 -ec '
    composer install --no-interaction
    if [ ! -f .env ]; then
      umask 077
      cp .env.example .env
      php artisan key:generate --no-interaction
    fi
    touch database/database.sqlite
    DB_CONNECTION=sqlite DB_DATABASE=/app/database/database.sqlite php artisan migrate --no-interaction
    composer test
  '
```

Untuk melihat halaman bawaan di `http://localhost:8000`:

```bash
docker run --rm --user "$(id -u):$(id -g)" \
  -p 127.0.0.1:8000:8000 -v "$PWD:/app" -w /app \
  --entrypoint php composer:2 artisan serve --host=0.0.0.0 --port=8000
```

Hentikan dengan `Ctrl+C`. `.env`, direktori `vendor/`, dan database SQLite lokal tidak dilacak Git. SQLite hanya untuk mencoba fondasi ini; skema katering tetap ditargetkan ke MySQL. Jangan mengimpor `../desain/skema.sql` ke SQLite atau ke database produksi.

## MySQL dan phpMyAdmin lokal

Dari `aplikasi/`, siapkan file `.env.mysql` terpisah dari `.env` Laravel. Bila file sudah ada, gunakan kembali; mengganti nilai di file tidak merotasi password pada volume MySQL yang sudah terinisialisasi. Untuk lingkungan baru, buat password unik tanpa menampilkannya:

```bash
python3 - <<'PY'
import os
import secrets

fd = os.open('.env.mysql', os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
with os.fdopen(fd, 'w') as file:
    for key in (
        'CATERING_DB_PASSWORD', 'CATERING_DB_ROOT_PASSWORD',
        'CATERING_TEST_DB_PASSWORD', 'CATERING_TEST_DB_ROOT_PASSWORD',
    ):
        file.write(f'{key}={secrets.token_hex(24)}\n')
PY
docker compose --env-file .env.mysql up -d --wait
```

Buka `http://127.0.0.1:8080`, masuk sebagai `catering_app` dengan nilai `CATERING_DB_PASSWORD` dari `.env.mysql`, lalu pilih basis data `catering`. Gunakan akun aplikasi, bukan `root`. MySQL tidak memublikasikan port ke host; klien dalam jaringan Compose memakai `db:3306`. Runtime `php` memiliki `pdo_mysql`; Compose memberikan konfigurasi MySQL tanpa menimpa `.env` Laravel. Gunakan Laravel migration untuk perubahan skema, bukan edit tabel manual di panel.

### Migrasi dan tes MySQL

Dari `aplikasi/`, setelah dependensi tersedia di `vendor/`:

```bash
export LOCAL_UID="$(id -u)" LOCAL_GID="$(id -g)"
docker compose --env-file .env.mysql build php
docker compose --env-file .env.mysql run --rm php artisan migrate --no-interaction
docker compose --env-file .env.mysql run --rm php-test artisan migrate --no-interaction
docker compose --env-file .env.mysql run --rm php-test vendor/bin/phpunit --do-not-cache-result
```

`php` terhubung ke basis data pengembangan `catering`; `php-test` hanya berada di jaringan tes dengan instance dan kredensial `catering_test` yang berbeda. Setelah `docker compose --env-file .env.mysql stop db-test`, data sementara tes hilang dan migrasi tes harus dijalankan lagi. Menjalankan PHPUnit langsung di luar `php-test` tetap menggunakan konfigurasi tes SQLite bawaan dan melewati pemeriksaan MySQL.

Untuk menjeda kedua layanan, jalankan `docker compose --env-file .env.mysql stop`. Data bertahan di volume `mysql_data`; jangan jalankan `down -v` kecuali memang ingin menghapus data. Jangan commit atau membagikan `.env.mysql`.

## Lokasi kode

| Lokasi | Isi awal dan peran berikutnya |
|---|---|
| `routes/web.php` | Rute utama dan API pesanan v1 yang memakai sesi web dan CSRF. |
| `app/Http/Controllers/` | Menerima permintaan dan memanggil aturan bisnis. |
| `app/Models/` | Model pengguna dan pengajuan pesanan katering. |
| `database/migrations/` | Migrasi bawaan, peran katering, serta tabel pengajuan pesanan. |
| `resources/views/` | Tampilan Blade; belum berisi layar katering dari Figcraft. |
| `tests/Feature/` | Pengujian alur, termasuk akses pengguna dan keputusan bisnis ketika diimplementasikan. |

## Irisan backend pertama

PSI-01 mulai dari API draf **`POST /api/v1/pesanan`** dan **`GET /api/v1/pesanan`**. Mandor mengajukan sendiri dan melihat pesanannya, Admin dapat memantau daftar, dan akun tanpa peran tidak diberi akses. Pengajuan memakai `service_date`, `meal_session` (`siang` atau `sore`), dan `portions`; status awal `submitted`, bukan rekap final. Tanggal–sesi yang sudah dicatat untuk Mandor yang sama tidak ditimpa. Tes fitur memakai akun sintetis. Login dan logout tersedia; akun bawaan tidak otomatis dibuat. Mandor mendaftar di `/daftar` dan menunggu Admin memeriksa identitas/email lalu mengaktifkan akun melalui `/panel/akun`. Hanya Admin yang bisa membuat akun Dapur, Pengantar, dan Direktur. Ketiga peran staf memiliki panel masing-masing tanpa hak kelola akun. Panel Pengantar menampilkan kiriman yang ditugaskan; panel Dapur menyediakan rekap terbitan; panel Direktur belum memiliki fungsi operasional. Akun Admin awal tetap dibuat melalui perintah lokal di bawah.

Untuk mencoba masuk dari browser, buat akun lalu jalankan server lokal dari `aplikasi/`:

```bash
docker compose --env-file .env.mysql run --rm php artisan catering:account
docker compose --env-file .env.mysql run --rm -p 127.0.0.1:8000:8000 php artisan serve --host=0.0.0.0 --port=8000 --no-reload
```

Buka `http://127.0.0.1:8000/masuk`. Perintah akun meminta peran dan kata sandi masukan tersembunyi; email yang sudah ada tidak ditimpa. Mandor dapat mengajukan pesanan dan melihat daftar sendiri; Admin dapat memantau daftar. `--no-reload` mempertahankan variabel Compose pada proses server ketika `.env` Laravel ada. Tanpa opsi itu, `artisan serve` dapat memakai koneksi dari `.env` yang berbeda.

Layanan internal `CateringOrderWorkflow` menyimpan finalisasi dan riwayat tambahan di MySQL. `FinalOrder` memegang aturan jumlah dan versi; layanan memuat keadaan terbaru di dalam transaksi. Untuk irisan awal, hanya satu tambahan aktif per pesanan; ini batas draf yang dapat ditinjau. Persetujuan diblokir jika keberangkatan telah dicatat. M-02 nanti perlu memakai penguncian pesanan yang sama saat merekam keberangkatan.

Rute tambahan memakai sesi dan CSRF yang sama:

| Rute | Akses dan data |
|---|---|
| `GET /api/v1/pesanan/{order}/tambahan` | Riwayat untuk Mandor pemilik atau Admin. |
| `POST /api/v1/pesanan/{order}/tambahan` | Mandor pemilik; `additional_portions` dan `reason`. |
| `PATCH /api/v1/pesanan/{order}/tambahan/{addition}/keputusan` | Admin; `decision` (`approve` / `reject`) dan `reason`. |

Perubahan yang bertentangan dengan status saat ini mendapat HTTP `409`. Di panel, buka tanggal/sesi pada daftar untuk melihat detail dan riwayat. Mandor dapat mengajukan tambahan pada pesanannya yang sudah final dan belum berangkat; Admin meninjau, menyetujui atau menolak dengan alasan. Admin dapat membuka `/panel/rekap` dan memilih tanggal serta sesi untuk melihat jumlah dan versi terakhir pesanan final. Pada sesi yang masih memiliki pengajuan, Admin dapat menekan **Finalkan sesi**. Aksi manual ini mencatat Admin dan waktu penutupan, memfinalkan semua pengajuan di sesi terpilih ke versi 1, dan menolak pengajuan baru ke sesi tersebut. Tambahan terhadap pesanan yang sudah final tetap mengikuti aturan sebelumnya. Setelah sesi ditutup, Admin dapat menekan **Terbitkan rekap**. Terbitan menyimpan jumlah, versi tiap pesanan, pelaku, dan waktu penerbitan. Perubahan berikutnya tidak menimpa terbitan lama, dan klik ulang tanpa perubahan tidak membuat versi baru. Penerbitan tidak otomatis mengirim rekap ke Dapur atau mencatat pemakaiannya. Setelah Dapur mengonfirmasi, Admin dapat membuka terbitan yang dipakai dan memilih **Catat pemakaian pertama**. Gunakan zona waktu yang tertera pada form (konfigurasi sekarang `UTC`). Sistem menyimpan waktu pemakaian, waktu pencatatan, Admin pencatat, dan dasar konfirmasi. Hanya ada satu catatan pertama per terbitan; terbitan berikutnya tidak mewarisinya. Akun Dapur aktif dapat membuka `/panel/dapur/rekap` per tanggal dan sesi. Selama sesi terbuka, **Rekap sementara** menampilkan total dari pengajuan tersimpan untuk memperkirakan bahan. Setelah sesi ditutup, tampilan menunggu terbitan Admin dan tidak menampilkan hitungan sementara lagi. Ini tidak membuka akses ke pratinjau Admin, terbitan lama, atau catatan pemakaian. Membaca rekap tidak mencatat pemakaian. Belum ada pengiriman otomatis, koreksi catatan di panel, cutoff otomatis, plafon, atau validasi mitra atas irisan ini. `../desain/skema.sql` tetap rancangan lama, bukan sumber migrasi.

### PWA: fondasi instalasi dan halaman offline

Halaman katering memuat manifest, ikon PNG 192/512 px, dan service worker. Untuk uji lokal di komputer pengembangan, buka `/masuk` lewat `http://localhost:8000` atau `http://127.0.0.1:8000`. Pada perangkat lain gunakan origin HTTPS yang dipercaya perangkat; HTTP ke IP LAN bukan jalur uji service worker. Diagnostik kelayakan instalasi Chrome lokal tidak melaporkan galat. Instalasi dari menu browser di HP masih perlu diuji terpisah; gunakan [lembar uji perangkat](../analisis/SECTION-8-7-UJI-PEMASANGAN-PWA.md), termasuk opsi Android via USB tanpa membuka port ke LAN.

Navigasi HTML mengambil halaman dari jaringan. Jika jaringan gagal, aplikasi menampilkan pemberitahuan umum tanpa isi pesanan, rekap, atau formulir. Service worker tidak memakai CacheStorage, tidak menangani API dan POST, serta tidak mengantre transaksi. Setelah tersambung kembali, periksa status transaksi sebelum mengirim ulang.

Uji perilaku worker: `node --test tests/pwa/service-worker.test.cjs` (Node.js). Sumber ikon: `public/pwa/icon.svg`.

## Kelola paket harian (fitur internal Admin)

Masuk sebagai Admin aktif lalu buka **Kelola paket harian** (`/panel/paket`). Pilih tanggal dan sesi, isi nama paket, komposisi, dan harga per porsi dalam rupiah bulat. Admin bisa mengubah isi/harga atau menonaktifkan paket tanpa menghapus datanya. Nama paket harus unik dalam tanggal dan sesi yang sama. Tanggal/sesi paket tidak dipindah dari formulir ubah; untuk sesi lain, buat paket pada sesi tersebut.

Mandor membuka **Pesan paket harian** (`/panel/pesan-paket`), lalu melihat paket aktif untuk tanggal/sesi pilihannya. Isi jumlah hanya untuk paket yang diinginkan. Nama, isi, harga satuan, dan jumlah paket disalin saat pesanan tersimpan. Jika isi/harga berubah sebelum dikirim, sistem meminta Mandor meninjau ulang. Jalur lama untuk jumlah total (termasuk API) ditolak bila sesi sudah punya katalog paket. Setelah sesi difinalkan, Admin dapat menerbitkan rekap berisi nama, isi, dan jumlah paket dari pesanan. Dapur membuka **Rekap Dapur** untuk melihat total sementara per paket tanpa harga atau nama Mandor. Pada terbitan final, Dapur juga melihat rincian per nomor pesanan tanpa nama Mandor atau harga. Paket dengan isi berbeda ditampilkan terpisah; pesanan lama bertanda **Tanpa rincian paket**. Admin dapat mencatat keberangkatan per paket setelah rekap yang cocok diterbitkan. Jumlah dibawa diisi otomatis dari acuan, dapat dikoreksi per jenis (termasuk nol), dan tampil pada panel Pengantar yang ditugaskan. Pengantar yang ditugaskan dapat mencatat jumlah sampai per paket. Angka awal mengikuti jumlah dibawa dan catatan hanya wajib jika ada selisih. Nol sah untuk satu jenis, tetapi seluruh kiriman nol belum dapat ditandai selesai. Catatan Pengantar bukan konfirmasi penerima. Admin memeriksa selisih per paket lewat antrean pemeriksaan. Jika semua cocok, cukup satu klik tanpa mengetik ulang angka atau mengisi catatan. Jika berselisih, Admin mencatat tindak lanjut dan dapat menyimpan satu klarifikasi tanpa mengubah angka asal. Untuk pesanan paket yang benar-benar kurang, Admin dapat langsung memilih **Kirim susulan** untuk semua jenis dan jumlah yang kurang atau **Tidak disusulkan**. Pemeriksaan tambahan dan klarifikasi tidak menjadi syarat. Jika tidak disusulkan, sistem mencatat bahwa susulan tidak dapat dipenuhi tanpa meminta Admin mengetik ulang alasannya. Susulan tidak otomatis dan baru menambah total tercatat sampai setelah Pengantar yang ditugaskan mencatat seluruh paket susulan sampai. Keduanya tidak mengubah catatan awal. Pada detail pesanan, Admin dapat membuka **Simulasi nilai paket** tanpa mengetik harga ulang. Sistem menghitung jumlah yang sampai per jenis memakai harga yang tersimpan saat pemesanan. Perhitungan ditahan jika kekurangan belum diputuskan atau susulan belum sampai. Hasil ini tidak disimpan sebagai tagihan atau piutang. Setelah jumlah sampai final, Admin dapat membuka **Catat bukti penerimaan paket**, mengisi nama/sebutan penerima dan rujukan bukti, lalu menyatakan jumlah tiap paket cocok. Sistem menyimpan jumlah dari catatan pengiriman tanpa dimasukkan ulang. Untuk kiriman paket baru, Pengantar mengirim foto JPG, PNG, atau WebP maksimal 2 MB bersama jumlah sampai; susulan memerlukan foto terpisah. Setelah jumlah akhir dan seluruh foto tersedia, Admin dapat membuka **Bukti penerimaan paket**, melihat foto, lalu memilih **Sahkan penerimaan dari foto** tanpa mengetik ulang jumlah/penerima. Kiriman lama tanpa foto masih memakai rujukan konfirmasi penerima. Ini pemeriksaan Admin, bukan tanda tangan penerima atau izin penagihan resmi. Jangan sahkan jika buktinya berbeda. Foto aksesnya khusus Admin, tidak berada di folder publik. Jika melakukan backup lingkungan kerja, cadangkan database dan direktori media privat `storage/app/private/catering-delivery-photos` bersama; dump MySQL saja tidak berisi foto. Susulan parsial, pembatalan penugasan, tambahan pesanan, pengesahan dari akun penerima, unggahan bukti, penyelesaian konflik bukti, dan tagihan resmi belum tersedia. Alur lama tetap berlaku untuk pesanan tanpa rincian paket. Harga tersimpan menjadi perkiraan pesanan, bukan tagihan resmi. Tampilkan hanya contoh sintetis saat demo.

## Jalankan demo pengantaran dan pratinjau tagihan

Prasyarat: Docker Compose, Bash, `curl`, OpenSSL, `vendor/autoload.php` (Composer install), image `capstone-catering-php:local` (`docker build -t capstone-catering-php:local docker/php`), dan `mysql:8.4` (`docker pull mysql:8.4` bila belum ada). Dari `aplikasi/`:

```bash
bash scripts/demo-pengantaran.sh
```

Masukkan kata sandi sementara khusus demo (jangan gunakan kata sandi kerja), lalu buka `http://127.0.0.1:18080/masuk`. Gunakan `admin.demo@example.test` atau `pengantar.demo@example.test` dengan kata sandi sementara tadi. Untuk port lain gunakan, misalnya, `DEMO_PORT=18085 bash scripts/demo-pengantaran.sh`.

| Tujuan contoh | Langkah demo | Hasil yang diharapkan |
|---|---|---|
| A — Lengkap | Admin buka detail A dan **Buka pratinjau draf tagihan**; isi `10000`. | 10 porsi, simulasi Rp100.000. |
| B — Menunggu susulan | Buka pratinjau B sebelum konfirmasi; lalu masuk sebagai Pengantar dan **Catat susulan sampai**. Kembali sebagai Admin dan hitung ulang. | Awalnya ditahan. Setelah susulan 1 sampai, total 10 dari 10; simulasi Rp100.000. |
| C — Sisa ditutup | Admin buka detail C; periksa acuan 10, sampai 9, sisa ditutup 1. Buka pratinjau dan isi `10000`. | Simulasi Rp90.000; pesanan awal tetap 10 porsi. |

Gunakan ID pesanan yang tercetak saat demo dimulai. Semua harga dan data adalah ilustrasi; tidak ada tagihan, pembayaran, atau piutang yang disimpan. Demo hanya membuka port loopback, menggunakan project Compose unik dan database MySQL sementara, serta tidak memerlukan `.env.mysql`. Tekan **Ctrl+C** untuk menghentikan dan membersihkan data demo. Mulai ulang skrip untuk data contoh yang kosong dan konsisten.

Pemeriksaan tanpa interaksi: `bash scripts/demo-pengantaran.sh --check` menyiapkan tiga skenario, memeriksa keadaan awal dan halaman masuk, lalu membersihkan project. Opsi ini tidak menerbitkan hasil UAT.

### Demo paket harian

**Tinjauan tunggakan (demo):** buka **Tinjauan tunggakan** di panel Admin. Atur umur 1–12 bulan sejak jatuh tempo; pengaturan awal 1 bulan. Tagihan bersisa yang mencapai batas menandai Mandor untuk ditinjau, tanpa memblokir otomatis. Admin dapat menahan atau membuka izin pesan dengan alasan tercatat. Izin mengendalikan pengajuan baru, bukan login, tagihan, atau pesanan terdahulu. Pelunasan tidak membuka izin secara otomatis. Saat menerbitkan tagihan, Admin dapat menyesuaikan tanggal jatuh tempo (contoh bawaan tanggal 10 bulan berikutnya). Tagihan demo lama tanpa tanggal jatuh tempo tidak digunakan sebagai pemicu.

Untuk bayar tunai di tempat, masuk sebagai **Pengantar kiriman awal**. Pada tujuan dengan jumlah paket sampai yang sudah tercatat, buka **Catat tunai diterima (demo)** dan isi nominal yang benar-benar diterima. Jika Mandor belum bayar, lewati langkah ini. Catatan tunai tidak mengurangi saldo: di akun Admin, terbitkan **Tagihan demo** setelah bukti penerimaan siap, periksa bagian **Tunai dari Pengantar**, dan klik **Konfirmasi setoran diterima** hanya setelah setoran diperiksa. Satu catatan tunai per pesanan; konfirmasi tidak bisa diulang. Gunakan data sintetis saja.

Untuk demo dari bukti sampai ke saldo: masuk sebagai Admin, buka detail tujuan **C**, catat bukti sintetis untuk 6 Telur + 2 Ayam, lalu pilih **Buka tagihan demo**. Terbitkan Rp100.000, catat pembayaran contoh Rp30.000, bandingkan sisa Rp70.000 dengan plafon Rp70.000 dan Rp60.000, lalu lunasi sisanya dengan rujukan berbeda. Tujuan **B** tertahan sebelum susulan tercatat sampai dan bukti disimpan. Mandor hanya melihat tagihan sendiri setelah terbit. Gunakan data sintetis; fitur ini hanya aktif di lingkungan `local` atau `testing`. Tidak ada transfer uang, koreksi tagihan, alokasi multi-tagihan, migrasi saldo, atau pemblokiran pesanan karena plafon.

```bash
bash scripts/demo-pengantaran.sh --paket
```

Gunakan URL dan tanggal layanan yang tercetak. Kata sandi sementara berlaku untuk semua akun sintetis. Admin dan Pengantar memakai akun yang sama seperti mode demo dasar; tambah `mandor1.demo@example.test` untuk mencoba pengajuan pada sesi **Sore** yang masih terbuka, dan `dapur.demo@example.test` untuk melihat rekap terbitan sesi **Siang** (18 Telur, 12 Ayam). Admin membuka **Simulasi nilai paket** dari detail A/B/C, tanpa input harga:

| Tujuan | Kondisi awal | Langkah dan hasil |
|---|---|---|
| A | Semua 10 sampai. | Simulasi Rp140.000. |
| B | 8 sampai, 2 Ayam belum tercatat sampai pada susulan. | Nilai ditahan; Pengantar memilih **Catat susulan sampai** setelah menerima seluruh paket susulan di tujuan. Buka ulang simulasi sebagai Admin: Rp140.000. |
| C | 8 sampai, 2 Ayam tidak disusulkan. | Simulasi Rp100.000; pesanan asli tetap 10. |

`bash scripts/demo-pengantaran.sh --paket --check` memeriksa kondisi awal dan halaman masuk, lalu berhenti. Semua data dan harga ilustratif; hasil simulasi bukan tagihan. Tekan **Ctrl+C** untuk menghapus data demo interaktif.

### Panel pengawasan Direktur dan Komisaris

Admin dapat membuat dua akun terpisah dengan peran **Direktur** yang sama: satu untuk Direktur dan satu untuk Komisaris. Setelah masuk pilih **Pantau operasional**. Panel baca-saja menampilkan jumlah pesanan, versi rekap terakhir, serta status pengantaran per tujuan menurut tanggal dan sesi. Tidak ada akses untuk mengubah transaksi, melihat bukti penerima, mengelola harga, atau menerbitkan tagihan dari panel ini.

Untuk mencobanya dalam mode `--paket`, masuk sebagai `direktur.demo@example.test` atau `komisaris.demo@example.test`.

### PSI-02: keberangkatan per pesanan (alur jumlah total)

Bagian ini berlaku untuk pesanan tanpa rincian paket. Admin membuka detail pesanan final lalu mengisi jumlah yang benar-benar dibawa. **Tandai sedang diantar** hanya tersedia jika terbitan rekap terbaru memuat versi dan jumlah final pesanan itu. Sistem menyimpan rujukan tersebut, jumlah yang dibawa, waktu, dan Admin pencatat. Ini belum mencatat jumlah yang diterima. Sesudah keberangkatan, persetujuan tambahan tidak dapat mengubah jumlah final. Satu pesanan diperlakukan sebagai satu tujuan. Setelah berangkat, Admin memilih **Tugaskan Pengantar** dari detail pesanan. Pengantar melihat kiriman miliknya di `/panel`, mengisi jumlah yang sampai (1 hingga jumlah yang dibawa), dan menandai tujuan itu selesai. Catatan disimpan sekali untuk tiap tujuan dan menunggu pemeriksaan Admin. Admin membuka **Antrean pemeriksaan kiriman** (`/panel/pengantaran/pemeriksaan`) untuk memisahkan catatan yang menunggu, perlu tindak lanjut, atau sudah diperiksa. Antrean hanya menampilkan kiriman yang jumlah sampainya sudah dicatat Pengantar. Dari detail pesanan, Admin membandingkan acuan, dibawa, dan sampai lalu mencatat hasil beserta alasan. Ketiga jumlah yang sama tetap perlu diperiksa; bila tidak sama, hasil harus **Perlu tindak lanjut**. Pemeriksaan awal tidak mengubah jumlah asli atau menetapkan kelayakan tagihan. Setelah penerima menyampaikan konfirmasi, Admin dapat mencatat nama/sebutan, jumlah menurut penerima, dan dasar konfirmasi secara terpisah. Angka yang berbeda ditandai di detail dan antrean; catatan Pengantar serta hasil pemeriksaan sebelumnya tidak ditimpa. Ini pencatatan laporan oleh Admin, bukan tanda tangan atau unggah bukti dari penerima. Belum ada foto, kiriman gagal, alih tugas, koreksi, atau pengelompokan perjalanan.
