(() => {
    const date = document.querySelector('[data-slot-date]');
    const warning = document.querySelector('[data-slot-warning]');
    const links = Array.from(document.querySelectorAll('[data-slot-session]'), (link) => [link, link.href]);
    const mutations = document.querySelectorAll('[data-slot-mutation]');
    const hasUnappliedDate = () => date.value !== date.defaultValue;

    const sync = () => {
        const changed = hasUnappliedDate();
        warning.hidden = !changed || mutations.length === 0;
        for (const form of mutations) {
            form.querySelector('button[type=submit]').disabled = changed;
        }
        for (const [link, original] of links) {
            const target = new URL(original);
            if (changed && date.validity.valid && date.value !== '') {
                target.searchParams.set('service_date', date.value);
            }
            link.href = target.href;
        }
    };

    for (const form of mutations) {
        form.addEventListener('submit', (event) => {
            if (hasUnappliedDate()) {
                event.preventDefault();
                sync();
                date.focus();
            }
        });
    }
    date.addEventListener('input', sync);
    date.addEventListener('change', sync);
    window.addEventListener('pageshow', sync);
    sync();
})();
