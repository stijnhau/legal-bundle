/*
 * Shows the cookie notice (templates/cookie_notice.html.twig) until it's
 * closed. The apps only set cookies they need, so it informs and asks
 * nothing. That it was closed is kept in localStorage, not in another cookie.
 *
 * Works as a module and as a plain script. Clicks are caught on the document,
 * so links a frontend draws later (data-cookie-notice-open) work too.
 */
(() => {
    const KEY = 'cookie-notice-dismissed';
    const notice = () => document.getElementById('cookie-notice');

    const isDismissed = () => {
        try {
            return window.localStorage.getItem(KEY) === '1';
        } catch {
            return false; // storage is blocked: shown on every visit
        }
    };
    const setDismissed = (dismissed) => {
        try {
            if (dismissed) {
                window.localStorage.setItem(KEY, '1');
            } else {
                window.localStorage.removeItem(KEY);
            }
        } catch {
            // Then it only closes for this page.
        }
    };

    const start = () => {
        const element = notice();
        if (element && !isDismissed()) {
            element.hidden = false;
        }
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }

    document.addEventListener('click', (event) => {
        const element = notice();
        if (!element || !(event.target instanceof Element)) {
            return;
        }
        if (event.target.closest('[data-cookie-notice-accept]')) {
            setDismissed(true);
            element.hidden = true;
        } else if (event.target.closest('[data-cookie-notice-open]')) {
            event.preventDefault();
            setDismissed(false);
            element.hidden = false;
            element.querySelector('[data-cookie-notice-accept]')?.focus();
        }
    });
})();
