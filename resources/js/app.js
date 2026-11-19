import './bootstrap';

// Livewire requests that fail: explain in Arabic instead of Livewire's default error modal.
document.addEventListener('livewire:init', () => {
    const toast = (message) => window.dispatchEvent(new CustomEvent('toast', { detail: { message, type: 'error' } }));

    window.Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            if (status === 419) {
                // Session expired (page left open too long): reload to get a fresh one.
                preventDefault();
                toast('الصفحة قعدت مفتوحة كتير. بنحدّثها…');
                setTimeout(() => window.location.reload(), 1200);
            } else if (status === 403) {
                preventDefault();
                toast('مش مسموحلك تعمل ده.');
            } else if (status >= 500 || status === 0) {
                preventDefault();
                toast(status === 0 ? 'مفيش اتصال بالإنترنت. اتأكد من النت وجرّب تاني.' : 'حصلت مشكلة. جرّب تاني بعد شوية.');
            }
        });
    });
});
