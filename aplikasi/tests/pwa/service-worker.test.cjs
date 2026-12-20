const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const test = require('node:test');
const vm = require('node:vm');
const { join } = require('node:path');

const source = readFileSync(join(__dirname, '../../public/service-worker.js'), 'utf8');
const origin = 'http://localhost:8000';

function loadWorker(fetch) {
    const handlers = new Map();
    vm.runInNewContext(source, {
        self: { location: { origin }, addEventListener: (event, handler) => handlers.set(event, handler) },
        URL, Response, fetch,
        get caches() { throw new Error('Worker tidak boleh mengakses CacheStorage'); },
    });

    return (path, options = {}) => {
        let result;
        handlers.get('fetch')({
            request: { url: new URL(path, origin).href, method: 'GET', mode: 'navigate', ...options },
            respondWith(response) { result = response; },
        });
        return result;
    };
}

test('navigasi online memakai jaringan tanpa menyimpan respons, termasuk respons gagal dari server', async () => {
    const fromServer = new Response('Asli dari server', { status: 503 });
    const request = loadWorker((req, options) => {
        assert.equal(req.url, `${origin}/panel`);
        assert.equal(options.cache, 'no-store');
        return Promise.resolve(fromServer);
    });

    assert.equal(await request('/panel'), fromServer);
});

test('navigasi offline menampilkan pesan tanpa data akun dan tanpa formulir transaksi', async () => {
    const request = loadWorker(async () => { throw new TypeError('Offline'); });
    const response = await request('/panel');
    assert.equal(response.status, 503);
    assert.equal(response.headers.get('cache-control'), 'no-store');
    const html = await response.text();
    assert.match(html, /Tidak ada koneksi/);
    assert.doesNotMatch(html, /<form|csrf|Pesanan saya/);
});

test('POST, API, aset, dan origin lain tidak ditangani oleh worker', () => {
    const request = loadWorker(() => { throw new Error('Fetch tidak boleh ditangani'); });
    assert.equal(request('/panel/pesanan', { method: 'POST' }), undefined);
    assert.equal(request('/api/v1/pesanan'), undefined);
    assert.equal(request('/manifest.webmanifest', { mode: 'cors' }), undefined);
    assert.equal(request('https://example.test/masuk'), undefined);
});
