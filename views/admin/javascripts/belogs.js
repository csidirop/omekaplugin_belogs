(function () {
    'use strict';

    // Move only log panes, preserving file order, multiline entries, and page position.
    function showNewestEntries() {
        document.querySelectorAll('pre[data-belogs-scroll="newest"]').forEach(function (log) {
            log.scrollTop = log.scrollHeight;
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', showNewestEntries, { once: true });
    } else {
        showNewestEntries();
    }
}());
