(() => {
    const printBtn = document.querySelector('[data-kitchen-print]');
    if (printBtn) {
        printBtn.addEventListener('click', () => window.print());
    }

    const root = document.querySelector('[data-kitchen-checklist]');
    if (!root) {
        return;
    }

    const storageKey = root.getAttribute('data-kitchen-checklist') || '';
    const checkboxes = Array.from(root.querySelectorAll('input[type="checkbox"][data-kitchen-check]'));
    const counter = document.querySelector('[data-kitchen-pack-count]');
    const total = checkboxes.length;

    const loadState = () => {
        if (!storageKey) {
            return {};
        }
        try {
            const raw = window.localStorage.getItem(storageKey);
            return raw ? JSON.parse(raw) : {};
        } catch {
            return {};
        }
    };

    const saveState = (state) => {
        if (!storageKey) {
            return;
        }
        try {
            window.localStorage.setItem(storageKey, JSON.stringify(state));
        } catch {
            // Abaikan bila mode privat/storage dibatasi.
        }
    };

    const state = loadState();

    const syncUi = () => {
        let done = 0;
        for (const box of checkboxes) {
            const item = box.closest('.kitchen-packing-item');
            if (box.checked) {
                done += 1;
                if (item) {
                    item.classList.add('is-packed');
                }
            } else if (item) {
                item.classList.remove('is-packed');
            }
        }
        if (counter) {
            counter.textContent = `${done} / ${total} pesanan dikemas`;
            counter.classList.toggle('status-pill--final', total > 0 && done === total);
        }
    };

    for (const box of checkboxes) {
        const key = box.getAttribute('data-kitchen-check') || '';
        if (key && state[key] === true) {
            box.checked = true;
        }
        box.addEventListener('change', () => {
            if (key) {
                state[key] = box.checked;
                saveState(state);
            }
            syncUi();
        });
    }

    syncUi();
})();
