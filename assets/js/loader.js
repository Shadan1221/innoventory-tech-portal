(function () {
    const loaderId = 'globalLoader';
    function el() { return document.getElementById(loaderId); }
    function show(label) {
        const node = el();
        if (!node) return;
        if (label) {
            const txt = node.querySelector('.global-loader-text');
            if (txt) txt.textContent = label;
        }
        node.classList.remove('hidden');
        node.setAttribute('aria-hidden', 'false');
    }
    function hide() {
        const node = el();
        if (!node) return;
        node.classList.add('hidden');
        node.setAttribute('aria-hidden', 'true');
    }
    window.GlobalLoader = { show: show, hide: hide };

    function shouldSkip(form) {
        if (form.dataset.noLoader === '1') return true;
        if (form.getAttribute('target') === '_blank') return true;
        return false;
    }

    document.addEventListener('submit', function (e) {
        const f = e.target;
        if (!(f instanceof HTMLFormElement)) return;
        if (shouldSkip(f)) return;
        if (typeof f.checkValidity === 'function' && !f.checkValidity()) return;
        show('Processing…');
    }, true);

    document.addEventListener('click', function (e) {
        const a = e.target.closest && e.target.closest('a[data-loader]');
        if (!a) return;
        const label = a.getAttribute('data-loader') || 'Loading…';
        show(label);
    }, true);

    window.addEventListener('pageshow', function (evt) {
        if (evt.persisted) hide();
    });
    window.addEventListener('beforeunload', function () {});
    document.addEventListener('DOMContentLoaded', hide);
})();
