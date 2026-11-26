(function () {
    let activeRequests = 0;
    let showTimer = null;
    let overlayElement = null;
    let stylesInjected = false;

    function injectStyles() {
        if (stylesInjected) {
            return;
        }

        const style = document.createElement('style');
        style.textContent = `
            .sindg-loading-overlay {
                position: fixed;
                inset: 0;
                z-index: 2100;
                display: grid;
                place-items: center;
                background: rgba(15, 23, 42, 0.28);
                backdrop-filter: blur(2px);
            }

            .sindg-loading-overlay[hidden] {
                display: none !important;
            }

            .sindg-loading-dialog {
                display: flex;
                align-items: center;
                gap: 0.875rem;
                min-width: min(22rem, calc(100vw - 2rem));
                max-width: calc(100vw - 2rem);
                padding: 1rem 1.125rem;
                border: 1px solid rgba(249, 115, 22, 0.24);
                border-left: 4px solid #f97316;
                border-radius: 8px;
                background: var(--tblr-bg-surface, #ffffff);
                color: var(--tblr-body-color, #1f2937);
                box-shadow: 0 18px 50px rgba(15, 23, 42, 0.22), 0 0 0 1px rgba(249, 115, 22, 0.08);
            }

            .sindg-loading-spinner {
                width: 1.75rem;
                height: 1.75rem;
                flex: 0 0 auto;
                border: 3px solid rgba(249, 115, 22, 0.2);
                border-top-color: #f97316;
                border-radius: 999px;
                animation: sindg-loading-spin 0.8s linear infinite;
            }

            .sindg-loading-title {
                margin: 0;
                font-weight: 700;
                line-height: 1.2;
            }

            .sindg-loading-message {
                margin: 0.125rem 0 0;
                color: var(--tblr-secondary-color, #667085);
                line-height: 1.35;
            }

            @keyframes sindg-loading-spin {
                to { transform: rotate(360deg); }
            }

            [data-bs-theme="dark"] .sindg-loading-overlay,
            body.theme-dark .sindg-loading-overlay {
                background: rgba(2, 6, 23, 0.46);
            }

            [data-bs-theme="dark"] .sindg-loading-dialog,
            body.theme-dark .sindg-loading-dialog {
                box-shadow: 0 20px 56px rgba(0, 0, 0, 0.42), 0 0 28px rgba(249, 115, 22, 0.12);
            }
        `;

        document.head.appendChild(style);
        stylesInjected = true;
    }

    function ensureOverlay() {
        if (overlayElement) {
            return overlayElement;
        }

        injectStyles();

        overlayElement = document.createElement('div');
        overlayElement.className = 'sindg-loading-overlay';
        overlayElement.hidden = true;
        overlayElement.setAttribute('role', 'status');
        overlayElement.setAttribute('aria-live', 'polite');
        overlayElement.innerHTML = `
            <div class="sindg-loading-dialog">
                <div class="sindg-loading-spinner" aria-hidden="true"></div>
                <div>
                    <p class="sindg-loading-title">Processando</p>
                    <p class="sindg-loading-message" data-sindg-loading-message>Carregando...</p>
                </div>
            </div>
        `;

        document.body.appendChild(overlayElement);
        return overlayElement;
    }

    function show(message, options = {}) {
        const overlay = ensureOverlay();
        const delayMs = Number.isFinite(options.delayMs) ? options.delayMs : 220;
        activeRequests += 1;

        overlay.querySelector('[data-sindg-loading-message]').textContent = message || 'Carregando...';
        window.clearTimeout(showTimer);
        showTimer = window.setTimeout(() => {
            if (activeRequests > 0) {
                overlay.hidden = false;
                document.documentElement.setAttribute('aria-busy', 'true');
            }
        }, delayMs);

        return Symbol('sindg-loading');
    }

    function hide() {
        activeRequests = Math.max(0, activeRequests - 1);

        if (activeRequests > 0) {
            return;
        }

        window.clearTimeout(showTimer);

        if (overlayElement) {
            overlayElement.hidden = true;
        }

        document.documentElement.removeAttribute('aria-busy');
    }

    function withOverlay(action, message, options = {}) {
        show(message, options);

        return Promise.resolve(typeof action === 'function' ? action() : action)
            .finally(hide);
    }

    function withButton(button, action) {
        if (window.SindGButtonLoading && button) {
            return window.SindGButtonLoading.wrap(button, action);
        }

        return Promise.resolve(typeof action === 'function' ? action() : action);
    }

    window.SindGLoading = {
        show,
        hide,
        withOverlay,
        withButton,
    };
}());
