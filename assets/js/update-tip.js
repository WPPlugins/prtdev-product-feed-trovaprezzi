(function () {
    'use strict';
    const notice = document.getElementById('prtdft-update-tip');
    if (!notice) return;
    const key = notice.getAttribute('data-dismiss-key');
    if (!key) return;
    try {
        if (window.localStorage.getItem(key) === '1') {
            notice.remove();
            return;
        }
    } catch (error) {
        // WordPress still handles dismissal if browser storage is unavailable.
        return;
    }
    notice.addEventListener('click', function (event) {
        if (!event.target.closest('.notice-dismiss')) return;
        try {
            window.localStorage.setItem(key, '1');
        } catch (error) {
            // The native dismiss button works even if the storage quota is exhausted.
        }
    }, true);
}());
