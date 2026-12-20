for (const form of document.querySelectorAll('[data-courier-receipt]')) {
    const quantities = Array.from(form.querySelectorAll('[data-reference]'));
    const note = form.elements.namedItem('discrepancy_note');
    const fields = form.querySelector('[data-discrepancy-fields]');

    const update = () => {
        const needsNote = quantities.some((quantity) => {
            const carried = Number(quantity.max);
            const received = quantity.valueAsNumber;
            return Number(quantity.dataset.reference) !== carried || (Number.isFinite(received) && received !== carried);
        });

        fields.hidden = !needsNote;
        note.disabled = !needsNote;
        note.required = needsNote;
    };

    form.addEventListener('input', update);
    window.addEventListener('pageshow', update);
    update();
}
