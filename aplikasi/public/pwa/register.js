(() => {
    if (!window.isSecureContext || !('serviceWorker' in navigator)) return;

    const workerUrl = new URL('../service-worker.js', document.currentScript.src);
    navigator.serviceWorker.register(workerUrl).catch(() => {
        // Jika PWA tidak tersedia, halaman online tetap berfungsi seperti biasa.
    });
})();
