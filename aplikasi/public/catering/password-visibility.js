document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.getAttribute('aria-controls'));
    if (!input || input.type !== 'password') return;

    button.addEventListener('click', () => {
        const reveal = input.type === 'password';
        const action = reveal ? 'Sembunyikan' : 'Lihat';
        input.type = reveal ? 'text' : 'password';
        button.textContent = action;
        button.setAttribute('aria-label', `${action} ${button.dataset.passwordLabel}`);
    });
    button.hidden = false;
});
