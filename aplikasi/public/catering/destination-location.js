(() => {
    const DEFAULT_LAT = -2.992;
    const DEFAULT_LNG = 105.335; // Sungai Baung, Air Sugihan, OKI, Sumatera Selatan
    const DEFAULT_ZOOM = 13;
    const MIN_ZOOM = 5;
    const MAX_ZOOM = 18;
    const TILE_SIZE = 256;

    const clamp = (val, min, max) => Math.max(min, Math.min(max, val));

    const latLngToWorld = (lat, lng, zoom) => {
        const clampedLat = clamp(lat, -85.05112878, 85.05112878);
        const scale = TILE_SIZE * Math.pow(2, zoom);
        const sinLat = Math.sin((clampedLat * Math.PI) / 180);
        const x = ((lng + 180) / 360) * scale;
        const y = (0.5 - Math.log((1 + sinLat) / (1 - sinLat)) / (4 * Math.PI)) * scale;
        return { x, y };
    };

    const worldToLatLng = (x, y, zoom) => {
        const scale = TILE_SIZE * Math.pow(2, zoom);
        const lng = (x / scale) * 360 - 180;
        const n = Math.PI - (2 * Math.PI * y) / scale;
        const lat = (180 / Math.PI) * Math.atan(0.5 * (Math.exp(n) - Math.exp(-n)));
        return {
            lat: clamp(lat, -85.05112878, 85.05112878),
            lng: ((lng + 540) % 360) - 180,
        };
    };

    const parseCoordsFromUrl = (raw) => {
        if (!raw) return null;
        const patterns = [
            /[?&]q=(-?\d{1,2}\.\d+),\s*(-?\d{1,3}\.\d+)/,
            /@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/,
            /\/search\/(-?\d{1,2}\.\d+),\s*(-?\d{1,3}\.\d+)/,
        ];
        for (const regex of patterns) {
            const match = raw.match(regex);
            if (match) {
                const lat = Number(match[1]);
                const lng = Number(match[2]);
                if (Number.isFinite(lat) && Number.isFinite(lng) && Math.abs(lat) <= 90 && Math.abs(lng) <= 180) {
                    return { lat, lng };
                }
            }
        }
        return null;
    };

    const initPicker = (root) => {
        if (root.dataset.serlokReady === '1') return;
        root.dataset.serlokReady = '1';

        const urlInput = root.querySelector('[data-serlok-url]');
        const gpsButton = root.querySelector('[data-serlok-gps]');
        const toggleMapButton = root.querySelector('[data-serlok-toggle-map]');
        const statusBox = root.querySelector('[data-serlok-status]');
        const previewLink = root.querySelector('[data-serlok-preview]');
        const mapWrap = root.querySelector('[data-serlok-map-wrap]');
        const viewport = root.querySelector('[data-serlok-viewport]');
        const tileLayer = root.querySelector('[data-serlok-tiles]');
        const pinEl = root.querySelector('[data-serlok-pin]');
        const zoomInBtn = root.querySelector('[data-serlok-zoom-in]');
        const zoomOutBtn = root.querySelector('[data-serlok-zoom-out]');
        if (!urlInput || !gpsButton || !statusBox || !viewport || !tileLayer || !pinEl) return;

        const saved = parseCoordsFromUrl(urlInput.value);
        let centerLat = saved ? saved.lat : DEFAULT_LAT;
        let centerLng = saved ? saved.lng : DEFAULT_LNG;
        let zoom = saved ? 16 : DEFAULT_ZOOM;
        let pin = saved ? { lat: saved.lat, lng: saved.lng } : null;

        const setStatus = (text, isError = false) => {
            statusBox.textContent = text;
            statusBox.hidden = !text;
            statusBox.dataset.error = isError ? '1' : '0';
        };

        const updatePreview = (url) => {
            if (!previewLink) return;
            if (url && /^https:\/\/(?:maps\.app\.goo\.gl|(?:www\.)?google\.co(?:m|\.id)|maps\.google\.co(?:m|\.id))\//.test(url)) {
                previewLink.href = url;
                previewLink.hidden = false;
            } else {
                previewLink.hidden = true;
            }
        };

        const renderMap = () => {
            if (mapWrap && mapWrap.hidden) return;
            const width = viewport.clientWidth || 320;
            const height = viewport.clientHeight || 260;
            const centerWorld = latLngToWorld(centerLat, centerLng, zoom);
            const topLeftX = centerWorld.x - width / 2;
            const topLeftY = centerWorld.y - height / 2;
            const maxTile = Math.pow(2, zoom);

            const startCol = Math.floor(topLeftX / TILE_SIZE);
            const endCol = Math.floor((topLeftX + width) / TILE_SIZE);
            const startRow = Math.floor(topLeftY / TILE_SIZE);
            const endRow = Math.floor((topLeftY + height) / TILE_SIZE);

            const fragment = document.createDocumentFragment();
            for (let col = startCol; col <= endCol; col++) {
                for (let row = startRow; row <= endRow; row++) {
                    if (row < 0 || row >= maxTile) continue;
                    const wrappedCol = ((col % maxTile) + maxTile) % maxTile;
                    const img = document.createElement('img');
                    img.alt = '';
                    img.draggable = false;
                    img.decoding = 'async';
                    img.referrerPolicy = 'no-referrer';
                    img.src = `https://tile.openstreetmap.org/${zoom}/${wrappedCol}/${row}.png`;
                    img.onerror = () => {
                        if (!pin) setStatus('Peta tidak dapat dimuat (cek koneksi internet). Gunakan tombol GPS atau tempel tautan Google Maps.', true);
                    };
                    img.style.left = `${Math.round(col * TILE_SIZE - topLeftX)}px`;
                    img.style.top = `${Math.round(row * TILE_SIZE - topLeftY)}px`;
                    img.style.width = `${TILE_SIZE}px`;
                    img.style.height = `${TILE_SIZE}px`;
                    fragment.appendChild(img);
                }
            }
            tileLayer.replaceChildren(fragment);

            if (pin) {
                const pWorld = latLngToWorld(pin.lat, pin.lng, zoom);
                const px = pWorld.x - topLeftX;
                const py = pWorld.y - topLeftY;
                pinEl.style.left = `${px}px`;
                pinEl.style.top = `${py}px`;
                pinEl.hidden = false;
            } else {
                pinEl.hidden = true;
            }
        };

        const applyPin = (lat, lng, label) => {
            const latStr = lat.toFixed(6);
            const lngStr = lng.toFixed(6);
            const mapsUrl = `https://www.google.com/maps?q=${latStr},${lngStr}`;
            pin = { lat, lng };
            urlInput.value = mapsUrl;
            urlInput.dispatchEvent(new Event('input', { bubbles: true }));
            setStatus(`${label}: ${latStr}, ${lngStr}`, false);
            updatePreview(mapsUrl);
            renderMap();
        };

        // 1. Live GPS button ("Serlok Lokasi Saya")
        gpsButton.addEventListener('click', () => {
            if (!('geolocation' in navigator)) {
                setStatus('Browser ini tidak mendukung GPS. Klik langsung titik tujuan di peta atau tempel tautan Google Maps.', true);
                if (mapWrap) {
                    mapWrap.hidden = false;
                    renderMap();
                }
                return;
            }

            const originalLabel = gpsButton.textContent;
            gpsButton.disabled = true;
            gpsButton.textContent = 'Mengambil lokasi GPS…';
            setStatus('Meminta izin lokasi dari perangkat…', false);

            navigator.geolocation.getCurrentPosition(
                (position) => {
                    gpsButton.disabled = false;
                    gpsButton.textContent = originalLabel;
                    const { latitude, longitude, accuracy } = position.coords;
                    centerLat = latitude;
                    centerLng = longitude;
                    zoom = 17;
                    if (mapWrap) mapWrap.hidden = false;
                    const accText = Number.isFinite(accuracy) ? ` (akurasi ±${Math.round(accuracy)} m)` : '';
                    applyPin(latitude, longitude, `Lokasi GPS aktif${accText}`);
                },
                (err) => {
                    gpsButton.disabled = false;
                    gpsButton.textContent = originalLabel;
                    let reason = 'Gagal mengambil lokasi GPS.';
                    if (err.code === 1) reason = 'Izin lokasi ditolak di browser.';
                    else if (err.code === 2) reason = 'Sinyal/layanan lokasi perangkat sedang nonaktif.';
                    else if (err.code === 3) reason = 'Waktu tunggu GPS habis.';
                    setStatus(`${reason} Silakan klik langsung titik tujuan di peta di bawah, atau tempel tautan Google Maps.`, true);
                    if (mapWrap) {
                        mapWrap.hidden = false;
                        renderMap();
                    }
                },
                { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
            );
        });

        // 2. Toggle map button
        if (toggleMapButton && mapWrap) {
            toggleMapButton.addEventListener('click', () => {
                mapWrap.hidden = !mapWrap.hidden;
                toggleMapButton.setAttribute('aria-expanded', String(!mapWrap.hidden));
                if (!mapWrap.hidden) renderMap();
            });
        }

        // 3. Drag to pan & click/tap to drop pin
        let pointerDown = null;
        let dragged = false;

        viewport.addEventListener('pointerdown', (event) => {
            if (event.target.closest('button')) return;
            pointerDown = {
                id: event.pointerId,
                startX: event.clientX,
                startY: event.clientY,
                centerWorld: latLngToWorld(centerLat, centerLng, zoom),
            };
            dragged = false;
            viewport.setPointerCapture(event.pointerId);
        });

        viewport.addEventListener('pointermove', (event) => {
            if (!pointerDown || event.pointerId !== pointerDown.id) return;
            const dx = event.clientX - pointerDown.startX;
            const dy = event.clientY - pointerDown.startY;
            if (!dragged && Math.hypot(dx, dy) > 6) {
                dragged = true;
            }
            if (dragged) {
                const next = worldToLatLng(pointerDown.centerWorld.x - dx, pointerDown.centerWorld.y - dy, zoom);
                centerLat = next.lat;
                centerLng = next.lng;
                renderMap();
            }
        });

        const finishPointer = (event) => {
            if (!pointerDown || event.pointerId !== pointerDown.id) return;
            const wasDragged = dragged;
            pointerDown = null;
            dragged = false;
            if (!wasDragged && event.type === 'pointerup') {
                const rect = viewport.getBoundingClientRect();
                const width = viewport.clientWidth || rect.width;
                const height = viewport.clientHeight || rect.height;
                const centerWorld = latLngToWorld(centerLat, centerLng, zoom);
                const clickX = event.clientX - rect.left;
                const clickY = event.clientY - rect.top;
                const picked = worldToLatLng(centerWorld.x - width / 2 + clickX, centerWorld.y - height / 2 + clickY, zoom);
                applyPin(picked.lat, picked.lng, 'Pin peta dipilih');
            }
        };

        viewport.addEventListener('pointerup', finishPointer);
        viewport.addEventListener('pointercancel', finishPointer);

        if (zoomInBtn) {
            zoomInBtn.addEventListener('click', () => {
                zoom = clamp(zoom + 1, MIN_ZOOM, MAX_ZOOM);
                renderMap();
            });
        }
        if (zoomOutBtn) {
            zoomOutBtn.addEventListener('click', () => {
                zoom = clamp(zoom - 1, MIN_ZOOM, MAX_ZOOM);
                renderMap();
            });
        }

        viewport.addEventListener('wheel', (event) => {
            event.preventDefault();
            const nextZoom = clamp(zoom + (event.deltaY < 0 ? 1 : -1), MIN_ZOOM, MAX_ZOOM);
            if (nextZoom !== zoom) {
                zoom = nextZoom;
                renderMap();
            }
        }, { passive: false });

        // Sync manual URL paste back to pin/preview
        urlInput.addEventListener('input', () => {
            const parsed = parseCoordsFromUrl(urlInput.value);
            if (parsed) {
                pin = parsed;
                centerLat = parsed.lat;
                centerLng = parsed.lng;
                renderMap();
            }
            updatePreview(urlInput.value.trim());
        });

        if (saved) {
            setStatus(`Pin tersimpan: ${saved.lat.toFixed(6)}, ${saved.lng.toFixed(6)}`, false);
        }
        updatePreview(urlInput.value.trim());

        // Re-render when inside a <details> that gets opened
        const parentDetails = root.closest('details');
        if (parentDetails) {
            parentDetails.addEventListener('toggle', () => {
                if (parentDetails.open) renderMap();
            });
        }
        window.addEventListener('resize', renderMap);
        renderMap();
    };

    document.querySelectorAll('[data-serlok-picker]').forEach(initPicker);
})();
