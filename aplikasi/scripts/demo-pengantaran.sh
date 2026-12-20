#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."

mode=manual
scenario=porsi
for option in "$@"; do
    case "$option" in
        --check) mode=--check ;;
        --paket) scenario=paket ;;
        *) printf 'Cara pakai: bash scripts/demo-pengantaran.sh [--paket] [--check]\n' >&2; exit 2 ;;
    esac
done
port=${DEMO_PORT:-18080}
if [[ ! $port =~ ^[1-9][0-9]{3,4}$ ]] || (( port < 1024 || port > 65535 )); then
    printf 'DEMO_PORT harus bilangan antara 1024 dan 65535.\n' >&2
    exit 2
fi
for command in curl docker openssl; do
    command -v "$command" >/dev/null || { printf 'Perintah %s tidak tersedia.\n' "$command" >&2; exit 1; }
done
[[ -f vendor/autoload.php ]] || { printf 'Jalankan composer install terlebih dahulu (lihat README).\n' >&2; exit 1; }
docker image inspect capstone-catering-php:local mysql:8.4 >/dev/null || {
    printf 'Siapkan image PHP lokal dan mysql:8.4 terlebih dahulu (lihat README).\n' >&2
    exit 1
}

if [[ $mode == --check ]]; then
    DEMO_PASSWORD=$(openssl rand -hex 18)
else
    IFS= read -rs -p 'Buat kata sandi akun demo sementara (12–72 byte): ' DEMO_PASSWORD
    printf '\n'
fi
if (( $(LC_ALL=C printf '%s' "$DEMO_PASSWORD" | wc -c) < 12 || $(LC_ALL=C printf '%s' "$DEMO_PASSWORD" | wc -c) > 72 )); then
    printf 'Kata sandi demo harus 12–72 byte.\n' >&2
    exit 2
fi
export DEMO_PASSWORD
export LOCAL_UID=$(id -u) LOCAL_GID=$(id -g)
export CATERING_TEST_DB_PASSWORD=$(openssl rand -hex 24)
export CATERING_TEST_DB_ROOT_PASSWORD=$(openssl rand -hex 24)
# Compose memvalidasi variabel layanan dev meski layanan tersebut tidak dijalankan.
export CATERING_DB_PASSWORD=unused-demo-placeholder CATERING_DB_ROOT_PASSWORD=unused-demo-placeholder
export APP_KEY="base64:$(openssl rand -base64 32)"

project="capstone-pengantaran-$(openssl rand -hex 6)"
web="$project-web"
url="http://127.0.0.1:$port"
# Berkas foto demo ikut sementara dan tidak bercampur dengan foto lingkungan kerja.
DEMO_PHOTO_DIR=$(mktemp -d)
export DEMO_PHOTO_DIR
compose() { docker compose -p "$project" -f compose.yaml -f compose.demo.yaml --env-file /dev/null "$@"; }
cleanup() {
    docker stop -t 3 "$web" >/dev/null 2>&1 || true
    local status=0
    compose --profile test down --timeout 3 >/dev/null || status=$?
    rm -rf -- "$DEMO_PHOTO_DIR"
    return "$status"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

compose run --rm --pull never -e APP_KEY php-test artisan migrate --no-interaction
seed_output=$(compose run --rm --pull never -e APP_KEY -e DEMO_PASSWORD php-test scripts/seed-demo-pengantaran.php "$scenario")
printf '%s\n' "$seed_output"
unset DEMO_PASSWORD
# Bootstrap PHP dapat menampilkan exception tanpa kode keluar nonnol.
if ! grep -Eq '^Tanggal layanan demo: [0-9]{4}-[0-9]{2}-[0-9]{2}\.$' <<<"$seed_output"; then
    printf 'Fixture demo tidak selesai. Server demo tidak dijalankan.\n' >&2
    exit 1
fi
compose run -d --rm --pull never --name "$web" -p "127.0.0.1:$port:8000" \
    -e APP_KEY -e "APP_URL=$url" -e APP_DEBUG=false -e SESSION_DRIVER=database -e CACHE_STORE=database \
    php-test artisan serve --host=0.0.0.0 --port=8000 --no-reload >/dev/null
curl -fsS --retry 6 --retry-delay 1 --retry-all-errors --max-time 3 "$url/masuk" >/dev/null
printf 'Halaman masuk demo tersedia di %s/masuk.\n' "$url"
if [[ $mode == --check ]]; then
    printf 'Pemeriksaan demo lulus. Kontainer dan basis data akan dibersihkan.\n'
    exit 0
fi
printf 'Login Admin: admin.demo@example.test | Pengantar: pengantar.demo@example.test\n'
if [[ $scenario == paket ]]; then
    printf 'Login Dapur: dapur.demo@example.test | Mandor A: mandor1.demo@example.test\n'
    printf 'Login pengawasan: direktur.demo@example.test | komisaris.demo@example.test\n'
fi
printf 'Gunakan kata sandi sementara yang tadi dimasukkan. Tekan Ctrl+C untuk menghentikan dan menghapus data demo.\n'
# wait bawaan Bash dapat menerima sinyal dan menjalankan trap saat demo dihentikan.
docker wait "$web" >/dev/null &
wait "$!"
