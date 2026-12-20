#!/usr/bin/env bash
set -euo pipefail

base=http://127.0.0.1:8088
headers=$(mktemp)
trap 'rm -f "$headers"' EXIT

status() {
    curl --noproxy '*' --silent --show-error --max-time 8 --output /dev/null \
        --write-out '%{http_code}' "$@"
}
expect() {
    local target=$1 want=$2 actual
    shift 2
    actual=$(status "$base$target" "$@")
    [[ $actual == "$want" ]] || { printf '%s: HTTP %s, seharusnya %s\n' "$target" "$actual" "$want" >&2; exit 1; }
}

expect /up 200
curl --noproxy '*' --fail --silent --show-error --max-time 8 --dump-header "$headers" --output /dev/null "$base/masuk"
grep -iq '^server: nginx' "$headers"
expect /masuk 200
expect /daftar 200
expect /panel 302
expect /manifest.webmanifest 200
expect /service-worker.js 200
for path in /.env /.env.mysql /.env.local /.git/HEAD /composer.json /vendor/autoload.php /storage/logs/laravel.log; do
    expect "$path" 404
done
expect /masuk 403 -H 'Host: invalid.example.test'
expect /masuk 419 -X POST
printf 'Smoke Nginx lokal lulus: Laravel, login/daftar, PWA, redirect, CSRF dan pemisahan file privat.\n'
