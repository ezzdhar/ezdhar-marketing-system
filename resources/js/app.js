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


// ---- Loading feedback -----------------------------------------------------------
// 1. The "ازدهار" loader while moving to another page (wire:navigate) or tab.
// 2. A circular spinner inside any button that started a Livewire request, until it is done.
const loader = () => document.getElementById('ezdhar-loader');
let loaderTimer = null;
const showLoader = () => {
    clearTimeout(loaderTimer);
    // A short delay so instant (prefetched) changes don't flash.
    loaderTimer = setTimeout(() => loader()?.classList.add('is-active'), 120);
};
const hideLoader = () => {
    clearTimeout(loaderTimer);
    loader()?.classList.remove('is-active');
};
document.addEventListener('livewire:navigate', showLoader);
document.addEventListener('livewire:navigated', hideLoader);
window.addEventListener('pageshow', hideLoader);

const hasWireAttr = (el, prefix) => !!el && [...el.attributes].some((a) => a.name.startsWith(prefix));
const busy = new Set();
let tabRequest = false;
const clearBusy = () => {
    busy.forEach((el) => {
        delete el.dataset.busy;
        el.style.removeProperty('--busy-color');
    });
    busy.clear();
    if (tabRequest) {
        tabRequest = false;
        hideLoader();
    }
};

document.addEventListener('click', (event) => {
    const el = event.target.closest('button, a[wire\\:click], [role="tab"]');
    if (!el || el.disabled || el.dataset.busy !== undefined) return;

    const form = el.closest('form');
    const startsRequest = hasWireAttr(el, 'wire:click')
        || (el.tagName === 'BUTTON' && (el.type || 'submit') === 'submit' && hasWireAttr(form, 'wire:submit'));
    if (!startsRequest) return;

    // Tabs (and anything marked data-page-loader) switch the whole view: show the full loader.
    if (el.getAttribute('role') === 'tab' || el.hasAttribute('data-page-loader')) {
        tabRequest = true;
        showLoader();
        return;
    }

    el.style.setProperty('--busy-color', getComputedStyle(el).color);
    el.dataset.busy = '';
    busy.add(el);
    setTimeout(clearBusy, 20000); // never leave a button spinning
}, true);

document.addEventListener('livewire:init', () => {
    window.Livewire.hook('request', ({ respond, fail }) => {
        respond(() => setTimeout(clearBusy, 0));
        fail(() => setTimeout(clearBusy, 0));
    });
});
