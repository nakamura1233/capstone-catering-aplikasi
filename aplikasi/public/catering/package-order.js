const packageForm = document.querySelector('[data-package-order]');
if (packageForm) {
    const estimate = packageForm.querySelector('[data-package-estimate]');
    const output = estimate.querySelector('output');
    const format = new Intl.NumberFormat('id-ID');
    const update = () => {
        let total = 0;
        for (const field of packageForm.querySelectorAll('[data-package-price]')) {
            if (field.value !== '' && field.validity.valid) {
                total += field.valueAsNumber * Number(field.dataset.packagePrice);
            }
        }
        estimate.hidden = !Number.isSafeInteger(total) || total <= 0;
        output.value = estimate.hidden ? '' : `Rp${format.format(total)}`;
    };
    packageForm.addEventListener('input', update);
    window.addEventListener('pageshow', update);
    update();
}
